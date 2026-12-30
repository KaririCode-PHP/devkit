<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

/**
 * A report of a control as a summary names it: the file beside the summary, its SHA-256 and its size.
 *
 * @internal
 */
final readonly class RecordedReport
{
    public function __construct(
        public ReportFile $file,
        public string $sha256,
        public int $bytes,
    ) {}
}
