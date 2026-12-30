<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Exception;

use KaririCode\Contract\Exception\Configuration;
use RuntimeException;

/**
 * The tokens of a PHP source do not form the structure the documentation reader expects.
 *
 * @internal
 */
final class InvalidDocumentationLexicalStructureException extends RuntimeException implements Configuration
{
    private function __construct(string $message)
    {
        parent::__construct($message, 9960);
    }

    public static function missingTypeBody(): self
    {
        return new self('Missing type declaration body.');
    }

    public static function unclosedMemberBody(): self
    {
        return new self('Unclosed member body.');
    }

    public static function missingMemberName(): self
    {
        return new self('Missing member name.');
    }

    public static function unclosedNamespaceDeclaration(): self
    {
        return new self('Unclosed namespace declaration.');
    }

    public static function unclosedNamespaceImport(): self
    {
        return new self('Unclosed namespace import.');
    }

    public static function unclosedParameterAttribute(): self
    {
        return new self('Unclosed parameter attribute.');
    }

    public static function missingParameterVariable(): self
    {
        return new self('Missing declared parameter variable.');
    }
}
