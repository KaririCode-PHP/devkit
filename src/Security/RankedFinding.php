<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

/**
 * A finding and whether the owner policy blocks it, so that a summary can list the blocking ones first.
 *
 * @internal
 */
final readonly class RankedFinding
{
    public function __construct(
        public SecurityFinding $finding,
        public bool $blocking,
    ) {}
}
