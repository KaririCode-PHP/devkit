<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Exception;

use InvalidArgumentException;
use KaririCode\Contract\Exception\Configuration;

/**
 * A documentation command received an argument it does not accept.
 *
 * @internal
 */
final class InvalidDocumentationCommandArgumentsException extends InvalidArgumentException implements Configuration
{
    private function __construct(string $message)
    {
        parent::__construct($message, 9870);
    }

    public static function withManifest(): self
    {
        return new self('Expected --require-manifest or no arguments.');
    }

    public static function withStrictMode(): self
    {
        return new self('Expected --strict or no arguments.');
    }

    public static function withCompletionRequirement(): self
    {
        return new self('Expected --require-complete or no arguments.');
    }

    public static function withPercentageMinimum(): self
    {
        return new self('Expected --min=0..100 or no arguments.');
    }

    public static function duringExtraction(): self
    {
        return new self('Unexpected documentation extraction arguments.');
    }

    public static function duringExport(): self
    {
        return new self('Expected --provenance, --release=TAG or no arguments.');
    }

    public static function duringCheck(): self
    {
        return new self('Unexpected documentation check arguments.');
    }

    public static function duringInventory(): self
    {
        return new self('Unexpected documentation command arguments.');
    }

    public static function duringReferenceCheck(): self
    {
        return new self('Unexpected reference check arguments.');
    }
}
