<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Exception;

use JsonException;
use KaririCode\Contract\Exception\Runtime;

/**
 * The output of `composer audit` is not valid JSON.
 *
 * @internal
 */
final class InvalidComposerAuditJsonException extends JsonException implements Runtime
{
    private function __construct(JsonException $previous)
    {
        parent::__construct(message: 'Composer audit output is not valid JSON.', code: 9605, previous: $previous);
    }

    public static function decodingFailed(JsonException $failure): self
    {
        return new self($failure);
    }
}
