<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Exception;

use InvalidArgumentException;
use KaririCode\Contract\Exception\Configuration;

/**
 * An adoption scenario lacks a field, or one of its fields has an unsupported value.
 *
 * @internal
 */
final class InvalidAdoptionScenarioException extends InvalidArgumentException implements Configuration
{
    private function __construct(string $message, public readonly ?string $field)
    {
        parent::__construct($message, 9750);
    }

    public static function unsupportedVersionOrProfile(): self
    {
        return new self('Unsupported scenario version or profile.', null);
    }

    public static function invalidExitStatus(): self
    {
        return new self('Expected an integer exit status.', null);
    }

    public static function invalidStdout(): self
    {
        return new self('Expected stdout as a string.', null);
    }

    public static function invalidRevision(): self
    {
        return new self('Scenario revision must be a full Git SHA.', null);
    }

    public static function emptyField(string $field): self
    {
        return new self('Expected a non-empty adoption scenario field.', $field);
    }

    public static function invalidList(string $field): self
    {
        return new self('Expected a non-empty string list in the adoption scenario.', $field);
    }
}
