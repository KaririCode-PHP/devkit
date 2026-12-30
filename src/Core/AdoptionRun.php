<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

/**
 * Records one run of a command: the one an adoption exercise expects, or the one a participant made. Devkit executes
 * neither.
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
     * The parts that the other run gives otherwise.
     *
     * @return list<AdoptionRunField>
     */
    public function differences(self $other): array
    {
        return array_values(array_filter(AdoptionRunField::cases(), fn(AdoptionRunField $field): bool => match ($field) {
            AdoptionRunField::Command => $other->command !== $this->command,
            AdoptionRunField::ExitStatus => $other->exitCode !== $this->exitCode,
            AdoptionRunField::Stdout => $other->stdout !== $this->stdout,
        }));
    }
}
