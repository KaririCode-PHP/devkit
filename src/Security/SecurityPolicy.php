<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

use KaririCode\Devkit\Exception\InvalidSecurityPolicyException;

/**
 * The severity from which a finding blocks. A finding whose severity nobody graded always blocks.
 *
 * @internal
 */
final readonly class SecurityPolicy
{
    /** The version of the document that holds a policy. */
    public const string VERSION = '1.0';

    public function __construct(public Severity $minimumBlockingSeverity)
    {
        if (Severity::Unknown === $minimumBlockingSeverity) {
            throw InvalidSecurityPolicyException::schemaOrSeverityIsInvalid();
        }
    }

    public function blocks(Severity $severity): bool
    {
        return Severity::Unknown === $severity || $severity->rank() >= $this->minimumBlockingSeverity->rank();
    }
}
