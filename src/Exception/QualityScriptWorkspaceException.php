<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Exception;

use KaririCode\Contract\Exception\Runtime;
use RuntimeException;

/**
 * A bundled quality script cannot be copied to where the project's PHP can run it.
 *
 * @internal
 */
final class QualityScriptWorkspaceException extends RuntimeException implements Runtime
{
    private function __construct(string $message)
    {
        parent::__construct($message, 9863);
    }

    public static function directoryUnavailable(): self
    {
        return new self('Cannot create quality-script directory.');
    }

    public static function fileAllocationFailed(): self
    {
        return new self('Cannot allocate quality-script file.');
    }

    public static function fileOutsideDirectory(): self
    {
        return new self('Quality-script allocation escaped its requested directory.');
    }

    public static function materializationFailed(): self
    {
        return new self('Cannot materialize bundled quality script.');
    }
}
