<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Exception;

use KaririCode\Contract\Exception\Configuration;
use RuntimeException;

/**
 * The documentation provenance needs the project to be the root of a supported Git repository.
 *
 * @internal
 */
final class InvalidDocumentationRepositoryException extends RuntimeException implements Configuration
{
    private function __construct(string $message)
    {
        parent::__construct($message, 9756);
    }

    public static function projectNotRepositoryRoot(): self
    {
        return new self('Composer project must be the Git repository root.');
    }

    public static function unsupportedObjectFormat(): self
    {
        return new self('Unsupported Git object format.');
    }
}
