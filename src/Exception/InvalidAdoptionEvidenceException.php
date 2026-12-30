<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Exception;

use InvalidArgumentException;
use KaririCode\Contract\Exception\Configuration;

/**
 * The recorded evidence of an adoption scenario is malformed or belongs to another scenario.
 *
 * @internal
 */
final class InvalidAdoptionEvidenceException extends InvalidArgumentException implements Configuration
{
    private function __construct(string $message, public readonly ?string $field)
    {
        parent::__construct($message, 9751);
    }

    public static function invalidExitStatus(): self
    {
        return new self('Expected a recorded integer exit status.', null);
    }

    public static function invalidStdout(): self
    {
        return new self('Expected recorded stdout as a string.', null);
    }

    /** @param string $field The field of the evidence that names another scenario */
    public static function unexpectedIdentity(string $field): self
    {
        return new self(\sprintf('Evidence does not match the requested %s.', $field), $field);
    }

    public static function invalidCommand(): self
    {
        return new self('Expected a non-empty string list for the recorded command.', null);
    }
}
