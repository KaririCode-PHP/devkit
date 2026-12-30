<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Exception;

use InvalidArgumentException;
use KaririCode\Contract\Exception\Configuration;

/**
 * A `--forbid` option of `docs:architecture` does not name a pair of namespaces.
 *
 * @internal
 */
final class InvalidDocumentationBoundaryException extends InvalidArgumentException implements Configuration
{
    private function __construct(string $message, public readonly ?string $argument)
    {
        parent::__construct($message, 9961);
    }

    public static function invalidOption(): self
    {
        return new self('Expected --forbid=SourceNamespace:TargetNamespace.', null);
    }

    public static function invalidNamespacePair(string $argument): self
    {
        return new self('Invalid namespace boundary.', $argument);
    }
}
