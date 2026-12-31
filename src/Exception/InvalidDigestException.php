<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Exception;

use InvalidArgumentException;
use KaririCode\Contract\Exception\Configuration;

/**
 * A text was given as the digest of some bytes or of a commit and is not one.
 *
 * @internal
 */
final class InvalidDigestException extends InvalidArgumentException implements Configuration
{
    private function __construct(string $message)
    {
        parent::__construct($message, 9869);
    }

    public static function notSha256(): self
    {
        return new self('A SHA-256 digest has 64 lowercase hexadecimal digits.');
    }

    public static function notRevision(): self
    {
        return new self('A Git revision has 40 or 64 lowercase hexadecimal digits.');
    }
}
