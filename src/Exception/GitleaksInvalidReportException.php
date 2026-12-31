<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Exception;

use InvalidArgumentException;
use KaririCode\Contract\Exception\Runtime;

/**
 * The report of Gitleaks contradicts its exit status or holds a finding the adapter cannot normalize.
 *
 * @internal
 */
final class GitleaksInvalidReportException extends InvalidArgumentException implements Runtime
{
    private function __construct(string $message)
    {
        parent::__construct($message, 9683);
    }

    public static function reportIsNotAList(): self
    {
        return new self('Invalid Gitleaks report.');
    }

    public static function exitCodeOrLogMismatch(): self
    {
        return new self('Gitleaks exit status or log contradicts its report.');
    }

    public static function unsupportedOrUnredactedFinding(): self
    {
        return new self('Unsupported or unredacted Gitleaks finding.');
    }

    public static function invalidFindingLocation(): self
    {
        return new self('Invalid Gitleaks finding location.');
    }
}
