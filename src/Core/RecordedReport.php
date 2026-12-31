<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

use KaririCode\Devkit\ValueObject\Sha256;

/**
 * Holds what a summary records about a report of a control: the file beside the summary, its SHA-256 and its size.
 *
 * @internal
 */
final readonly class RecordedReport
{
    public function __construct(
        public ReportFile $file,
        public Sha256 $sha256,
        public int $bytes,
    ) {}
}
