<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Exception;

use InvalidArgumentException;
use KaririCode\Contract\Exception\Runtime;

/**
 * The report of ZAP is missing, unsupported or describes requests outside the authorized target.
 *
 * @internal
 */
final class ZapInvalidReportException extends InvalidArgumentException implements Runtime
{
    private function __construct(string $message)
    {
        parent::__construct($message, 9653);
    }

    public static function tooManyAlerts(): self
    {
        return new self('ZAP reported more alerts than one report holds.');
    }

    public static function missingOrOversized(): self
    {
        return new self('ZAP wrote no report, or one too large to read.');
    }

    public static function unsupportedSchemaOrVersion(): self
    {
        return new self('Unsupported ZAP report, or the launcher is not the declared release.');
    }

    public static function noTargetRequest(): self
    {
        return new self('ZAP reports no request to the target.');
    }

    public static function invalidSite(): self
    {
        return new self('Invalid ZAP site.');
    }

    public static function siteOutsideTarget(): self
    {
        return new self('ZAP reports a site that is not the target.');
    }

    public static function invalidAlert(): self
    {
        return new self('Invalid ZAP alert.');
    }

    public static function invalidAlertInstance(): self
    {
        return new self('Invalid ZAP alert instance.');
    }

    public static function requestOutsideTarget(): self
    {
        return new self('ZAP reports a request outside the target.');
    }

    public static function requestTooLong(): self
    {
        return new self('ZAP reports a request too long to name.');
    }
}
