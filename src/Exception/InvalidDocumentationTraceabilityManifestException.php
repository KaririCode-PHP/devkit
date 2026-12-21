<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Exception;

use KaririCode\Contract\Exception\Configuration;
use RuntimeException;

final class InvalidDocumentationTraceabilityManifestException extends RuntimeException implements Configuration
{
    private function __construct()
    {
        parent::__construct('Invalid traceability manifest: expected schemaVersion 1.0 and a links list.', 9966);
    }

    public static function schemaMismatch(): self
    {
        return new self();
    }
}
