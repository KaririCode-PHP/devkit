<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Documentation;

/**
 * Which names refer to which others, and how often. A name counts once however often it is referred to.
 *
 * @internal
 */
final readonly class ReferenceGraph
{
    /** @var array<string, array<string, int>> The names that refer to each name */
    public array $sources;

    /** @param array<string, array<string, int>> $targets The names each name refers to, and how often */
    public function __construct(public array $targets)
    {
        $sources = [];
        foreach ($targets as $from => $references) {
            foreach ($references as $to => $count) {
                $sources[$to][$from] = $count;
            }
        }
        $this->sources = $sources;
    }

    public function incoming(string $name): int
    {
        return \count($this->sources[$name] ?? []);
    }

    public function outgoing(string $name): int
    {
        return \count($this->targets[$name] ?? []);
    }
}
