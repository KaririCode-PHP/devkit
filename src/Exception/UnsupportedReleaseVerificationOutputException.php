<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Exception;

use InvalidArgumentException;
use JsonException;
use KaririCode\Contract\Exception\Runtime;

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
