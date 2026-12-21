<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Exception;

use InvalidArgumentException;
use KaririCode\Contract\Exception\Configuration;

final class PsalmUnauditableSourceException extends InvalidArgumentException implements Configuration
{
    private function __construct()
    {
        parent::__construct('The source cannot be analysed reliably.', 9671);
    }

    public static function targetRefused(): self
    {
        return new self();
    }
}
