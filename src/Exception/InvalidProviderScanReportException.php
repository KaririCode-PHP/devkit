<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Exception;

use InvalidArgumentException;
use KaririCode\Contract\Exception\Configuration;

/**
 * A scan report names an invalid provider or holds more findings than one report may.
 *
 * @internal
 */
final class InvalidProviderScanReportException extends InvalidArgumentException implements Configuration
{
    private function __construct(string $message)
    {
        parent::__construct($message, 9925);
    }

    public static function malformedMetadata(): self
    {
        return new self('Invalid provider report metadata.');
    }

    public static function wrongFindingType(): self
    {
        return new self('Invalid finding in provider report.');
    }
}
