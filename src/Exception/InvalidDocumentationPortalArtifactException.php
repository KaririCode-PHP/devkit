<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Exception;

use KaririCode\Contract\Exception\Configuration;
use RuntimeException;

final class InvalidDocumentationPortalArtifactException extends RuntimeException implements Configuration
{
    private function __construct()
    {
        parent::__construct('Invalid portal artifact.', 9968);
    }

    public static function artifactRejected(): self
    {
        return new self();
    }
}
