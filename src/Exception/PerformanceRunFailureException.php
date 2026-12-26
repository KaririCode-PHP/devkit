<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Exception;

use KaririCode\Contract\Exception\Runtime;
use KaririCode\Devkit\Performance\RunMode;
use KaririCode\Devkit\Performance\RuntimeRecord;
use KaririCode\Devkit\Performance\Workload;
use Throwable;

final class PerformanceRunFailureException extends PerformanceMeasurementException implements Runtime
{
    private function __construct(string $message, public readonly ?int $exitCode = null, public readonly ?RunMode $mode = null, ?Throwable $previous = null)
    {
        parent::__construct(message: $message, code: 9728, previous: $previous);
    }

    public static function executionFailed(Workload $workload, int $passes, RunMode $mode, int $exitCode): self
    {
        return new self(message: \sprintf(
            '%s with %d passes in mode %s failed (exit %d).',
            self::safeScriptName($workload->script),
            $passes,
            $mode->value,
            $exitCode,
        ), exitCode: $exitCode, mode: $mode);
    }

    public static function missingRuntimeRecord(MissingMeasuredRuntimeRecordException $previous): self
    {
        return new self('The measured process left no runtime record.', previous: $previous);
    }

    public static function unexpectedMode(RunMode $mode, RuntimeRecord $runtime): self
    {
        return new self('Mode ' . $mode->value . ': ' . ($mode->refusal($runtime) ?? 'The runtime record does not match the requested mode.'), mode: $mode);
    }

    public static function noMeasuredDelta(int $shorter, int $longer): self
    {
        return new self(message: \sprintf('A pass cost nothing: %d then %d instructions.', $shorter, $longer));
    }

    public static function inconsistentRuntime(): self
    {
        return new self('The measurements reported different PHP versions.');
    }

    public static function invalidInstructionCount(): self
    {
        return new self('Cachegrind did not report a single valid instruction count.');
    }

    private static function safeScriptName(string $path): string
    {
        $name = basename($path);

        return 1 === preg_match('/\A\P{C}{1,255}\z/u', $name) ? $name : '(unprintable script name)';
    }
}
