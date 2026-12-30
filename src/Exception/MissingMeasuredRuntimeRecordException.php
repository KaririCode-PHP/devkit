<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Exception;

use InvalidArgumentException;
use JsonException;
use KaririCode\Contract\Exception\Runtime;
use Throwable;

/**
 * A measured process ended without the record that says how it ran.
 *
 * @internal
 */
final class MissingMeasuredRuntimeRecordException extends InvalidArgumentException implements Runtime
{
    private function __construct(string $message, ?Throwable $previous = null)
    {
        parent::__construct(message: $message, code: 9723, previous: $previous);
    }

    public static function notProduced(?JsonException $previous = null): self
    {
        return new self('The measured process left no runtime record.', previous: $previous);
    }
}
