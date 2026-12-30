<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Exception;

use KaririCode\Contract\Exception\Configuration;
use RuntimeException;

/**
 * Valgrind, which counts the instructions, is not installed where PHP runs.
 *
 * @internal
 */
final class ValgrindUnavailableException extends RuntimeException implements Configuration
{
    private function __construct(string $message)
    {
        parent::__construct(message: $message, code: 9726);
    }

    public static function notInstalled(): self
    {
        return new self('Valgrind is not installed where PHP runs: install it (apt-get install valgrind), or add it to the container image.');
    }
}
