<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Exception;

use InvalidArgumentException;
use KaririCode\Contract\Exception\Runtime;

/**
 * Composer completed, but its result cannot establish audit coverage.
 *
 * @internal
 */
final class InvalidComposerAuditReportException extends InvalidArgumentException implements Runtime
{
    private function __construct(string $message)
    {
        parent::__construct($message, 9604);
    }

    public static function diagnosticOutputPresent(): self
    {
        return new self('Composer audit did not produce an admissible result.');
    }

    public static function exitStatusContradictsReport(): self
    {
        return new self('Composer audit exit status contradicts its report.');
    }

    public static function missingRequiredSections(): self
    {
        return new self('Composer audit report is incomplete.');
    }

    public static function unsupportedReportSections(): self
    {
        return new self('Unsupported or incomplete Composer audit report.');
    }

    public static function invalidAdvisoryList(): self
    {
        return new self('Invalid Composer advisory list.');
    }

    public static function invalidAdvisoryIdentity(): self
    {
        return new self('Invalid Composer advisory identity.');
    }

    public static function invalidAdvisoryCve(): self
    {
        return new self('Invalid Composer advisory CVE.');
    }

    public static function invalidAbandonedPackage(): self
    {
        return new self('Invalid abandoned package report.');
    }

    public static function invalidAuditMap(): self
    {
        return new self('Invalid Composer audit map.');
    }

    public static function invalidPackageName(): self
    {
        return new self('Invalid Composer package name.');
    }
}
