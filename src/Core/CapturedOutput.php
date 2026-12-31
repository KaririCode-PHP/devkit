<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

/**
 * Holds what a process wrote on its two outputs until it closed them, or until its time limit passed.
 *
 * @internal
 */
final readonly class CapturedOutput
{
    /** @param bool $timedOut Whether the time limit passed first, so that more output may have followed */
    public function __construct(
        public string $stdout,
        public string $stderr,
        public bool $timedOut,
    ) {}
}
