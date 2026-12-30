<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

use KaririCode\Devkit\Exception\InvalidAdoptionEvidenceException;

/**
 * Reads the run a participant recorded from its document, once the document names the exercise it is compared with.
 *
 * @internal
 */
final readonly class AdoptionEvidenceReader
{
    /** @param array<string, mixed> $input The decoded evidence document */
    public static function read(array $input, AdoptionScenario $scenario): AdoptionRun
    {
        foreach (['version' => AdoptionScenario::VERSION, 'scenario' => $scenario->id, 'revision' => $scenario->revision->digits, 'profile' => $scenario->profile->value] as $field => $expected) {
            if ($expected !== ($input[$field] ?? null)) {
                throw InvalidAdoptionEvidenceException::unexpectedIdentity($field);
            }
        }

        return self::run(Decoded::map($input['run'] ?? null) ?? []);
    }

    /** @param array<string, mixed> $run */
    private static function run(array $run): AdoptionRun
    {
        $command = Decoded::stringList($run['command'] ?? null) ?? [];
        if ([] === $command || \in_array('', $command, true)) {
            throw InvalidAdoptionEvidenceException::invalidCommand();
        }

        return new AdoptionRun(
            command: $command,
            exitCode: Decoded::int($run['exit'] ?? null) ?? throw InvalidAdoptionEvidenceException::invalidExitStatus(),
            stdout: Decoded::string($run['stdout'] ?? null) ?? throw InvalidAdoptionEvidenceException::invalidStdout(),
        );
    }
}
