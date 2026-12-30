<?php

declare(strict_types=1);

namespace KaririCode\Devkit\ValueObject;

/**
 * The definition of a Composer script that calls a removed tool, and the one that takes its place.
 *
 * @internal
 */
final readonly class ScriptRewrite
{
    /**
     * @param string|list<string> $from
     * @param string|list<string> $to
     */
    public function __construct(
        public string|array $from,
        public string|array $to,
    ) {}
}
