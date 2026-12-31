<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Exception;

use InvalidArgumentException;
use KaririCode\Contract\Exception\Runtime;

/**
 * A provider report of a decoded evidence document is malformed.
 *
 * @internal
 */
final class InvalidEvidenceReportException extends InvalidArgumentException implements Runtime
{
    private function __construct(string $message)
    {
        parent::__construct($message, 9628);
    }

    public static function recordIsMalformed(): self
    {
        return new self('Invalid evidence report.');
    }

    public static function identityIsMalformed(): self
    {
        return new self('Invalid evidence report identity.');
    }

    public static function statusOrFindingsAreMalformed(): self
    {
        return new self('Invalid evidence report status or findings.');
    }
}
