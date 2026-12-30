<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

use KaririCode\Devkit\Exception\InvalidAdoptionEvidenceException;
use KaririCode\Devkit\Exception\InvalidAdoptionScenarioException;

/**
 * Compare submitted evidence, not the competence of a person or the correctness of free-form answers.
 *
 * @internal
 */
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
            throw InvalidAdoptionScenarioException::unsupportedVersionOrProfile();
        }
        $this->id = self::requireString($scenario['id'] ?? null, 'scenario id');
        $this->revision = self::requireRevision($scenario['revision'] ?? null);
        $this->entry = self::requireString($scenario['entry'] ?? null, 'entry point');
        $this->tasks = self::tasks($scenario['profiles'] ?? null, $profile);
        $this->expected = self::expectedCheck($scenario['check'] ?? null);
    }

    /** @return non-empty-list<string> */
    private static function tasks(mixed $value, string $profile): array
    {
        $profiles = Decoded::map($value);

        return self::stringList($profiles[$profile] ?? null) ?? throw InvalidAdoptionScenarioException::invalidList('profile tasks');
    }

    /** @return array{command: non-empty-list<string>, exit: int, stdout: string} */
    private static function expectedCheck(mixed $value): array
    {
        $check = Decoded::map($value);
        $command = self::stringList($check['command'] ?? null) ?? throw InvalidAdoptionScenarioException::invalidList('check command');
        $exit = Decoded::int($check['exit'] ?? null)
            ?? throw InvalidAdoptionScenarioException::invalidExitStatus();
        $stdout = Decoded::string($check['stdout'] ?? null)
            ?? throw InvalidAdoptionScenarioException::invalidStdout();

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
        ['command' => $command, 'exit' => $exit, 'stdout' => $stdout] = self::recordedCheck($evidence['run'] ?? null);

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

    /** @return array{command: non-empty-list<string>, exit: int, stdout: string} */
    private static function recordedCheck(mixed $value): array
    {
        $run = Decoded::map($value);
        $command = self::stringList($run['command'] ?? null) ?? throw InvalidAdoptionEvidenceException::invalidCommand();
        $exit = Decoded::int($run['exit'] ?? null)
            ?? throw InvalidAdoptionEvidenceException::invalidExitStatus();
        $stdout = Decoded::string($run['stdout'] ?? null)
            ?? throw InvalidAdoptionEvidenceException::invalidStdout();

        return ['command' => $command, 'exit' => $exit, 'stdout' => $stdout];
    }

    /** @param array<string, mixed> $evidence */
    private function requireIdentity(array $evidence): void
    {
        foreach (['version' => 1, 'scenario' => $this->id, 'revision' => $this->revision, 'profile' => $this->profile] as $key => $expected) {
            if ($expected !== ($evidence[$key] ?? null)) {
                throw InvalidAdoptionEvidenceException::unexpectedIdentity($key);
            }
        }
    }

    private static function requireRevision(mixed $value): string
    {
        $revision = self::requireString($value, 'scenario revision');
        if (1 !== preg_match('/\A[0-9a-f]{40}\z/', $revision)) {
            throw InvalidAdoptionScenarioException::invalidRevision();
        }

        return $revision;
    }

    private static function requireString(mixed $value, string $field): string
    {
        if (! \is_string($value) || '' === trim($value)) {
            throw InvalidAdoptionScenarioException::emptyField($field);
        }

        return $value;
    }

    /** @return non-empty-list<string>|null */
    private static function stringList(mixed $value): ?array
    {
        $list = Decoded::stringList($value);
        if (null === $list || [] === $list || \in_array('', $list, true)) {
            return null;
        }

        return $list;
    }
}
