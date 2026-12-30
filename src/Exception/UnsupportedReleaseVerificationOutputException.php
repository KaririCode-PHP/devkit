<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Exception;

use InvalidArgumentException;
use JsonException;
use KaririCode\Contract\Exception\Runtime;

/**
 * The GitHub CLI answered the verification of an attestation in a format this release does not know.
 *
 * @internal
 */
final class UnsupportedReleaseVerificationOutputException extends InvalidArgumentException implements Runtime
{
    private function __construct(?JsonException $previous)
    {
        parent::__construct(message: 'Invalid verification output.', code: 9923, previous: $previous);
    }

    public static function malformedJson(JsonException $previous): self
    {
        return new self($previous);
    }

    public static function invalidEntryList(): self
    {
        return new self(null);
    }
}
