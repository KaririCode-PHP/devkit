<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Exception;

use InvalidArgumentException;
use KaririCode\Contract\Exception\Configuration;

/**
 * The configured arguments of a security provider are not ones its adapter admits.
 *
 * @internal
 */
final class InvalidSecurityAdapterArgumentsException extends InvalidArgumentException implements Configuration
{
    private function __construct(string $message)
    {
        parent::__construct($message, 9922);
    }

    public static function notAList(): self
    {
        return new self('Invalid adapter arguments.');
    }

    public static function inadmissibleArgument(): self
    {
        return new self('Invalid adapter argument.');
    }
}
