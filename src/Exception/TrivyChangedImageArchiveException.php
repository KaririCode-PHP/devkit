<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Exception;

use InvalidArgumentException;
use KaririCode\Contract\Exception\Runtime;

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
