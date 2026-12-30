<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Documentation;

/**
 * A dependency between two declarations as a knowledge export states it. The relation is the word of the
 * export, which a consumer publishes without reading it.
 *
 * @internal
 */
final readonly class Reference
{
    public function __construct(
        public string $from,
        public string $to,
        public string $relation,
        public DependencyStatus $status,
        public string $path,
        public int $line,
    ) {}
}
