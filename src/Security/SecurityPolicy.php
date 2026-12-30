<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

use KaririCode\Devkit\Exception\InvalidSecurityPolicyException;

/**
 * The severity from which a finding blocks. A severity outside the ranked ones, `unknown` included, always blocks.
 *
 * @internal
 */
final readonly class SecurityPolicy
{
    private const array RANK = ['info' => 0, 'low' => 1, 'medium' => 2, 'high' => 3, 'critical' => 4];

    public function __construct(public string $minimumBlockingSeverity)
    {
        if (! isset(self::RANK[$minimumBlockingSeverity])) {
            throw InvalidSecurityPolicyException::schemaOrSeverityIsInvalid();
        }
    }

    public function blocks(string $severity): bool
    {
        return ! isset(self::RANK[$severity]) || self::RANK[$severity] >= self::RANK[$this->minimumBlockingSeverity];
    }
}
