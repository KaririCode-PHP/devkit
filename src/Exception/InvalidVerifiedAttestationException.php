<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Exception;

use InvalidArgumentException;
use KaririCode\Contract\Exception\Runtime;

/**
 * A verified attestation lacks the certificate, the predicate or the subjects that identify the artifact.
 *
 * @internal
 */
final class InvalidVerifiedAttestationException extends InvalidArgumentException implements Runtime
{
    private function __construct(string $message)
    {
        parent::__construct($message, 9924);
    }

    public static function missingCertificateOrPredicate(): self
    {
        return new self('The verified attestation has no certificate or no predicate type.');
    }

    public static function invalidSubjects(): self
    {
        return new self('The verified attestation has no subject list, or one over the limit.');
    }
}
