<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Exception;

use InvalidArgumentException;
use KaririCode\Contract\Exception\Runtime;

final class AssuranceSummaryBudgetException extends InvalidArgumentException implements Runtime
{
    private function __construct(string $message)
    {
        parent::__construct($message, 19441);
    }

    public static function bytesExceeded(): self
    {
        return new self('Summary byte budget exceeded.');
    }
}
