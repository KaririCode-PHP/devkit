<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Exception;

use InvalidArgumentException;
use JsonException;
use KaririCode\Contract\Exception\Configuration;
use Throwable;

/**
 * The committed baseline of the performance audit is unreadable or malformed.
 *
 * @internal
 */
final class InvalidPerformanceBaselineException extends InvalidArgumentException implements Configuration
{
    private function __construct(string $message, public readonly ?string $path = null, ?Throwable $previous = null)
    {
        parent::__construct(message: $message, code: 9721, previous: $previous);
    }

    public static function unreadable(string $path): self
    {
        return new self('Cannot read the performance baseline ' . self::safePath($path) . ' (at most 1 MiB).', $path);
    }

    public static function invalidDocument(?JsonException $previous = null): self
    {
        return new self('The performance baseline must be a JSON object of finding keys (rule:file:line:occurrence) and non-empty reasons.', previous: $previous);
    }

    private static function safePath(string $path): string
    {
        return 1 === preg_match('/\A\P{C}{1,1024}\z/u', $path) ? $path : '(unprintable path)';
    }
}
