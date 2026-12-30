<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

use KaririCode\Devkit\Core\Decoded;
use KaririCode\Devkit\Exception\InvalidSecurityPolicyException;

/**
 * Decodes the versioned policy record (schema 1.0) at the interchange boundary.
 *
 * @internal
 */
final class SecurityPolicyReader
{
    /** @param array<string, mixed> $input Already decoded owner-controlled data */
    public static function read(array $input): SecurityPolicy
    {
        ksort($input, SORT_STRING);
        if (['minimum_blocking_severity', 'schema_version'] !== array_keys($input) || SecurityPolicy::VERSION !== $input['schema_version']) {
            throw InvalidSecurityPolicyException::schemaOrSeverityIsInvalid();
        }

        return new SecurityPolicy(Severity::tryFrom(Decoded::string($input['minimum_blocking_severity']) ?? '') ?? throw InvalidSecurityPolicyException::schemaOrSeverityIsInvalid());
    }
}
