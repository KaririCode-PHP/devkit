<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Architecture;

use KaririCode\Devkit\Architecture\Observation;
use KaririCode\Devkit\Architecture\ObservationContext;
use KaririCode\Devkit\Architecture\ObservationExecution;
use KaririCode\Devkit\Architecture\ObservationReader;
use KaririCode\Devkit\Architecture\ObservationState;
use KaririCode\Devkit\Architecture\ObservationSubject;
use KaririCode\Devkit\Architecture\ObservationVerifier;
use KaririCode\Devkit\Architecture\ObservedArtifact;
use KaririCode\Devkit\Architecture\VerifierOutcome;
use KaririCode\Devkit\ValueObject\GitRevision;
use KaririCode\Devkit\ValueObject\Sha256;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(ObservationReader::class)]
#[CoversClass(Observation::class)]
#[CoversClass(ObservationContext::class)]
#[CoversClass(ObservationExecution::class)]
#[CoversClass(ObservationSubject::class)]
#[CoversClass(ObservationVerifier::class)]
#[CoversClass(ObservedArtifact::class)]
#[CoversClass(VerifierOutcome::class)]
#[Group('fail-closed')]
final class ObservationReaderTest extends TestCase
{
    #[Test]
    public function constrainsObservationsToTheExecutionOutcome(): void
    {
        $fixture = $this->fixture();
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
                $observation = ObservationReader::read([...$fixture, 'execution' => $execution, 'observation' => $state]);
                self::assertSame(\in_array($state, $states, true) ? $state : null, $observation?->state->value, $outcome . '/' . $state);
            }
        }
    }

    #[Test]
    public function readsEveryFieldOfAValidObservationInAnyOrder(): void
    {
        $fixture = $this->fixture();
        $expected = new Observation(
            new ObservationContext(
                'ARFA-1.3-I1',
                new ObservationSubject('owner/repo', GitRevision::from(str_repeat('a', 40)), $this->digest('b'), $this->digest('c')),
                new ObservationVerifier('test', $this->digest('d')),
                new ObservationExecution('run', VerifierOutcome::Completed, $this->digest('e'), '7'),
            ),
            ObservationState::Observed,
            [new ObservedArtifact('result', $this->digest('f')), new ObservedArtifact('log', $this->digest('0'))],
        );
        $complete = [...$fixture, 'execution' => [...$fixture['execution'], 'seed' => '7'], 'artifacts' => [...$fixture['artifacts'], ['name' => 'log', 'sha256' => str_repeat('0', 64)]]];

        self::assertEquals($expected, ObservationReader::read($complete));
        self::assertEquals($expected, ObservationReader::read(array_reverse([...$complete, 'subject' => array_reverse($complete['subject'])], true)));
        self::assertNull(ObservationReader::read($fixture)?->context->execution->seed);
    }

    #[Test]
    public function anUnknownStateNeedsNoArtifact(): void
    {
        self::assertSame([], ObservationReader::read([...$this->fixture(), 'observation' => 'unknown', 'artifacts' => []])?->artifacts);
    }

    #[Test]
    public function rejectsMalformedObservations(): void
    {
        $fixture = $this->fixture();
        foreach ([
            [],
            [...$fixture, 'schemaVersion' => '2'],
            [...$fixture, 'extra' => true],
            array_diff_key($fixture, ['artifacts' => true]),
            [...$fixture, 'subject' => []],
            [...$fixture, 'subject' => 'owner/repo'],
            [...$fixture, 'requirementId' => 42],
            [...$fixture, 'requirementId' => ''],
            [...$fixture, 'verifier' => ['id' => 'test', 'sha256' => 'bad']],
            [...$fixture, 'artifacts' => []],
            [...$fixture, 'artifacts' => null],
            [...$fixture, 'artifacts' => ['result' => $fixture['artifacts'][0]]],
            [...$fixture, 'artifacts' => [['name' => 'result', 'sha256' => 42]]],
            [...$fixture, 'artifacts' => [['name' => 'result', 'sha256' => 'bad']]],
            [...$fixture, 'artifacts' => [['name' => '', 'sha256' => str_repeat('f', 64)]]],
            [...$fixture, 'artifacts' => [...$fixture['artifacts'], 'result']],
            [...$fixture, 'execution' => [...$fixture['execution'], 'seed' => 42]],
            [...$fixture, 'execution' => [...$fixture['execution'], 'attempt' => '1']],
            [...$fixture, 'execution' => [...$fixture['execution'], 'runId' => '']],
            [...$fixture, 'execution' => [...$fixture['execution'], 'environmentSha256' => 'bad']],
            [...$fixture, 'subject' => [...$fixture['subject'], 'repository' => '']],
            [...$fixture, 'subject' => [...$fixture['subject'], 'revision' => 'main']],
            [...$fixture, 'subject' => [...$fixture['subject'], 'revision' => str_repeat('a', 64)]],
            [...$fixture, 'subject' => [...$fixture['subject'], 'catalogSha256' => strtoupper(str_repeat('b', 64))]],
            [...$fixture, 'subject' => [...$fixture['subject'], 'lockSha256' => str_repeat('a', 63)]],
            [...$fixture, 'verifier' => [...$fixture['verifier'], 'id' => '']],
            [...$fixture, 'execution' => [...$fixture['execution'], 'outcome' => 'timeout']],
            [...$fixture, 'observation' => 'proven'],
            [...$fixture, 'observation' => null],
        ] as $case => $invalid) {
            self::assertNull(ObservationReader::read($invalid), (string) $case);
        }
    }

    private function digest(string $digit): Sha256
    {
        return Sha256::from(str_repeat($digit, 64));
    }

    /** @return array{schemaVersion: string, requirementId: string, subject: array<string, string>, verifier: array<string, string>, execution: array<string, string>, observation: string, artifacts: list<array<string, string>>} */
    private function fixture(): array
    {
        return [
            'schemaVersion' => '0.1',
            'requirementId' => 'ARFA-1.3-I1',
            'subject' => ['repository' => 'owner/repo', 'revision' => str_repeat('a', 40), 'catalogSha256' => str_repeat('b', 64), 'lockSha256' => str_repeat('c', 64)],
            'verifier' => ['id' => 'test', 'sha256' => str_repeat('d', 64)],
            'execution' => ['runId' => 'run', 'outcome' => 'completed', 'environmentSha256' => str_repeat('e', 64)],
            'observation' => 'observed',
            'artifacts' => [['name' => 'result', 'sha256' => str_repeat('f', 64)]],
        ];
    }
}
