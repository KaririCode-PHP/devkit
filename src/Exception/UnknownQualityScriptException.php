<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Exception;

use InvalidArgumentException;
use KaririCode\Contract\Exception\Configuration;

/**
 * No bundled quality script belongs to the requested command.
 *
 * @internal
 */
final class UnknownQualityScriptException extends InvalidArgumentException implements Configuration
{
    private function __construct()
    {
        parent::__construct('Unknown bundled quality command.', 9862);
    }

    public static function commandNotBundled(): self
    {
        return new self();
    }
}
