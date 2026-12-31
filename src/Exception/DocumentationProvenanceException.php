<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Exception;

use KaririCode\Contract\Exception\Runtime;
use RuntimeException;

/**
 * Git did not answer which committed blobs the documentation comes from.
 *
 * @internal
 */
final class DocumentationProvenanceException extends RuntimeException implements Runtime
{
    private function __construct(string $message, public readonly ?string $command)
    {
        parent::__construct($message, 9757);
    }

    public static function invalidRevision(): self
    {
        return new self('Invalid Git revision.', null);
    }

    public static function malformedTreeEntry(): self
    {
        return new self('Malformed Git tree entry.', null);
    }

    public static function commandFailed(string $command): self
    {
        return new self('Git provenance command failed.', $command);
    }
}
