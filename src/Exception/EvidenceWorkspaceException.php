<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Exception;

use KaririCode\Contract\Exception\Runtime;
use RuntimeException;

/**
 * The bundled evidence scripts cannot be copied to a private directory before they run.
 *
 * @internal
 */
final class EvidenceWorkspaceException extends RuntimeException implements Runtime
{
    private function __construct(string $message)
    {
        parent::__construct($message, 19443);
    }

    public static function allocationFailed(): self
    {
        return new self('Cannot allocate evidence workspace.');
    }

    public static function resourceUnavailable(string $script): self
    {
        return new self('Missing evidence resource: ' . $script);
    }
}
