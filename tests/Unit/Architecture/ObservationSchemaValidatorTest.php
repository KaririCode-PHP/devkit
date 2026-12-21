<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Architecture;

use KaririCode\Devkit\Architecture\ObservationSchemaValidator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(ObservationSchemaValidator::class)]
#[Group('fail-closed')]
final class ObservationSchemaValidatorTest extends TestCase
{
    #[Test]
    public function constrainsObservationsToTheExecutionOutcome(): void
    {
        $fixture = $this->fixture();
        $validator = new ObservationSchemaValidator();
        $allowed = [
            'completed' => ['observed', 'disproven', 'unknown'],
            'timeout' => ['unknown'],
            'error' => ['unknown'],
            'unsupported' => ['unsupported'],
            'skipped' => [],
        ];
        foreach ($allowed as $outcome => $states) {
            $execution = [...$fixture['execution'], 'seed' => '', 'outcome' => $outcome];
            foreach (['observed', 'disproven', 'unknown', 'unsupported', 'proven'] as $state) {
                $observation = [...$fixture, 'execution' => $execution, 'observation' => $state];
                self::assertSame(\in_array($state, $states, true), $validator->accepts($observation), $outcome . '/' . $state);
            }
        }
    }

    #[Test]
    public function acceptsValidObservation(): void
    {
        self::assertTrue(new ObservationSchemaValidator()->accepts($this->fixture()));
    }

    #[Test]
    public function rejectsMalformedObservations(): void
    {
        $fixture = $this->fixture();
        $validator = new ObservationSchemaValidator();
        foreach ([
            null,
            [],
            [...$fixture, 'schemaVersion' => '2'],
            [...$fixture, 'extra' => true],
            [...$fixture, 'subject' => []],
            [...$fixture, 'requirementId' => 42],
            [...$fixture, 'verifier' => ['id' => 'test', 'sha256' => 'bad']],
            [...$fixture, 'artifacts' => []],
            [...$fixture, 'artifacts' => ['result' => $fixture['artifacts'][0]]],
            [...$fixture, 'artifacts' => [['name' => 'result', 'sha256' => 42]]],
            [...$fixture, 'execution' => [...$fixture['execution'], 'seed' => 42]],
            [...$fixture, 'subject' => [...$fixture['subject'], 'revision' => 'main']],
            [...$fixture, 'verifier' => [...$fixture['verifier'], 'id' => '']],
            [...$fixture, 'execution' => [...$fixture['execution'], 'outcome' => 'timeout']],
            [...$fixture, 'observation' => 'proven'],
        ] as $invalid) {
            self::assertFalse($validator->accepts($invalid));
        }
    }

    /** @return array{schemaVersion: string, requirementId: string, subject: array<string, string>, verifier: array<string, string>, execution: array<string, string>, observation: string, artifacts: list<array<string, string>>} */
    private function fixture(): array
    {
        $hash = str_repeat('a', 64);

        return [
            'schemaVersion' => '0.1',
            'requirementId' => 'ARFA-1.3-I1',
            'subject' => ['repository' => 'owner/repo', 'revision' => str_repeat('a', 40), 'catalogSha256' => $hash, 'lockSha256' => $hash],
            'verifier' => ['id' => 'test', 'sha256' => $hash],
            'execution' => ['runId' => 'run', 'outcome' => 'completed', 'environmentSha256' => $hash],
            'observation' => 'observed',
            'artifacts' => [['name' => 'result', 'sha256' => $hash]],
        ];
    }
}
