<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

use InvalidArgumentException;
use stdClass;

/** Composer JSON audit protocol; never exports descriptions, URLs or raw output. */
final readonly class ComposerAuditAdapter implements SecurityProviderAdapter
{
    public function __construct(private string $version, private string $sha256)
    {
    }

    #[\Override]
    public function id(): string
    {
        return 'composer-audit';
    }

    #[\Override]
    public function arguments(): array
    {
        return ['audit', '--locked', '--format=json', '--abandoned=fail', '--no-plugins', '--no-scripts', '--no-interaction', '--no-ansi'];
    }

    #[\Override]
    public function normalize(BoundedResult $result): array
    {
        if (ExecutionOutcome::Completed !== $result->outcome || ! \in_array($result->exitCode, [0, 1, 2, 3], true) || '' !== trim($result->stderr)) {
            throw new InvalidArgumentException('Composer audit did not produce an admissible result.');
        }
        $data = json_decode($result->stdout, false, 32, JSON_THROW_ON_ERROR);
        if (! $data instanceof stdClass || ! property_exists($data, 'advisories') || ! property_exists($data, 'abandoned')) {
            throw new InvalidArgumentException('Composer audit report is incomplete.');
        }
        foreach (get_object_vars($data) as $key => $value) {
            if (! \in_array($key, ['advisories', 'abandoned'], true) && (! \in_array($key, ['ignored-advisories', 'unreachable-repositories', 'filter', 'cooldown'], true) || ! self::emptyMap($value))) {
                throw new InvalidArgumentException('Unsupported or incomplete Composer audit report.');
            }
        }
        $findings = [];
        foreach (self::map($data->advisories) as $package => $advisories) {
            if (! \is_array($advisories) || [] === $advisories) {
                throw new InvalidArgumentException('Invalid Composer advisory list.');
            }
            foreach ($advisories as $advisory) {
                if (! $advisory instanceof stdClass || ($advisory->packageName ?? null) !== $package || ! \is_string($advisory->advisoryId ?? null)) {
                    throw new InvalidArgumentException('Invalid Composer advisory identity.');
                }
                $severity = $advisory->severity ?? 'unknown';
                if (! \is_string($severity) || ! \in_array($severity, ['low', 'medium', 'high', 'critical', 'unknown'], true)) {
                    $severity = 'unknown';
                }
                $cve = $advisory->cve ?? null;
                if (null !== $cve && (! \is_string($cve) || 1 !== preg_match('/\ACVE-[0-9]{4}-[0-9]{4,16}\z/', $cve))) {
                    throw new InvalidArgumentException('Invalid Composer advisory CVE.');
                }
                $findings[] = $this->finding($package, $advisory->advisoryId, $severity, $cve);
            }
        }
        $advisoryCount = \count($findings);
        foreach (self::map($data->abandoned) as $package => $replacement) {
            if (null !== $replacement && ! \is_string($replacement)) {
                throw new InvalidArgumentException('Invalid abandoned package report.');
            }
            $findings[] = $this->finding($package, 'composer-abandoned', 'unknown', null);
        }
        $abandoned = \count($findings) > $advisoryCount;
        if ((0 === $result->exitCode && [] !== $findings) || (0 !== $result->exitCode && [] === $findings)
            || (2 === $result->exitCode && (! $abandoned || 0 !== $advisoryCount))
            || (3 === $result->exitCode && (! $abandoned || 0 === $advisoryCount))) {
            throw new InvalidArgumentException('Composer audit exit status contradicts its report.');
        }

        return FindingSet::normalize($findings);
    }

    private static function emptyMap(mixed $value): bool
    {
        return [] === $value || ($value instanceof stdClass && [] === get_object_vars($value));
    }

    /** @return array<string, mixed> */
    private static function map(mixed $value): array
    {
        if (self::emptyMap($value)) {
            return [];
        }
        if (! $value instanceof stdClass) {
            throw new InvalidArgumentException('Invalid Composer audit map.');
        }
        $map = [];
        foreach (get_object_vars($value) as $package => $entry) {
            if (! \is_string($package) || 1 !== preg_match('~\A[a-z0-9][a-z0-9_.-]*/[a-z0-9][a-z0-9_.-]*\z~', $package)) {
                throw new InvalidArgumentException('Invalid Composer package name.');
            }
            $map[$package] = $entry;
        }

        return $map;
    }

    private function finding(string $package, string $rule, string $severity, ?string $cve): SecurityFinding
    {
        return SecurityFinding::fromArray([
            'schema_version' => '1.0', 'provider' => $this->id(), 'provider_version' => $this->version,
            'provider_sha256' => $this->sha256, 'category' => 'sca', 'subject_kind' => 'package',
            'subject' => $package, 'line' => null, 'rule' => $rule, 'occurrence' => $rule,
            'severity' => $severity, 'confidence' => 'unknown', 'cve' => $cve, 'cwe' => null,
            'cvss_tenths' => null, 'cvss_vector' => null,
        ]);
    }
}
