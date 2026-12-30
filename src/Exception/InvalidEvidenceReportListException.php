<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Exception;

use InvalidArgumentException;
use KaririCode\Contract\Exception\Runtime;

/**
 * The provider reports of a decoded evidence document are not a list.
 *
 * @internal
 */
final class InvalidEvidenceReportListException extends InvalidArgumentException implements Runtime
{
    private function __construct()
    {
        parent::__construct('Invalid evidence reports.', 9622);
    }

    public static function decodedListIsInvalid(): self
    {
        return new self();
    }
}
