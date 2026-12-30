<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

/**
 * Projects an immutable SecurityFinding into its versioned interchange record (schema 1.0).
 *
 * @internal
 */
final class SecurityFindingRecord
{
    /** @return array<string, string|int|null> The fields in the lexical order of the canonical record */
    public static function fields(SecurityFinding $finding): array
    {
        return [
            'category' => $finding->category,
            'confidence' => $finding->confidence,
            'cve' => $finding->cve,
            'cvss_tenths' => $finding->cvssTenths,
            'cvss_vector' => $finding->cvssVector,
            'cwe' => $finding->cwe,
            'line' => $finding->line,
            'occurrence' => $finding->occurrence,
            'provider' => $finding->provider,
            'provider_sha256' => $finding->providerSha256,
            'provider_version' => $finding->providerVersion,
            'rule' => $finding->rule,
            'schema_version' => '1.0',
            'severity' => $finding->severity,
            'subject' => $finding->subject,
            'subject_kind' => $finding->subjectKind,
        ];
    }

    /** The canonical bytes that evidence and blocking reasons digest. */
    public static function canonicalJson(SecurityFinding $finding): string
    {
        return json_encode(self::fields($finding), JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
    }
}
