<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

/**
 * One run of a command: the one a scenario expects, or the one a participant recorded. Devkit executes neither.
 *
 * @internal
 */
final readonly class AdoptionRun
{
    /** @param non-empty-list<string> $command */
    public function __construct(
        public array $command,
        public int $exitCode,
        public string $stdout,
    ) {}

    /**
     * The fields that the other run gives otherwise, under their names in the evidence.
     *
     * @return list<string>
     */
    public function differences(self $other): array
    {
        return array_keys(array_filter([
            'command' => $other->command !== $this->command,
            'exit' => $other->exitCode !== $this->exitCode,
            'stdout' => $other->stdout !== $this->stdout,
        ]));
    }
}
