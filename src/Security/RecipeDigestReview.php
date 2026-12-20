<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

use InvalidArgumentException;
use KaririCode\Devkit\Core\Decoded;
use Throwable;

/**
 * Offline owner review of Gitleaks reports. A proven template is a proposal for review only.
 * No policy, provider report, finding, severity or exit status is rewritten here.
 */
final readonly class RecipeDigestReview
{
    public const string RULE = 'kariricode-recipe-sha256-v1';

    /**
     * The caller obtains the context and both pins independently of the immutable checkout.
     * The application root contains installed dependencies. Never load their autoloader.
     *
     * @param array{bytes: string, sha256: string} $scan
     * @param array{bytes: string, sha256: string} $published
     * @return array{rule: string, evidence_sha256: string, provenance_sha256: string, outcome: string, findings: list<array{fingerprint: string, provenance: string}>}
     */
    public static function review(string $root, EvidenceContext $context, array $scan, array $published): array
    {
        ['bytes' => $evidence, 'sha256' => $evidenceSha256] = $scan;
        ['bytes' => $provenance, 'sha256' => $provenanceSha256] = $published;
        $decision = SecurityEvidence::verify($evidence, $evidenceSha256, $context);
        if ($context->source->dirty || ! \in_array(GitleaksAdapter::ID, $context->configuration->required, true)) {
            throw new InvalidArgumentException('Review requires a clean source and a required Gitleaks provider.');
        }
        $report = self::gitleaks($evidence, $context);
        $facts = self::facts($provenance, $provenanceSha256, $context->source, $root);
        $inputs = new RecipeInputs($root, $facts['composer_lock_sha256'], $facts['recipe_lock_sha256']);
        $rows = [];
        foreach ($report->findings as $finding) {
            if ($report->sha256 !== $finding->toArray()['provider_sha256']) {
                throw new InvalidArgumentException('Finding origin mismatch.');
            }
            $rows[] = [
                'fingerprint' => $finding->fingerprint(),
                'provenance' => self::classify($finding, $inputs, $facts['templates']),
            ];
        }

        return [
            'rule' => self::RULE, 'evidence_sha256' => $evidenceSha256, 'provenance_sha256' => $provenanceSha256,
            'outcome' => SecurityReport::outcome($decision), 'findings' => $rows,
        ];
    }

    private static function gitleaks(string $evidence, EvidenceContext $context): ProviderScanReport
    {
        $reports = array_filter(SecurityEvidence::reports($evidence), static fn(ProviderScanReport $report): bool => GitleaksAdapter::ID === $report->provider);
        $report = array_values($reports)[0] ?? null;
        $pin = $context->configuration->providers[GitleaksAdapter::ID];
        if (1 !== \count($reports) || null === $report || ScanStatus::Complete !== $report->status
            || $report->scope !== SecurityEvidence::scope($context) || $pin['sha256'] !== $report->sha256
            || '8.30.1' !== $report->version || $pin['version'] !== $report->version) {
            throw new InvalidArgumentException('A complete, pinned Gitleaks 8.30.1 report is required.');
        }

        return $report;
    }

    /** @return array{composer_lock_sha256: string, recipe_lock_sha256: string, templates: list<array<array-key, mixed>>} */
    private static function facts(string $bytes, string $pin, ScannedSource $source, string $root): array
    {
        if (\strlen($bytes) > 65_536 || ! hash_equals($pin, hash('sha256', $bytes))) {
            throw new InvalidArgumentException('Unverified recipe provenance.');
        }
        $data = Decoded::array(json_decode($bytes, true, 8, JSON_THROW_ON_ERROR)) ?? [];
        self::checkContext($data, $source, $root, $bytes);

        return [
            'composer_lock_sha256' => Decoded::string($data['composer_lock_sha256'] ?? null) ?? '',
            'recipe_lock_sha256' => Decoded::string($data['recipe_lock_sha256'] ?? null) ?? '',
            'templates' => self::templates($data['templates'] ?? null),
        ];
    }

    /** @param array<array-key, mixed> $data */
    private static function checkContext(array $data, ScannedSource $source, string $root, string $bytes): void
    {
        if (array_keys($data) !== ['rule', 'application', 'revision', 'source_sha256', 'composer_lock_sha256', 'recipe_lock_sha256', 'templates']
            || json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES) !== $bytes
            || self::RULE !== $data['rule'] || basename($root) !== $data['application']
            || $source->revision !== $data['revision'] || $source->sha256 !== $data['source_sha256']) {
            throw new InvalidArgumentException('Provenance does not bind the reviewed source.');
        }
    }

    /** @return list<array<array-key, mixed>> */
    private static function templates(mixed $entries): array
    {
        $rows = Decoded::arrays($entries);
        if ([] === $rows || $entries !== $rows || \count($rows) > 128) {
            throw new InvalidArgumentException('Expected a bounded list of published templates.');
        }

        return $rows;
    }

    /** @param list<array<array-key, mixed>> $templates */
    private static function classify(SecurityFinding $finding, RecipeInputs $inputs, array $templates): string
    {
        $record = $finding->toArray();
        $expected = ['provider' => GitleaksAdapter::ID, 'rule' => 'generic-api-key', 'subject' => 'kariricode.lock',
            'category' => 'secret', 'subject_kind' => 'source', 'severity' => 'unknown', 'provider_version' => '8.30.1'];
        if (array_replace($record, $expected) !== $record) {
            return 'unresolved';
        }

        try {
            $line = Decoded::int($record['line']) ?? 0;
            $row = array_filter($templates, static fn(array $item): bool => ($item['line'] ?? null) === $line);
            if (1 === \count($row) && $inputs->matches(array_values($row)[0], $line, (string) $record['occurrence'])) {
                return 'verified-template';
            }
        } catch (Throwable) {
            // Do not echo a path, a lock entry, the matched text or an exception from the candidate.
        }

        return 'unresolved';
    }
}
