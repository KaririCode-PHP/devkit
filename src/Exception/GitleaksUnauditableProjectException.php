<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Exception;

use InvalidArgumentException;
use KaririCode\Contract\Exception\Configuration;

final class GitleaksUnauditableProjectException extends InvalidArgumentException implements Configuration
{
    private function __construct()
    {
        parent::__construct('The project cannot be scanned reliably.', 9681);
    }

    public static function targetRefused(): self
    {
        return new self();
    }
}
