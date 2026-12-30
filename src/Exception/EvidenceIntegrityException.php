<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Exception;

use InvalidArgumentException;
use KaririCode\Contract\Exception\Runtime;

/**
 * An evidence document is too large, or its bytes do not match the digest carried apart from it.
 *
 * @internal
 */
final class EvidenceIntegrityException extends InvalidArgumentException implements Runtime
{
    private function __construct(string $message)
    {
        parent::__construct($message, 9625);
    }

    public static function documentExceedsByteBudget(): self
    {
        return new self('Evidence to verify exceeds its byte budget.');
    }

    public static function independentDigestIsMalformed(): self
    {
        return new self('Expected evidence digest is not a lower-case SHA-256.');
    }

    public static function independentDigestDoesNotMatch(): self
    {
        return new self('Evidence does not have the expected digest.');
    }
}
