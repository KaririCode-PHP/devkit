<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Exception;

use InvalidArgumentException;
use KaririCode\Contract\Exception\Runtime;

/**
 * The image archive changed while Trivy scanned it, so the report describes other bytes.
 *
 * @internal
 */
final class TrivyChangedImageArchiveException extends InvalidArgumentException implements Runtime
{
    private function __construct()
    {
        parent::__construct('The image archive changed during the scan.', 9644);
    }

    public static function changedDuringScan(): self
    {
        return new self();
    }
}
