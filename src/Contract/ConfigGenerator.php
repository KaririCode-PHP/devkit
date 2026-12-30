<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Contract;

use KaririCode\Devkit\Core\ProjectContext;

/**
 * Generates one file of `.kcode/` for a project, such as the configuration of a tool or the image of its container.
 *
 * The same project context always gives the same content. A project changes it through devkit.php, because `kcode init`
 * writes every generated file again.
 *
 * @internal
 *
 * @since 1.0.0
 */
interface ConfigGenerator
{
    /** The name Devkit registers the generator under, such as "phpunit"; no two generators share one. */
    public function toolName(): string;

    /** Relative path inside `.kcode/` for the generated file. */
    public function outputPath(): string;

    /** Render config content for the given project context. */
    public function generate(ProjectContext $context): string;
}
