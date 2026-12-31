<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Exception;

use InvalidArgumentException;
use JsonException;
use KaririCode\Contract\Exception\Configuration;

/**
 * The owner's policy document is malformed, not canonical or not the one its digest names.
 *
 * @internal
 */
final class InvalidTrustedPolicyException extends InvalidArgumentException implements Configuration
{
    private function __construct(string $message, ?JsonException $previous = null)
    {
        parent::__construct(message: $message, code: 9804, previous: $previous);
    }

    public static function invalidJson(JsonException $failure): self
    {
        return new self('Invalid policy JSON.', $failure);
    }

    public static function invalidDocument(): self
    {
        return new self('Invalid policy document.');
    }

    public static function invalidProperty(): self
    {
        return new self('Invalid policy property.');
    }

    public static function nonCanonicalDocument(): self
    {
        return new self('Policy document is not canonical.');
    }

    public static function ownerDocumentIntegrityFailed(): self
    {
        return new self('Owner document integrity check failed.');
    }
}
