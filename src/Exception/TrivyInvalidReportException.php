<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Exception;

use InvalidArgumentException;
use KaririCode\Contract\Exception\Runtime;

/**
 * The report of Trivy is missing, contradicts its exit status or does not describe the selected image.
 *
 * @internal
 */
final class TrivyInvalidReportException extends InvalidArgumentException implements Runtime
{
    private function __construct(string $message)
    {
        parent::__construct($message, 9643);
    }

    public static function invalidInventoryOrExitCode(): self
    {
        return new self('Trivy checked no package inventory, or its exit status contradicts its report.');
    }

    public static function missingOrOversized(): self
    {
        return new self('Trivy wrote no report, or one too large to read.');
    }

    public static function unsupportedSchemaOrVersion(): self
    {
        return new self('Unsupported Trivy report, or the executable is not the declared release.');
    }

    public static function imageMismatch(): self
    {
        return new self('Trivy does not report the selected image.');
    }

    public static function invalidResults(): self
    {
        return new self('Invalid Trivy results.');
    }

    public static function unsupportedResult(): self
    {
        return new self('Unsupported Trivy result.');
    }

    public static function invalidVulnerability(): self
    {
        return new self('Invalid Trivy vulnerability.');
    }

    public static function invalidOperatingSystem(): self
    {
        return new self('Invalid Trivy operating system report.');
    }

    public static function tooManyVulnerabilities(): self
    {
        return new self('Trivy reported more vulnerabilities than one report holds.');
    }
}
