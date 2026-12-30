<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Exception;

use InvalidArgumentException;
use KaririCode\Contract\Exception\Runtime;

/**
 * The private directory of a scan, or the PHP the scanners need in it, cannot be prepared.
 *
 * @internal
 */
final class ScanWorkspaceException extends InvalidArgumentException implements Runtime
{
    private function __construct(string $message)
    {
        parent::__construct($message, 9867);
    }

    public static function directoryUnavailable(): self
    {
        return new self('Workspace cannot be created.');
    }

    public static function phpUnavailable(): self
    {
        return new self('PHP runtime cannot be exposed to the tools.');
    }
}
