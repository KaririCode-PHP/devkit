<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Exception;

use KaririCode\Contract\Exception\Configuration;
use RuntimeException;

final class InvalidDocumentationEvidenceManifestException extends RuntimeException implements Configuration
{
    private function __construct()
    {
        parent::__construct('Expected evidence manifest schemaVersion 1.0 and an artifacts list.', 9963);
    }

    public static function schemaMismatch(): self
    {
        return new self();
    }
}
