<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Exception;

use InvalidArgumentException;
use JsonException;
use KaririCode\Contract\Exception\Runtime;

/**
 * An evidence document is not valid JSON.
 *
 * @internal
 */
final class InvalidEvidenceJsonException extends InvalidArgumentException implements Runtime
{
    private function __construct(JsonException $previous)
    {
        parent::__construct(message: 'Invalid evidence JSON.', code: 9627, previous: $previous);
    }

    public static function decodingFailed(JsonException $previous): self
    {
        return new self($previous);
    }
}
