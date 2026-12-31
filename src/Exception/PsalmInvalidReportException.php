<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Exception;

use InvalidArgumentException;
use KaririCode\Contract\Exception\Runtime;

/**
 * The report of Psalm contradicts its exit status or holds an issue the adapter cannot normalize.
 *
 * @internal
 */
final class PsalmInvalidReportException extends InvalidArgumentException implements Runtime
{
    private function __construct(string $message)
    {
        parent::__construct($message, 9673);
    }

    public static function exitCodeMismatch(): self
    {
        return new self('Psalm exit status contradicts its report.');
    }

    public static function unsupportedIssue(): self
    {
        return new self('Unsupported Psalm issue.');
    }

    public static function issueOutsideSource(): self
    {
        return new self('Psalm reported an issue outside the analysed source.');
    }

    public static function invalidIssueLocation(): self
    {
        return new self('Invalid Psalm issue location.');
    }
}
