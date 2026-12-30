<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Exception;

use KaririCode\Contract\Exception\Runtime;
use RuntimeException;

/**
 * The collected stack samples cannot serve as evidence of the workload.
 *
 * @internal
 */
final class InvalidPerfProfileEvidenceException extends RuntimeException implements Runtime
{
    private function __construct(string $message)
    {
        parent::__construct(message: $message, code: 9709);
    }

    public static function workloadChanged(): self
    {
        return new self('The workload changed during collection; evidence is incomplete.');
    }

    public static function unusableRecord(): self
    {
        return new self('Excimer did not produce a usable profile record.');
    }

    public static function noValidSamples(): self
    {
        return new self('No valid stack sample was collected for the unchanged workload.');
    }
}
