<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Exception;

use KaririCode\Contract\Exception\Runtime;
use RuntimeException;

/**
 * A knowledge artifact cannot be read.
 *
 * @internal
 */
final class UnreadableKnowledgeArtifactException extends RuntimeException implements Runtime
{
    private function __construct(public readonly string $path)
    {
        parent::__construct('Cannot read knowledge artifact.', 9871);
    }

    public static function fileCannotBeRead(string $path): self
    {
        return new self($path);
    }
}
