<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Exception;

use InvalidArgumentException;
use KaririCode\Contract\Exception\Configuration;

/**
 * A field of a security finding is outside its closed set, malformed or inconsistent with another field.
 *
 * @internal
 */
final class InvalidSecurityFindingException extends InvalidArgumentException implements Configuration
{
    private function __construct(string $message)
    {
        parent::__construct($message, 9801);
    }

    public static function invalidEnvelope(): self
    {
        return new self('Invalid finding envelope.');
    }

    public static function invalidIdentity(): self
    {
        return new self('Invalid finding identity.');
    }

    public static function invalidOrigin(): self
    {
        return new self('Invalid finding origin.');
    }

    public static function invalidSubject(): self
    {
        return new self('Invalid finding subject.');
    }

    public static function invalidNonSourceSubject(): self
    {
        return new self('Invalid non-source subject.');
    }

    public static function invalidSourceLocation(): self
    {
        return new self('Invalid source location.');
    }

    public static function invalidClassification(): self
    {
        return new self('Invalid finding classification.');
    }

    public static function invalidVulnerabilityIdentifier(): self
    {
        return new self('Invalid vulnerability identifier.');
    }

    public static function invalidCvss(): self
    {
        return new self('Invalid reported CVSS metadata.');
    }
}
