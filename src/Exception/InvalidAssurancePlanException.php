<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Exception;

use InvalidArgumentException;
use KaririCode\Contract\Exception\Configuration;

/**
 * The `assurance` settings of a project name an unknown profile or control, or have the wrong shape.
 *
 * @internal
 */
final class InvalidAssurancePlanException extends InvalidArgumentException implements Configuration
{
    private function __construct(string $message, public readonly ?string $path)
    {
        parent::__construct($message, 9752);
    }

    public static function unknownProfile(): self
    {
        return new self('Unknown profile: the profiles are fast and standard.', null);
    }

    public static function invalidProfileSettings(): self
    {
        return new self('assurance: "profile" is fast or standard, and "profiles" is an array.', null);
    }

    public static function unknownControl(): self
    {
        return new self('Unknown control.', null);
    }

    public static function invalidControlMap(string $path): self
    {
        return new self('expected an array of controls.', $path);
    }

    public static function invalidControlSwitch(string $path): self
    {
        return new self('expected true, false or an array.', $path);
    }

    public static function invalidRequiredFlag(string $path): self
    {
        return new self('expected true or false.', $path);
    }

    public static function invalidArgumentList(string $path): self
    {
        return new self('expected a list of at most 32 strings.', $path);
    }

    public static function invalidArgument(string $path): self
    {
        return new self('each argument is a UTF-8 string of 1 to 1024 characters without control characters.', $path);
    }

    public static function unknownEntry(string $path): self
    {
        return new self('unknown entry.', $path);
    }

    /** Render the validated schema path at the CLI boundary, never the rejected value or key. */
    public function diagnostic(): string
    {
        return null === $this->path ? $this->getMessage() : $this->path . ': ' . $this->getMessage();
    }
}
