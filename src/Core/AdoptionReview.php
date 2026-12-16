<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

use InvalidArgumentException;

/** Compare submitted evidence, not the competence of a person or the correctness of free-form answers. */
final readonly class AdoptionReview
{
    private string $id;
    private string $revision;
    private string $entry;

    /** @var non-empty-list<string> */
    private array $tasks;

    /** @var array{command: non-empty-list<string>, exit: int, stdout: string} */
    private array $expected;

    /** @param array<string, mixed> $scenario */
    public function __construct(array $scenario, private string $profile)
    {
        if (1 !== ($scenario['version'] ?? null) || ! \in_array($profile, ['junior', 'mid', 'senior'], true)) {
            throw new InvalidArgumentException('Unsupported scenario version or profile.');
        }
        $this->id = self::requireString($scenario['id'] ?? null, 'scenario id');
        $this->revision = self::requireRevision($scenario['revision'] ?? null);
        $this->entry = self::requireString($scenario['entry'] ?? null, 'entry point');
        $profiles = Decoded::map($scenario['profiles'] ?? null);
        $this->tasks = self::requireList($profiles[$profile] ?? null, 'profile tasks');
        $this->expected = self::expectedCheck($scenario['check'] ?? null);
    }

    /** @return array{command: non-empty-list<string>, exit: int, stdout: string} */
    private static function expectedCheck(mixed $value): array
    {
        $check = Decoded::map($value);
        $command = self::requireList($check['command'] ?? null, 'check command');
        $exit = Decoded::int($check['exit'] ?? null)
            ?? throw new InvalidArgumentException('Expected an integer exit status.');
        $stdout = Decoded::string($check['stdout'] ?? null)
            ?? throw new InvalidArgumentException('Expected stdout as a string.');

        return ['command' => $command, 'exit' => $exit, 'stdout' => $stdout];
    }

    /** @return array<string, mixed> */
    public function plan(): array
    {
        return [
            'version' => 1,
            'scenario' => $this->id,
            'revision' => $this->revision,
            'profile' => $this->profile,
            'entry' => $this->entry,
            'tasks' => $this->tasks,
        ];
    }

    /**
     * @param array<string, mixed> $evidence
     *
     * @return array{version: int, scenario: string, revision: string, profile: string, comparison: string, mismatches: list<string>, provenance: string, qualitative_review: string}
     */
    public function check(array $evidence): array
    {
        $this->requireIdentity($evidence);
        $run = Decoded::map($evidence['run'] ?? null);
        $command = self::requireList($run['command'] ?? null, 'recorded command');
        $exit = Decoded::int($run['exit'] ?? null)
            ?? throw new InvalidArgumentException('Expected a recorded integer exit status.');
        $stdout = Decoded::string($run['stdout'] ?? null)
            ?? throw new InvalidArgumentException('Expected recorded stdout as a string.');

        $mismatches = [];
        foreach (['command' => $command === $this->expected['command'], 'exit' => $exit === $this->expected['exit'], 'stdout' => $stdout === $this->expected['stdout']] as $field => $matches) {
            if (! $matches) {
                $mismatches[] = $field;
            }
        }

        return [
            'version' => 1,
            'scenario' => $this->id,
            'revision' => $this->revision,
            'profile' => $this->profile,
            'comparison' => [] === $mismatches ? 'match' : 'mismatch',
            'mismatches' => $mismatches,
            'provenance' => 'submitted-not-attested',
            'qualitative_review' => 'not-evaluated',
        ];
    }

    /** @param array<string, mixed> $evidence */
    private function requireIdentity(array $evidence): void
    {
        foreach (['version' => 1, 'scenario' => $this->id, 'revision' => $this->revision, 'profile' => $this->profile] as $key => $expected) {
            if ($expected !== ($evidence[$key] ?? null)) {
                throw new InvalidArgumentException('Evidence does not match the requested ' . $key . '.');
            }
        }
    }

    private static function requireRevision(mixed $value): string
    {
        $revision = self::requireString($value, 'scenario revision');
        if (1 !== preg_match('/\A[0-9a-f]{40}\z/', $revision)) {
            throw new InvalidArgumentException('Scenario revision must be a full Git SHA.');
        }

        return $revision;
    }

    private static function requireString(mixed $value, string $field): string
    {
        if (! \is_string($value) || '' === trim($value)) {
            throw new InvalidArgumentException('Expected a non-empty ' . $field . '.');
        }

        return $value;
    }

    /** @return non-empty-list<string> */
    private static function requireList(mixed $value, string $field): array
    {
        $list = Decoded::stringList($value);
        if (null === $list || [] === $list || \in_array('', $list, true)) {
            throw new InvalidArgumentException('Expected a non-empty string list for ' . $field . '.');
        }

        return $list;
    }
}
