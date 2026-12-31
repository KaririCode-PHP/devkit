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
    public const string VERSION = '1.0';

    /** @return array<string, string|int|null> The fields in the lexical order of the canonical record */
    public static function fields(SecurityFinding $finding): array
    {
        $classification = $finding->classification;

        return [
            'category' => $finding->category->value,
            'confidence' => $classification->confidence->value,
            'cve' => $classification->cve?->id,
            'cvss_tenths' => $classification->cvss?->tenths,
            'cvss_vector' => $classification->cvss?->vector,
            'cwe' => $classification->cwe?->id,
            'line' => $finding->line,
            'occurrence' => $finding->occurrence,
            'provider' => $finding->provider,
            'provider_sha256' => $finding->providerSha256->digits,
            'provider_version' => $finding->providerVersion,
            'rule' => $finding->rule,
            'schema_version' => self::VERSION,
            'severity' => $classification->severity->value,
            'subject' => $finding->subject,
            'subject_kind' => $finding->subjectKind->value,
        ];
    }

    /** The canonical bytes that evidence and blocking reasons digest. */
    public static function canonicalJson(SecurityFinding $finding): string
    {
        return json_encode(self::fields($finding), JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
    }
}
