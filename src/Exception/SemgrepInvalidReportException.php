<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Exception;

use InvalidArgumentException;
use KaririCode\Contract\Exception\Runtime;

/**
 * The report of Semgrep is partial, contradicts its exit status or holds a finding the adapter cannot normalize.
 *
 * @internal
 */
final class SemgrepInvalidReportException extends InvalidArgumentException implements Runtime
{
    private function __construct(string $message)
    {
        parent::__construct($message, 9663);
    }

    public static function invalidScopeOrExitCode(): self
    {
        return new self('Semgrep did not scan every file in scope, or its exit status contradicts its report.');
    }

    public static function partialFailedOrVersionMismatch(): self
    {
        return new self('Semgrep report is partial, failed or from another version.');
    }

    public static function invalidScannedPath(): self
    {
        return new self('Invalid Semgrep scanned path.');
    }

    public static function unsupportedFinding(): self
    {
        return new self('Unsupported Semgrep finding.');
    }

    public static function invalidFindingLocation(): self
    {
        return new self('Invalid Semgrep finding location.');
    }
}
