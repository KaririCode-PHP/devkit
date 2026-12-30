<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

use KaririCode\Devkit\ValueObject\Sha256;

/**
 * Projects the context of a scan into the record that evidence holds, and whose digest is the scope of its reports.
 *
 * @internal
 */
final class EvidenceContextRecord
{
    /** @return array<string, string|bool> */
    public static function fields(EvidenceContext $context): array
    {
        return [
            'schema_version' => '1.0',
            'revision' => $context->source->revision->digits,
            'source_sha256' => $context->source->sha256->digits,
            'dirty' => $context->source->dirty,
            'run_id' => $context->runId->digits,
            'configuration_sha256' => self::digest(SecurityConfigurationRecord::fields($context->configuration)),
            'policy_sha256' => self::digest(['schema_version' => SecurityPolicy::VERSION, 'minimum_blocking_severity' => $context->policy->minimumBlockingSeverity->value]),
        ];
    }

    /** @param array<string, mixed> $record */
    private static function digest(array $record): string
    {
        return Sha256::of(json_encode($record, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES))->digits;
    }
}
