<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Exception;

use InvalidArgumentException;
use KaririCode\Contract\Exception\Configuration;

/**
 * A document of `adoption:review` is not a readable local JSON object of at most 256 KiB.
 *
 * @internal
 */
final class AdoptionReviewDocumentException extends InvalidArgumentException implements Configuration
{
    private function __construct(string $message)
    {
        parent::__construct($message, 9861);
    }

    public static function notLocalFile(): self
    {
        return new self('Expected a local JSON file.');
    }

    public static function unreadableOrOversized(): self
    {
        return new self('JSON file is unreadable or larger than 256 KiB.');
    }

    public static function notJsonObject(): self
    {
        return new self('Expected a JSON object.');
    }
}
