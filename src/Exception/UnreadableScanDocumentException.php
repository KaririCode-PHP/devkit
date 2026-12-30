<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Exception;

use InvalidArgumentException;
use KaririCode\Contract\Exception\Configuration;

/**
 * A document the owner gives to a scan cannot be read.
 *
 * @internal
 */
final class UnreadableScanDocumentException extends InvalidArgumentException implements Configuration
{
    private function __construct(string $message)
    {
        parent::__construct($message, 9864);
    }

    public static function policy(): self
    {
        return new self('Unreadable policy.');
    }

    public static function authorization(): self
    {
        return new self('Unreadable authorization.');
    }

    public static function ownerDocument(): self
    {
        return new self('Unreadable owner document.');
    }
}
