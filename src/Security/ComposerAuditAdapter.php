<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

use InvalidArgumentException;
use stdClass;

/** Composer JSON audit protocol; never exports descriptions, URLs or raw output. */
final readonly class ComposerAuditAdapter implements SecurityProviderAdapter
{
    /** Composer prints this on stderr, and no report, when the lock lists no package. */
    private const string NO_PACKAGES = 'No packages - skipping audit.';

    public function __construct(private string $version, private string $sha256)
    {
        if (! self::supports($version)) {
            throw new InvalidArgumentException('Unsupported Composer version.');
        }
    }

    /** Stable 2.x releases from 2.8.0, the first with `audit --abandoned`. */
    public static function supports(string $version): bool
    {
        return 1 === preg_match('/\A2\.[0-9]{1,4}\.[0-9]{1,4}\z/', $version) && version_compare($version, '2.8.0', '>=');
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
        if (ExecutionOutcome::Completed !== $result->outcome || null === $result->exitCode) {
            throw new InvalidArgumentException('Composer audit did not complete.');
        }
        if (0 === $result->exitCode && '' === $result->stdout && self::NO_PACKAGES === trim($result->stderr)) {
            return [];
        }
        if ('' !== trim($result->stderr)) {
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
        $advisories = self::map($data->advisories);
        foreach ($advisories as $package => $entries) {
            if (! \is_array($entries) || [] === $entries) {
                throw new InvalidArgumentException('Invalid Composer advisory list.');
            }
            foreach ($entries as $advisory) {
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
        $abandoned = self::map($data->abandoned);
        foreach ($abandoned as $package => $replacement) {
            if (null !== $replacement && ! \is_string($replacement)) {
                throw new InvalidArgumentException('Invalid abandoned package report.');
            }
            $findings[] = $this->finding($package, 'composer-abandoned', 'unknown', null);
        }
        if ($result->exitCode !== $this->expectedExit(\count($advisories), \count($abandoned))) {
            throw new InvalidArgumentException('Composer audit exit status contradicts its report.');
        }

        return FindingSet::normalize($findings);
    }

    /**
     * Exit status Composer documents for a report, as observed on real 2.8.0–2.11.3 binaries:
     * affected package count up to 2.8.3, a 1/2 bitmask from 2.8.4 and 0/1 from 2.10.0.
     */
    private function expectedExit(int $vulnerablePackages, int $abandonedPackages): int
    {
        if (version_compare($this->version, '2.10.0', '>=')) {
            return 0 === $vulnerablePackages + $abandonedPackages ? 0 : 1;
        }
        if (version_compare($this->version, '2.8.4', '>=')) {
            return (0 === $vulnerablePackages ? 0 : 1) | (0 === $abandonedPackages ? 0 : 2);
        }

        return min(255, $vulnerablePackages + $abandonedPackages);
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
        // The array cast turns a numeric JSON object name into an integer key; reject it as a package name.
        foreach ((array) $value as $package => $entry) {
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
