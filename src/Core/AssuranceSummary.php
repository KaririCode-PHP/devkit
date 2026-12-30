<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

use InvalidArgumentException;
use JsonException;
use KaririCode\Devkit\Exception\AssuranceSummaryBudgetException;
use KaririCode\Devkit\Security\DocumentFile;
use KaririCode\Devkit\Security\EvidenceContext;
use KaririCode\Devkit\Security\PolicyOutcome;
use KaririCode\Devkit\Security\SecurityConfiguration;
use KaririCode\Devkit\Security\SecurityEvidence;
use KaririCode\Devkit\Security\SecurityPolicy;

/**
 * The decision of one `kcode assure` run and its versioned summary: the declared source, the effective
 * policy, the result of every control and the digests of the reports the controls left beside it.
 * The summary holds statuses and digests only, never the output of a tool. A digest is a consistency
 * check, not a signature.
 *
 * @internal
 *
 * @phpstan-import-type Control from AssurancePlan
 * @phpstan-type Evidence array{file: string, sha256: string, bytes: int}
 * @phpstan-type Result array{id: string, status: string, reason: string, exit_code: int|null, duration_ms: int, evidence: list<Evidence>}
 * @phpstan-type Context array{revision: string, source_sha256: string, dirty: bool}
 * @phpstan-type Decision array{outcome: string, reasons: list<string>}
 * @phpstan-type Tools array{kcode: string, php: string, execution: string, toolchain_lock_sha256: string|null, packages: list<array{name: string, version: string}>}
 * @phpstan-type Description array{project: string|null, tools: Tools}
 * @phpstan-type Verification array{verified: bool, reason: string, decision: Decision|null}
 * @phpstan-type Documents array{SecurityConfiguration|null, SecurityPolicy|null}
 */
final readonly class AssuranceSummary
{
    public const string FILE = 'assurance.json';

    /** A report over this size is not recorded, because a consumer could not check it. */
    public const int MAX_REPORT_BYTES = 67_108_864;

    /** Why each status is given. Fixed codes: nothing a command printed is ever one. */
    public const array REASONS = [
        'passed' => ['completed'],
        'failed' => ['findings'],
        'unavailable' => ['tool-not-installed', 'inputs-not-supplied'],
        'error' => ['unexpected-exit-status', 'report-not-admitted', 'report-not-written'],
    ];

    private const array FIELDS = ['schema_version', 'project', 'context', 'profile', 'policy', 'results', 'tools', 'decision', 'limitations'];
    private const int MAX_BYTES = 1_048_576;
    private const int MAX_SCAN_BYTES = 8_388_608;

    private const array LIMITATIONS = [
        'The revision, the source digest and the state are declared by the caller; this run does not establish them.',
        'A control is judged by the exit status of its command. A tool that returns one status for findings and for its own failure is recorded as failed.',
        'Digests are consistency checks, not signatures. Carry the digest of this file apart from it.',
    ];

    /**
     * `passed`: every control passed, or is optional and unavailable. `failed`: every control completed and at
     * least one reported findings. `incomplete`: a control ended in an error, or a required one is unavailable.
     * @param list<Control> $controls
     * @param list<Result> $results
     * @return Decision
     */
    public static function decide(array $controls, array $results): array
    {
        $statuses = array_column($results, 'status', 'id');
        $reasons = [];
        foreach ($controls as $control) {
            $reason = match ($statuses[$control['id']] ?? null) {
                'passed' => null,
                'failed' => 'control_failed:',
                'unavailable' => $control['required'] ? 'required_control_unavailable:' : null,
                'error' => 'control_error:',
                default => 'control_not_run:',
            };
            if (null !== $reason) {
                $reasons[] = $reason . $control['id'];
            }
        }
        $incomplete = array_filter($reasons, static fn(string $reason): bool => ! str_starts_with($reason, 'control_failed:'));

        return ['outcome' => [] === $reasons ? 'passed' : ([] === $incomplete ? 'failed' : 'incomplete'), 'reasons' => $reasons];
    }

    /**
     * The canonical bytes of the summary.
     * @param Context $context
     * @param list<Result> $results One per control of the plan, in its order
     * @param Description $description What describes the run and no decision rests on: the name of the project and the tools
     * @throws InvalidArgumentException When the summary would be larger than a consumer reads
     */
    public static function create(array $context, AssurancePlan $plan, array $results, array $description): string
    {
        $bytes = self::encode([
            'schema_version' => '1.0',
            'project' => ['name' => $description['project']],
            'context' => ['revision' => $context['revision'], 'source_sha256' => $context['source_sha256'], 'dirty' => $context['dirty']],
            'profile' => $plan->profile,
            'policy' => ['controls' => $plan->controls, 'disabled' => $plan->disabled],
            'results' => $results,
            'tools' => $description['tools'],
            'decision' => self::decide($plan->controls, $results),
            'limitations' => self::LIMITATIONS,
        ]);
        if (\strlen($bytes) > self::MAX_BYTES) {
            throw AssuranceSummaryBudgetException::bytesExceeded();
        }

        return $bytes;
    }

    /**
     * Checks a summary and the reports beside it against a digest and a source the consumer obtained apart from
     * them. A verified summary can still record a failed or incomplete decision: verification is not approval.
     * @param Context $expected
     * @param Documents $documents The owner configuration and policy that security evidence is verified against; each null when not given
     * @return Verification
     */
    public static function verify(string $directory, string $digest, array $expected, array $documents): array
    {
        $refused = static fn(string $reason): array => ['verified' => false, 'reason' => $reason, 'decision' => null];
        $bytes = DocumentFile::read($directory . '/' . self::FILE, self::MAX_BYTES);
        if (null === $bytes) {
            return $refused('summary-missing');
        }
        if (! hash_equals($digest, hash('sha256', $bytes))) {
            return $refused('summary-digest-mismatch');
        }
        $summary = self::admit($bytes);
        if (null === $summary) {
            return $refused('summary-not-admitted');
        }
        if (! self::sameSource($summary['context'], $expected)) {
            return $refused('context-mismatch');
        }
        if ($summary['decision'] !== self::decide($summary['controls'], $summary['results'])) {
            return $refused('decision-inconsistent');
        }
        $reason = self::reports($directory, $summary, $documents);

        return null === $reason ? ['verified' => true, 'reason' => 'verified', 'decision' => $summary['decision']] : $refused($reason);
    }

    /**
     * Why a report the summary names does not hold what the summary records for its control; null when every
     * report does.
     *
     * @param array{context: Context, controls: list<Control>, results: list<Result>, decision: Decision} $summary
     * @param Documents $documents
     */
    private static function reports(string $directory, array $summary, array $documents): ?string
    {
        $binding = [$summary['context'], ...$documents];
        foreach ($summary['results'] as $result) {
            foreach ($result['evidence'] as $evidence) {
                $path = $directory . '/' . $evidence['file'];
                $reason = self::intact($path, $evidence) ?? match ($evidence['file']) {
                    'security-evidence.json' => self::scan($path, $evidence['sha256'], $result['status'], $binding),
                    'knowledge.json' => self::knowledge($path, $evidence['sha256'], $result['status'], $summary['context']['revision']),
                    default => null,
                };
                if (null !== $reason) {
                    return $reason;
                }
            }
        }

        return null;
    }

    /**
     * Why the report at the path is not the file the summary records; null when it is.
     *
     * @param Evidence $evidence
     */
    private static function intact(string $path, array $evidence): ?string
    {
        if (! is_file($path) || is_link($path)) {
            return 'evidence-missing';
        }

        // The size is compared first, so a file that grew is not hashed.
        return filesize($path) !== $evidence['bytes'] || ! hash_equals($evidence['sha256'], (string) hash_file('sha256', $path)) ? 'evidence-digest-mismatch' : null;
    }

    /**
     * Whether two records name the same source: its revision, its digest and whether it had uncommitted changes.
     *
     * @param array{revision: string, source_sha256: string, dirty: bool, ...} $one
     * @param Context $other
     */
    private static function sameSource(array $one, array $other): bool
    {
        return $one['revision'] === $other['revision'] && $one['source_sha256'] === $other['source_sha256'] && $one['dirty'] === $other['dirty'];
    }

    /**
     * The fields a decision rests on, when the bytes are exactly what create() writes: its fields and no other.
     * @return array{context: Context, controls: list<Control>, results: list<Result>, decision: Decision}|null
     */
    private static function admit(string $bytes): ?array
    {
        $document = self::document($bytes);
        if (null === $document || '1.0' !== $document['schema_version'] || self::LIMITATIONS !== $document['limitations'] || ! self::described($document)) {
            return null;
        }
        $controls = self::policy($document['policy']);
        $context = self::context($document['context']);
        $decision = self::decision($document['decision']);
        if (! \is_array($controls) || ! \is_array($context) || ! \is_array($decision)) {
            return null;
        }
        $results = self::results($document['results'], $controls);

        return null === $results ? null : ['context' => $context, 'controls' => $controls, 'results' => $results, 'decision' => $decision];
    }

    /** @return array<string, mixed>|null The fields of the summary, when the bytes are exactly the ones create() writes for them */
    private static function document(string $bytes): ?array
    {
        try {
            $decoded = Decoded::array(json_decode($bytes, true, 16, JSON_THROW_ON_ERROR));

            // Exact bytes reject another spelling of the same values, such as a field given twice.
            return null !== $decoded && self::encode($decoded) === $bytes ? self::record($decoded, self::FIELDS) : null;
        } catch (JsonException) {
            return null;
        }
    }

    /**
     * Whether the fields that describe a run, and on which no decision rests, have the form create() gives them.
     * @param array<string, mixed> $document
     */
    private static function described(array $document): bool
    {
        return \in_array($document['profile'], AssurancePlan::profiles(), true) && self::project($document['project']) && self::tools($document['tools']);
    }

    private static function project(mixed $value): bool
    {
        $project = self::record($value, ['name']);

        return null !== $project && (null === $project['name'] || \is_string($project['name']));
    }

    private static function tools(mixed $value): bool
    {
        $tools = self::record($value, ['kcode', 'php', 'execution', 'toolchain_lock_sha256', 'packages']);

        return null !== $tools && \is_string($tools['kcode']) && \is_string($tools['php']) && \in_array($tools['execution'], ['host', 'docker'], true)
            && self::lockDigest($tools['toolchain_lock_sha256']) && self::packages($tools['packages']);
    }

    /** Whether a toolchain lock digest is absent or 64 lowercase hexadecimal digits. */
    private static function lockDigest(mixed $value): bool
    {
        return null === $value || \is_string($value) && 1 === preg_match('/\A[0-9a-f]{64}\z/', $value);
    }

    private static function packages(mixed $values): bool
    {
        return \is_array($values) && array_is_list($values) && array_all($values, static function (mixed $value): bool {
            $package = self::record($value, ['name', 'version']);

            return null !== $package && \is_string($package['name']) && \is_string($package['version']);
        });
    }

    /** @return list<Control>|null The selected controls, when the policy has the form create() gives it */
    private static function policy(mixed $value): ?array
    {
        $policy = self::record($value, ['controls', 'disabled']);
        $controls = self::controls($policy['controls'] ?? null);

        return null !== $policy && null !== $controls && self::disabled($policy['disabled'], array_column($controls, 'id')) ? $controls : null;
    }

    /**
     * Whether the controls the project removed are known ones, each named once and none of them selected.
     * @param list<string> $selected
     */
    private static function disabled(mixed $value, array $selected): bool
    {
        $disabled = self::strings($value);
        if (null === $disabled) {
            return false;
        }
        foreach ($disabled as $id) {
            if (null === AssurancePlan::category($id) || \in_array($id, $selected, true)) {
                return false;
            }
        }

        return \count($disabled) === \count(array_unique($disabled));
    }

    /** @return Context|null */
    private static function context(mixed $value): ?array
    {
        $context = self::record($value, ['revision', 'source_sha256', 'dirty']);
        if (null === $context || ! \is_string($context['revision']) || ! \is_string($context['source_sha256']) || ! \is_bool($context['dirty'])) {
            return null;
        }

        return ['revision' => $context['revision'], 'source_sha256' => $context['source_sha256'], 'dirty' => $context['dirty']];
    }

    /** @return Decision|null */
    private static function decision(mixed $value): ?array
    {
        $decision = self::record($value, ['outcome', 'reasons']);
        $reasons = self::strings($decision['reasons'] ?? null);
        if (null === $decision || null === $reasons || ! \is_string($decision['outcome'])) {
            return null;
        }

        return ['outcome' => $decision['outcome'], 'reasons' => $reasons];
    }

    /** @return list<Control>|null */
    private static function controls(mixed $entries): ?array
    {
        if (! \is_array($entries) || ! array_is_list($entries)) {
            return null;
        }
        $controls = array_values(array_filter(array_map(self::control(...), $entries)));
        $ids = array_column($controls, 'id');

        // A control given twice, or one out of form, refuses the whole list.
        return \count($controls) === \count($entries) && \count(array_unique($ids)) === \count($ids) ? $controls : null;
    }

    /** @return Control|null */
    private static function control(mixed $value): ?array
    {
        $entry = self::record($value, ['id', 'category', 'command', 'required', 'origin']);
        if (null === $entry || ! \is_string($entry['id'])) {
            return null;
        }
        $command = self::strings($entry['command']);
        $category = AssurancePlan::category($entry['id']);
        if (null === $command || null === $category || $category !== $entry['category'] || ! \is_bool($entry['required']) || ! \in_array($entry['origin'], ['profile', 'project'], true)) {
            return null;
        }

        return ['id' => $entry['id'], 'category' => $category, 'command' => $command, 'required' => $entry['required'], 'origin' => $entry['origin']];
    }

    /**
     * @param list<Control> $controls
     * @return list<Result>|null One result per control, in the order of the policy
     */
    private static function results(mixed $entries, array $controls): ?array
    {
        if (! \is_array($entries) || ! array_is_list($entries) || \count($entries) !== \count($controls)) {
            return null;
        }
        $results = array_values(array_filter(array_map(static fn(mixed $entry, array $control): ?array => self::result($entry, $control['id']), $entries, $controls)));

        return \count($results) === \count($entries) ? $results : null;
    }

    /** @return Result|null */
    private static function result(mixed $value, string $id): ?array
    {
        $entry = self::outcome($value, $id);
        $evidence = self::evidence($entry['evidence'] ?? null, $id);
        // A control that completed left every report it writes.
        if (null === $entry || null === $evidence || (\in_array($entry['status'], ['passed', 'failed'], true) && \count($evidence) !== \count(AssurancePlan::REPORTS[$id] ?? []))) {
            return null;
        }

        return ['id' => $id, 'status' => $entry['status'], 'reason' => $entry['reason'], 'exit_code' => $entry['exit_code'], 'duration_ms' => $entry['duration_ms'], 'evidence' => $evidence];
    }

    /** @return array{status: string, reason: string, exit_code: int|null, duration_ms: int, evidence: mixed}|null The fields of the result of the control but its evidence, when they have their form */
    private static function outcome(mixed $value, string $id): ?array
    {
        $entry = self::record($value, ['id', 'status', 'reason', 'exit_code', 'duration_ms', 'evidence']);
        if (null === $entry || $id !== $entry['id'] || ! \is_string($entry['status']) || ! \in_array($entry['reason'], self::REASONS[$entry['status']] ?? [], true)
            || null !== $entry['exit_code'] && ! \is_int($entry['exit_code']) || ! \is_int($entry['duration_ms'])) {
            return null;
        }

        return ['status' => $entry['status'], 'reason' => $entry['reason'], 'exit_code' => $entry['exit_code'], 'duration_ms' => $entry['duration_ms'], 'evidence' => $entry['evidence']];
    }

    /** @return list<Evidence>|null */
    private static function evidence(mixed $records, string $control): ?array
    {
        if (! \is_array($records) || ! array_is_list($records)) {
            return null;
        }
        $evidence = array_values(array_filter(array_map(static fn(mixed $record): ?array => self::report($record, $control), $records)));
        $files = array_column($evidence, 'file');

        // A report given twice, or one out of form, refuses the whole list.
        return \count($evidence) === \count($records) && \count(array_unique($files)) === \count($files) ? $evidence : null;
    }

    /** @return Evidence|null */
    private static function report(mixed $value, string $control): ?array
    {
        $record = self::record($value, ['file', 'sha256', 'bytes']);
        if (null === $record) {
            return null;
        }
        $file = $record['file'];
        // A file name outside the reports of the control would let a summary point anywhere.
        if (! \is_string($file) || ! isset(AssurancePlan::REPORTS[$control][$file])
            || ! \is_string($record['sha256']) || 1 !== preg_match('/\A[0-9a-f]{64}\z/', $record['sha256'])
            || ! \is_int($record['bytes']) || $record['bytes'] < 0 || $record['bytes'] > self::MAX_REPORT_BYTES) {
            return null;
        }

        return ['file' => $file, 'sha256' => $record['sha256'], 'bytes' => $record['bytes']];
    }

    /**
     * @param list<string> $fields
     * @return array<string, mixed>|null The value, when it is an object of exactly these fields in this order
     */
    private static function record(mixed $value, array $fields): ?array
    {
        return \is_array($value) && array_keys($value) === $fields ? array_combine($fields, array_values($value)) : null;
    }

    /** @return list<string>|null */
    private static function strings(mixed $values): ?array
    {
        if (! \is_array($values) || ! array_is_list($values)) {
            return null;
        }
        $strings = [];
        foreach ($values as $value) {
            if (! \is_string($value)) {
                return null;
            }
            $strings[] = $value;
        }

        return $strings;
    }

    /**
     * The scan evidence has to be the one of the declared source and has to say what the control recorded.
     * @param array{Context, SecurityConfiguration|null, SecurityPolicy|null} $binding The source of the summary, and the owner configuration and policy
     * @return string|null Why the evidence is refused; null when it agrees with the summary
     */
    private static function scan(string $path, string $digest, string $status, array $binding): ?string
    {
        [$context, $configuration, $policy] = $binding;
        if (! $configuration instanceof SecurityConfiguration || ! $policy instanceof SecurityPolicy) {
            return 'owner-documents-not-admitted';
        }
        $bytes = (string) DocumentFile::read($path, self::MAX_SCAN_BYTES);

        try {
            $declared = SecurityEvidence::declaredContext($bytes);
            $source = $declared->source;
            if (! self::sameSource(['revision' => $source->revision, 'source_sha256' => $source->sha256, 'dirty' => $source->dirty], $context)) {
                return 'evidence-context-mismatch';
            }
            $decision = SecurityEvidence::verify($bytes, $digest, new EvidenceContext($configuration, $policy, $source, $declared->runId));
        } catch (InvalidArgumentException) {
            return 'evidence-not-verified';
        }

        $expected = match ($decision->outcome()) {
            PolicyOutcome::Passed => 'passed',
            PolicyOutcome::Failed => 'failed',
            PolicyOutcome::Incomplete => 'error',
        };

        return $status === $expected ? null : 'evidence-inconsistent';
    }

    /**
     * The export is read again to be inspected, so the digest is checked on the bytes inspected: the file could
     * have been replaced since it was hashed.
     * @return string|null Why the knowledge export is refused; null when it agrees with the summary
     */
    private static function knowledge(string $path, string $sha256, string $status, string $revision): ?string
    {
        $bytes = DocumentFile::read($path, self::MAX_REPORT_BYTES);
        if (null === $bytes || ! DocumentFile::fits(\strlen($bytes), 12)) {
            return 'evidence-not-verified';
        }
        if (! hash_equals($sha256, hash('sha256', $bytes))) {
            return 'evidence-digest-mismatch';
        }
        $inspection = new DocumentationKnowledgeIntegrity()->inspect($bytes);
        // An export whose gates failed is still a sound export: its issues are then exactly the ones it records.
        if (! $inspection['passed'] && $inspection['issues'] !== self::issues($bytes)) {
            return 'evidence-not-verified';
        }
        if (null !== $inspection['revision'] && $inspection['revision'] !== $revision) {
            return 'evidence-context-mismatch';
        }

        return $status === ($inspection['passed'] ? 'passed' : 'failed') ? null : 'evidence-inconsistent';
    }

    /** The issues a knowledge export records, as it records them. */
    private static function issues(string $bytes): mixed
    {
        return Decoded::array(json_decode($bytes, true))['issues'] ?? null;
    }

    /** @param array<array-key, mixed> $document */
    private static function encode(array $document): string
    {
        return json_encode($document, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT) . "\n";
    }
}
