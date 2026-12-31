<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Contract;

use KaririCode\Devkit\ValueObject\QualityTool;
use KaririCode\Devkit\ValueObject\ToolResult;

/**
 * Runs one quality tool on a project and gives back what it answered.
 *
 * An implementation finds what it runs and adds the arguments of the tool. It changes no configuration file.
 *
 * @internal
 *
 * @since 1.0.0
 */
interface ToolRunner
{
    /** The tool it runs. */
    public function tool(): QualityTool;

    /** Whether the tool binary is resolvable in the current environment. */
    public function isAvailable(): bool;

    /** @param list<string> $arguments Extra CLI args forwarded to the tool. */
    public function run(array $arguments = []): ToolResult;
}
