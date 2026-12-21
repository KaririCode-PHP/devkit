<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Exception;

use InvalidArgumentException;
use KaririCode\Contract\Exception\Configuration;

final class InvalidPerformanceWorkloadException extends InvalidArgumentException implements Configuration
{
    private function __construct(string $message)
    {
        parent::__construct(message: $message, code: 9724);
    }

    public static function invalidScriptOrWarmup(): self
    {
        return new self('A workload needs an absolute script path and 0 to 100 warm-up passes.');
    }
}
