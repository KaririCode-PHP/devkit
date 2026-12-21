<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

use KaririCode\Devkit\Core\Decoded;
use KaririCode\Devkit\Exception\InvalidSecurityPolicyException;

final readonly class SecurityPolicy
{
    private const array RANK = ['info' => 0, 'low' => 1, 'medium' => 2, 'high' => 3, 'critical' => 4];

    private function __construct(public string $minimumBlockingSeverity) {}

    /** @param array<string, mixed> $input Already decoded owner-controlled data */
    public static function fromArray(array $input): self
    {
        ksort($input, SORT_STRING);
        $minimum = Decoded::string($input['minimum_blocking_severity'] ?? null);
        if (['minimum_blocking_severity', 'schema_version'] !== array_keys($input)
            || '1.0' !== $input['schema_version']
            || null === $minimum
            || ! isset(self::RANK[$minimum])) {
            throw InvalidSecurityPolicyException::schemaOrSeverityIsInvalid();
        }

        return new self($minimum);
    }

    public function blocks(string $severity): bool
    {
        return ! isset(self::RANK[$severity]) || self::RANK[$severity] >= self::RANK[$this->minimumBlockingSeverity];
    }
}
