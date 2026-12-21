<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Exception;

use InvalidArgumentException;
use KaririCode\Contract\Exception\Configuration;

final class ZapInvalidScannerConfigurationException extends InvalidArgumentException implements Configuration
{
    private function __construct()
    {
        parent::__construct('Unsupported ZAP version or proxy port.', 9650);
    }

    public static function unsupportedVersionOrProxyPort(): self
    {
        return new self();
    }
}
