<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Exception;

use InvalidArgumentException;
use KaririCode\Contract\Exception\Configuration;

/**
 * Trivy cannot scan the selected image safely.
 *
 * @internal
 */
final class TrivyUnauditableImageException extends InvalidArgumentException implements Configuration
{
    private function __construct()
    {
        parent::__construct('The image cannot be scanned reliably.', 9641);
    }

    public static function targetRefused(): self
    {
        return new self();
    }
}
