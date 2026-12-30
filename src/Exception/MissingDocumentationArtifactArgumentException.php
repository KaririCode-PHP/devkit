<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Exception;

use InvalidArgumentException;
use KaririCode\Contract\Exception\Configuration;

/**
 * A documentation command was called without the knowledge artifacts it reads.
 *
 * @internal
 */
final class MissingDocumentationArtifactArgumentException extends InvalidArgumentException implements Configuration
{
    private function __construct(string $message)
    {
        parent::__construct($message, 9874);
    }

    public static function withOneArtifact(): self
    {
        return new self('Expected one knowledge artifact file.');
    }

    public static function withArtifactPaths(): self
    {
        return new self('Expected knowledge artifact file paths.');
    }
}
