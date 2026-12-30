<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Mcp;

/**
 * Says what a call of a tool does outside its answer. No tool destroys anything, and each may be repeated.
 *
 * @internal
 */
enum ToolEffect
{
    /** Reads the project, may write reports and caches under .kcode/, and reaches no network. */
    case Inspects;

    /** As Inspects, and also reaches the advisory sources of Composer. */
    case InspectsOnline;

    /** Runs the project's tests, which may write files of their own. */
    case RunsTests;

    /** As RunsTests, and may also reach the advisory sources of Composer. */
    case RunsTestsOnline;

    /** Whether the project keeps its files as they are. */
    public function isReadOnly(): bool
    {
        return self::Inspects === $this || self::InspectsOnline === $this;
    }

    /** Whether the call reaches the network. */
    public function isOnline(): bool
    {
        return self::InspectsOnline === $this || self::RunsTestsOnline === $this;
    }
}
