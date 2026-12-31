<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Exception;

use JsonException;
use KaririCode\Contract\Exception\Runtime;
use RuntimeException;

/**
 * The bundled manifest of the KaririCode Specification is missing, damaged or not the pinned one.
 *
 * @internal
 */
final class BundledSpecificationException extends RuntimeException implements Runtime
{
    private function __construct(string $message, ?JsonException $previous = null)
    {
        parent::__construct(message: $message, code: 19440, previous: $previous);
    }

    public static function pinMismatch(): self
    {
        return new self('The bundled specification manifest does not match the SHA-256 of its pin.');
    }

    public static function missingDocument(string $document): self
    {
        return new self('The bundled specification is missing ' . $document . '.');
    }

    public static function invalidJson(string $document, JsonException $failure): self
    {
        return new self('The bundled specification ' . $document . ' is not valid JSON.', $failure);
    }

    public static function invalidField(string $field): self
    {
        return new self('The bundled specification has no valid ' . $field . '.');
    }
}
