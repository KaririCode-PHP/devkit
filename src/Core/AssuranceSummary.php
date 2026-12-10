<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

use InvalidArgumentException;
use JsonException;
use KaririCode\Devkit\Security\DocumentFile;
use KaririCode\Devkit\Security\SecurityConfiguration;
use KaririCode\Devkit\Security\SecurityEvidence;
use KaririCode\Devkit\Security\SecurityPolicy;
use KaririCode\Devkit\Security\SecurityReport;

/**
 * The decision of one `kcode assure` run and its versioned summary: the declared source, the effective
 * policy, the result of every control and the digests of the reports the controls left beside it.
 * The summary holds statuses and digests only, never the output of a tool. A digest is a consistency
 * check, not a signature.
 *
 * @phpstan-import-type Control from AssurancePlan
 * @phpstan-type Evidence array{file: string, sha256: string, bytes: int}
 * @phpstan-type Result array{id: string, status: string, reason: string, exit_code: int|null, duration_ms: int, evidence: list<Evidence>}
 * @phpstan-type Context array{revision: string, source_sha256: string, dirty: bool}
 * @phpstan-type Decision array{outcome: string, reasons: list<string>}
 * @phpstan-type Tools array{kcode: string, php: string, execution: string, toolchain_lock_sha256: string|null, packages: list<array{name: string, version: string}>}
 * @phpstan-type Verification array{verified: bool, reason: string, decision: Decision|null}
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
        $incomplete = array_filter($reasons, static fn (string $reason): bool => ! str_starts_with($reason, 'control_failed:'));

        return ['outcome' => [] === $reasons ? 'passed' : ([] === $incomplete ? 'failed' : 'incomplete'), 'reasons' => $reasons];
    }

    /**
     * The canonical bytes of the summary.
     * @param Context $context
     * @param list<Result> $results One per control of the plan, in its order
     * @param Tools $tools
     * @throws InvalidArgumentException When the summary would be larger than a consumer reads
     */
    public static function create(?string $project, array $context, AssurancePlan $plan, array $results, array $tools): string
    {
        $bytes = self::encode([
            'schema_version' => '1.0',
            'project' => ['name' => $project],
            'context' => ['revision' => $context['revision'], 'source_sha256' => $context['source_sha256'], 'dirty' => $context['dirty']],
            'profile' => $plan->profile,
            'policy' => ['controls' => $plan->controls, 'disabled' => $plan->disabled],
            'results' => $results,
            'tools' => $tools,
            'decision' => self::decide($plan->controls, $results),
            'limitations' => self::LIMITATIONS,
        ]);
        if (\strlen($bytes) > self::MAX_BYTES) {
            throw new InvalidArgumentException('Summary byte budget exceeded.');
        }

        return $bytes;
    }

    /**
     * Checks a summary and the reports beside it against a digest and a source the consumer obtained apart from
     * them. A verified summary can still record a failed or incomplete decision: verification is not approval.
     * @param Context $expected
     * @return Verification
     */
    public static function verify(string $directory, string $digest, array $expected, ?SecurityConfiguration $configuration, ?SecurityPolicy $policy): array
    {
        $refused = static fn (string $reason): array => ['verified' => false, 'reason' => $reason, 'decision' => null];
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
        $context = $summary['context'];
        if ($context['revision'] !== $expected['revision'] || $context['source_sha256'] !== $expected['source_sha256'] || $context['dirty'] !== $expected['dirty']) {
            return $refused('context-mismatch');
        }
        if ($summary['decision'] !== self::decide($summary['controls'], $summary['results'])) {
            return $refused('decision-inconsistent');
        }
        foreach ($summary['results'] as $result) {
            foreach ($result['evidence'] as $evidence) {
                $path = $directory . '/' . $evidence['file'];
                if (! is_file($path) || is_link($path)) {
                    return $refused('evidence-missing');
                }
                // The size is compared first, so a file that grew is not hashed.
                if (filesize($path) !== $evidence['bytes'] || ! hash_equals($evidence['sha256'], (string) hash_file('sha256', $path))) {
                    return $refused('evidence-digest-mismatch');
                }
                $reason = match ($evidence['file']) {
                    'security-evidence.json' => self::scan($path, $evidence['sha256'], $result['status'], $context, $configuration, $policy),
                    'knowledge.json' => self::knowledge($path, $result['status'], $context['revision']),
                    default => null,
                };
                if (null !== $reason) {
                    return $refused($reason);
                }
            }
        }

        return ['verified' => true, 'reason' => 'verified', 'decision' => $summary['decision']];
    }

    /**
     * The fields a decision rests on, when the bytes are exactly what create() writes: its fields and no other.
     * @return array{context: Context, controls: list<Control>, results: list<Result>, decision: Decision}|null
     */
    private static function admit(string $bytes): ?array
    {
        try {
            $decoded = json_decode($bytes, true, 16, JSON_THROW_ON_ERROR);
            // Exact bytes reject another spelling of the same values, such as a field given twice.
            $document = \is_array($decoded) && self::encode($decoded) === $bytes ? self::record($decoded, self::FIELDS) : null;
        } catch (JsonException) {
            return null;
        }
        $context = self::record($document['context'] ?? null, ['revision', 'source_sha256', 'dirty']);
        $policy = self::record($document['policy'] ?? null, ['controls', 'disabled']);
        $decision = self::record($document['decision'] ?? null, ['outcome', 'reasons']);
        $controls = self::controls($policy['controls'] ?? null);
        $reasons = self::strings($decision['reasons'] ?? null);
        if (! \is_array($document) || ! \is_array($context) || ! \is_array($policy) || ! \is_array($decision) || ! \is_array($controls) || ! \is_array($reasons)
            || '1.0' !== $document['schema_version'] || self::LIMITATIONS !== $document['limitations']
            || ! self::described($document['project'], $document['profile'], $policy['disabled'], $document['tools'], array_column($controls, 'id'))
            || ! \is_string($context['revision']) || ! \is_string($context['source_sha256']) || ! \is_bool($context['dirty']) || ! \is_string($decision['outcome'])) {
            return null;
        }
        $results = self::results($document['results'], $controls);

        return null === $results ? null : [
            'context' => ['revision' => $context['revision'], 'source_sha256' => $context['source_sha256'], 'dirty' => $context['dirty']],
            'controls' => $controls,
            'results' => $results,
            'decision' => ['outcome' => $decision['outcome'], 'reasons' => $reasons],
        ];
    }

    /**
     * Whether the fields that describe a run, and on which no decision rests, have the form create() gives them.
     * @param list<string> $selected
     */
    private static function described(mixed $project, mixed $profile, mixed $disabled, mixed $tools, array $selected): bool
    {
        $project = self::record($project, ['name']);
        $tools = self::record($tools, ['kcode', 'php', 'execution', 'toolchain_lock_sha256', 'packages']);
        $disabled = self::strings($disabled);
        if (! \is_array($project) || ! \is_array($tools) || ! \is_array($disabled) || ! \in_array($profile, AssurancePlan::profiles(), true)
            || null !== $project['name'] && ! \is_string($project['name']) || ! \is_string($tools['kcode']) || ! \is_string($tools['php'])
            || ! \in_array($tools['execution'], ['host', 'docker'], true) || ! \is_array($tools['packages']) || ! array_is_list($tools['packages'])
            || null !== $tools['toolchain_lock_sha256'] && (! \is_string($tools['toolchain_lock_sha256']) || 1 !== preg_match('/\A[0-9a-f]{64}\z/', $tools['toolchain_lock_sha256']))) {
            return false;
        }
        foreach ($disabled as $id) {
            if (null === AssurancePlan::category($id) || \in_array($id, $selected, true)) {
                return false;
            }
        }
        foreach ($tools['packages'] as $package) {
            $package = self::record($package, ['name', 'version']);
            if (null === $package || ! \is_string($package['name']) || ! \is_string($package['version'])) {
                return false;
            }
        }

        return \count($disabled) === \count(array_unique($disabled));
    }

    /** @return list<Control>|null */
    private static function controls(mixed $entries): ?array
    {
        if (! \is_array($entries) || ! array_is_list($entries)) {
            return null;
        }
        $controls = [];
        foreach ($entries as $entry) {
            $entry = self::record($entry, ['id', 'category', 'command', 'required', 'origin']);
            $id = $entry['id'] ?? null;
            $command = self::strings($entry['command'] ?? null);
            $category = \is_string($id) ? AssurancePlan::category($id) : null;
            if (null === $entry || ! \is_string($id) || isset($controls[$id]) || null === $command || null === $category || $category !== $entry['category']
                || ! \is_bool($entry['required']) || ! \in_array($entry['origin'], ['profile', 'project'], true)) {
                return null;
            }
            $controls[$id] = ['id' => $id, 'category' => $category, 'command' => $command, 'required' => $entry['required'], 'origin' => $entry['origin']];
        }

        return array_values($controls);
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
        $results = [];
        foreach ($entries as $position => $entry) {
            $id = $controls[$position]['id'];
            $entry = self::record($entry, ['id', 'status', 'reason', 'exit_code', 'duration_ms', 'evidence']);
            $status = $entry['status'] ?? null;
            $code = $entry['exit_code'] ?? null;
            $evidence = self::evidence($entry['evidence'] ?? null, $id);
            if (null === $entry || $id !== $entry['id'] || ! \is_string($status) || null === $evidence
                || ! \in_array($entry['reason'], self::REASONS[$status] ?? [], true)
                || null !== $code && ! \is_int($code) || ! \is_int($entry['duration_ms'])
                // A control that completed left every report it writes.
                || (\in_array($status, ['passed', 'failed'], true) && \count($evidence) !== \count(AssurancePlan::REPORTS[$id] ?? []))) {
                return null;
            }
            $results[] = ['id' => $id, 'status' => $status, 'reason' => $entry['reason'], 'exit_code' => $code, 'duration_ms' => $entry['duration_ms'], 'evidence' => $evidence];
        }

        return $results;
    }

    /** @return list<Evidence>|null */
    private static function evidence(mixed $records, string $control): ?array
    {
        if (! \is_array($records) || ! array_is_list($records)) {
            return null;
        }
        $evidence = [];
        foreach ($records as $record) {
            $record = self::record($record, ['file', 'sha256', 'bytes']);
            $file = $record['file'] ?? null;
            // A file name outside the reports of the control would let a summary point anywhere.
            if (null === $record || ! \is_string($file) || ! isset(AssurancePlan::REPORTS[$control][$file]) || isset($evidence[$file])
                || ! \is_string($record['sha256']) || 1 !== preg_match('/\A[0-9a-f]{64}\z/', $record['sha256'])
                || ! \is_int($record['bytes']) || $record['bytes'] < 0 || $record['bytes'] > self::MAX_REPORT_BYTES) {
                return null;
            }
            $evidence[$file] = ['file' => $file, 'sha256' => $record['sha256'], 'bytes' => $record['bytes']];
        }

        return array_values($evidence);
    }

    /**
     * @param list<string> $fields
     * @return array<string, mixed>|null The value, when it is an object of exactly these fields in this order
     */
    private static function record(mixed $value, array $fields): ?array
    {
        if (! \is_array($value) || array_keys($value) !== $fields) {
            return null;
        }
        $record = [];
        foreach ($fields as $field) {
            $record[$field] = $value[$field];
        }

        return $record;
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
     * @param Context $context
     * @return string|null Why the evidence is refused; null when it agrees with the summary
     */
    private static function scan(string $path, string $digest, string $status, array $context, ?SecurityConfiguration $configuration, ?SecurityPolicy $policy): ?string
    {
        if (! $configuration instanceof SecurityConfiguration || ! $policy instanceof SecurityPolicy) {
            return 'owner-documents-not-admitted';
        }
        $bytes = (string) DocumentFile::read($path, self::MAX_SCAN_BYTES);

        try {
            $declared = SecurityEvidence::declaredContext($bytes);
            if ($declared['revision'] !== $context['revision'] || $declared['source_sha256'] !== $context['source_sha256'] || $declared['dirty'] !== $context['dirty']) {
                return 'evidence-context-mismatch';
            }
            $decision = SecurityEvidence::verify($bytes, $digest, $configuration, $policy, $declared['revision'], $declared['source_sha256'], $declared['dirty'], $declared['run_id']);
        } catch (InvalidArgumentException) {
            return 'evidence-not-verified';
        }

        return $status === ['passed' => 'passed', 'failed' => 'failed', 'incomplete' => 'error'][SecurityReport::outcome($decision)] ? null : 'evidence-inconsistent';
    }

    /** @return string|null Why the knowledge export is refused; null when it agrees with the summary */
    private static function knowledge(string $path, string $status, string $revision): ?string
    {
        $bytes = DocumentFile::read($path, self::MAX_REPORT_BYTES);
        if (null === $bytes || ! DocumentFile::fits(\strlen($bytes), 12)) {
            return 'evidence-not-verified';
        }
        $inspection = new DocumentationKnowledgeIntegrity()->inspect($bytes);
        $export = json_decode($bytes, true);
        // An export whose gates failed is still a sound export: its issues are then exactly the ones it records.
        if (! $inspection['passed'] && $inspection['issues'] !== (\is_array($export) ? $export['issues'] ?? null : null)) {
            return 'evidence-not-verified';
        }
        if (null !== $inspection['revision'] && $inspection['revision'] !== $revision) {
            return 'evidence-context-mismatch';
        }

        return $status === ($inspection['passed'] ? 'passed' : 'failed') ? null : 'evidence-inconsistent';
    }

    /** @param array<array-key, mixed> $document */
    private static function encode(array $document): string
    {
        return json_encode($document, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT) . "\n";
    }
}
