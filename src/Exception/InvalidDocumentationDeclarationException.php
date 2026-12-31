<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Exception;

use KaririCode\Contract\Exception\Configuration;
use RuntimeException;

/**
 * A PHP declaration is incomplete, so its documentation cannot be extracted.
 *
 * @internal
 */
final class InvalidDocumentationDeclarationException extends RuntimeException implements Configuration
{
    private function __construct(string $message)
    {
        parent::__construct($message, 9753);
    }

    public static function unclosedParameterList(): self
    {
        return new self('Unclosed method parameter list.');
    }

    public static function unclosedSignature(): self
    {
        return new self('Unclosed method signature.');
    }

    public static function missingBody(): self
    {
        return new self('Missing declaration body.');
    }

    public static function missingRelationshipBody(): self
    {
        return new self('Missing type relationship body.');
    }

    public static function unclosedRelationshipBody(): self
    {
        return new self('Unclosed type relationship body.');
    }

    public static function unclosedTraitUse(): self
    {
        return new self('Unclosed trait use declaration.');
    }

    public static function unclosedTraitAdaptation(): self
    {
        return new self('Unclosed trait adaptation block.');
    }
}
