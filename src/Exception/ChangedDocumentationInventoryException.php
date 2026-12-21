<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Exception;

use KaririCode\Contract\Exception\Runtime;
use RuntimeException;

final class ChangedDocumentationInventoryException extends RuntimeException implements Runtime
{
    private function __construct()
    {
        parent::__construct('Documentation inventory changed during export.', 9967);
    }

    public static function changedDuringExport(): self
    {
        return new self();
    }
}
