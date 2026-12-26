<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

use JsonException;
use KaririCode\Devkit\Core\Decoded;
use KaririCode\Devkit\Exception\DocumentationProvenanceException;

/** Verifies the exact artifacts reported by an independently executed dependency driver. */
final readonly class PortalDependencyReport
{
    public static function verify(string $bytes, PortalDependencyPlan $plan, PortalScope $scope): void
    {
        $data = self::decode($bytes);
        $results = Decoded::map($data['results'] ?? null);
        if (['status', 'control', 'planSha256', 'results'] !== array_keys($data) || 'verified-dependency-execution' !== $data['status']
            || 'dependencies' !== $data['control'] || $plan->configurationDigest !== $data['planSha256']
            || null === $results || ['toolchain', 'project'] !== array_keys($results)) {
            throw DocumentationProvenanceException::dependencyEvidenceMismatch();
        }
        self::verifyRole($plan->evidenceDirectory, 'toolchain', $results['toolchain'], [$plan->toolchainManifestDigest, $plan->toolchainLockDigest]);
        self::verifyRole($plan->evidenceDirectory, 'project', $results['project'], [self::fileDigest($scope->manifest), self::fileDigest($scope->lock)]);
    }

    /** @return array<string, mixed> */
    private static function decode(string $bytes): array
    {
        try {
            $object = Decoded::object(json_decode($bytes, false, 16, JSON_THROW_ON_ERROR)) ?? throw DocumentationProvenanceException::dependencyEvidenceMismatch();
            $data = Decoded::map(json_decode($bytes, true, 16, JSON_THROW_ON_ERROR)) ?? throw DocumentationProvenanceException::dependencyEvidenceMismatch();
            if (json_encode($object, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n" !== $bytes) {
                throw DocumentationProvenanceException::dependencyEvidenceMismatch();
            }

            return $data;
        } catch (JsonException) {
            throw DocumentationProvenanceException::dependencyEvidenceMismatch();
        }
    }

    /** @param array{string, string} $inputs */
    private static function verifyRole(string $directory, string $role, mixed $value, array $inputs): void
    {
        $data = Decoded::map($value);
        $root = $directory . '/' . $role;
        if (null === $data || $root !== ($data['cwd'] ?? null) || $inputs[0] !== ($data['manifest'] ?? null)
            || $inputs[1] !== ($data['lock'] ?? null)) {
            throw DocumentationProvenanceException::dependencyEvidenceMismatch();
        }
        self::verifyRoleInputs($root, $inputs);
        self::verifyRoleArtifacts($directory, $role, $data);
        self::verifyCounts($data, $role);
        self::verifyRawAudit($directory . '/' . $role . '-audit.stdout', $data);
    }

    /** @param array{string, string} $inputs */
    private static function verifyRoleInputs(string $root, array $inputs): void
    {
        if (! hash_equals($inputs[0], self::fileDigest($root . '/package.json'))
            || ! hash_equals($inputs[1], self::fileDigest($root . '/package-lock.json'))) {
            throw DocumentationProvenanceException::dependencyEvidenceMismatch();
        }
    }

    /** @param array<string, mixed> $data */
    private static function verifyRoleArtifacts(string $directory, string $role, array $data): void
    {
        foreach (['auditSha256' => '-audit.stdout', 'rawSbomSha256' => '-raw.json', 'sbomSha256' => '-scoped.json'] as $field => $suffix) {
            if (self::fileDigest($directory . '/' . $role . $suffix) !== ($data[$field] ?? null)) {
                throw DocumentationProvenanceException::dependencyEvidenceMismatch();
            }
        }
    }

    /** @param array<string, mixed> $data */
    private static function verifyCounts(array $data, string $role): void
    {
        $packages = Decoded::int($data['packages'] ?? null);
        $edges = Decoded::int($data['edges'] ?? null);
        $scopes = Decoded::map($data['scopes'] ?? null);
        if (null === $packages || $packages < 1 || null === $edges || $edges < 0 || null === $scopes) {
            throw DocumentationProvenanceException::dependencyEvidenceMismatch();
        }
        self::verifyScopes($scopes, $role, $packages);
        self::verifyAudit($data['auditReport'] ?? null, $packages);
    }

    /** @param array<string, mixed> $scopes */
    private static function verifyScopes(array $scopes, string $role, int $packages): void
    {
        if ([] !== array_diff(array_keys($scopes), 'project' === $role ? ['runtime', 'development'] : ['toolchain'])) {
            throw DocumentationProvenanceException::dependencyEvidenceMismatch();
        }
        $count = 0;
        foreach ($scopes as $size) {
            if (! \is_int($size) || $size < 1 || $size > $packages - $count) {
                throw DocumentationProvenanceException::dependencyEvidenceMismatch();
            }
            $count += $size;
        }
        if ($count !== $packages) {
            throw DocumentationProvenanceException::dependencyEvidenceMismatch();
        }
    }

    private static function verifyAudit(mixed $value, int $packages): void
    {
        $audit = Decoded::map($value);
        $dependencies = Decoded::map($audit['dependencies'] ?? null);
        $vulnerabilities = Decoded::map($audit['vulnerabilities'] ?? null);
        if (2 !== ($audit['reportVersion'] ?? null) || $packages !== ($dependencies['total'] ?? null)
            || ['info' => 0, 'low' => 0, 'moderate' => 0, 'high' => 0, 'critical' => 0, 'total' => 0] !== $vulnerabilities) {
            throw DocumentationProvenanceException::dependencyEvidenceMismatch();
        }
    }

    /** @param array<string, mixed> $data */
    private static function verifyRawAudit(string $path, array $data): void
    {
        $bytes = self::readAudit($path, Decoded::string($data['auditSha256'] ?? null));
        $raw = self::decodeAudit($bytes);
        $report = Decoded::map($data['auditReport'] ?? null);
        $metadata = self::auditMetadata($raw);
        if (null === $report || ($metadata['dependencies'] ?? null) !== ($report['dependencies'] ?? null)
            || ($metadata['vulnerabilities'] ?? null) !== ($report['vulnerabilities'] ?? null)) {
            throw DocumentationProvenanceException::dependencyEvidenceMismatch();
        }
    }

    /**
     * @param array<string, mixed> $raw
     * @return array<string, mixed>
     */
    private static function auditMetadata(array $raw): array
    {
        if (['auditReportVersion', 'vulnerabilities', 'metadata'] !== array_keys($raw) || 2 !== $raw['auditReportVersion']
            || [] !== Decoded::map($raw['vulnerabilities'])) {
            throw DocumentationProvenanceException::dependencyEvidenceMismatch();
        }
        $metadata = Decoded::map($raw['metadata']);
        if (null === $metadata) {
            throw DocumentationProvenanceException::dependencyEvidenceMismatch();
        }

        return $metadata;
    }

    private static function readAudit(string $path, ?string $expected): string
    {
        $bytes = @file_get_contents($path, false, null, 0, 16_777_217);
        if (false === $bytes || '' === $bytes || \strlen($bytes) > 16_777_216 || hash('sha256', $bytes) !== $expected) {
            throw DocumentationProvenanceException::dependencyEvidenceMismatch();
        }

        return $bytes;
    }

    /** @return array<string, mixed> */
    private static function decodeAudit(string $bytes): array
    {
        try {
            $object = Decoded::object(json_decode($bytes, false, 16, JSON_THROW_ON_ERROR)) ?? throw DocumentationProvenanceException::dependencyEvidenceMismatch();
            $data = Decoded::map(json_decode($bytes, true, 16, JSON_THROW_ON_ERROR)) ?? throw DocumentationProvenanceException::dependencyEvidenceMismatch();
            $encoded = json_encode($object, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
            $canonical = preg_replace_callback('/^ +/m', static fn(array $match): string => str_repeat(' ', intdiv(\strlen($match[0]), 2)), $encoded) ?? throw DocumentationProvenanceException::dependencyEvidenceMismatch();
            if ($canonical . "\n" !== $bytes) {
                throw DocumentationProvenanceException::dependencyEvidenceMismatch();
            }

            return $data;
        } catch (JsonException) {
            throw DocumentationProvenanceException::dependencyEvidenceMismatch();
        }
    }

    public static function fileDigest(string $path): string
    {
        $file = PortalFileDigest::measureArtifact(\dirname($path), basename($path), 16_777_216);
        if (0 === $file->bytes) {
            throw DocumentationProvenanceException::dependencyEvidenceMismatch();
        }

        return $file->sha256;
    }
}
