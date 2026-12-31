<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Exception;

use KaririCode\Contract\Exception\Configuration;

/**
 * No `composer.json` marks the root of a project here.
 *
 * @internal
 */
final class ProjectManifestNotFoundException extends DevkitException implements Configuration
{
    private function __construct(public readonly string $path)
    {
        parent::__construct(message: \sprintf('No composer.json found in "%s". Run from a PHP project root.', $path), code: 9910);
    }

    public static function atPath(string $path): self
    {
        return new self($path);
    }
}
