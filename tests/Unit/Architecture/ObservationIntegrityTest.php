<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Architecture;

use KaririCode\Devkit\Architecture\ObservationIntegrity;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(ObservationIntegrity::class)]
#[Group('fail-closed')]
final class ObservationIntegrityTest extends TestCase
{
    #[Test]
    public function bindsEveryContextFieldAndIgnoresObjectKeyOrder(): void
    {
        $integrity = new ObservationIntegrity();
        $expected = $this->context();
        $observed = [...$expected, 'execution' => array_reverse($expected['execution']), 'artifacts' => []];
        self::assertSame([], $integrity->verify(observation: $observed, expected: $expected, artifacts: []));
        foreach (array_keys($expected) as $field) {
            $changed = [...$observed, $field => 'other'];
            self::assertSame(['context-mismatch:' . $field], $integrity->verify(observation: $changed, expected: $expected, artifacts: []));
        }
    }

    #[Test]
    public function distinguishesAnInvalidListFromInvalidArtifactIdentities(): void
    {
        $context = $this->context();
        $integrity = new ObservationIntegrity();
        self::assertSame(['invalid-artifacts'], $integrity->verify(observation: $context, expected: $context, artifacts: []));
        $entries = [null, ['name' => 1, 'sha256' => 'x'], ['name' => 'result', 'sha256' => null]];
        self::assertSame(
            ['invalid-artifact', 'invalid-artifact', 'invalid-artifact'],
            $integrity->verify(observation: [...$context, 'artifacts' => $entries], expected: $context, artifacts: []),
        );
    }

    #[Test]
    public function acceptsMatchingContextAndBytes(): void
    {
        $context = $this->context();
        self::assertSame([], new ObservationIntegrity()->verify(observation: $this->observation(), expected: $context, artifacts: ['result' => 'sample']));
    }

    #[Test]
    public function rejectsChangedBytesAndMissingArtifacts(): void
    {
        $verifier = new ObservationIntegrity();
        foreach ([[], ['result' => 'tampered']] as $artifacts) {
            self::assertContains('artifact-mismatch', $verifier->verify(observation: $this->observation(), expected: $this->context(), artifacts: $artifacts));
        }
    }

    #[Test]
    public function rejectsWrongRevision(): void
    {
        $observation = $this->observation();
        $observation['subject'] = ['revision' => str_repeat('b', 40)];
        self::assertContains('context-mismatch:subject', new ObservationIntegrity()->verify(observation: $observation, expected: $this->context(), artifacts: ['result' => 'sample']));
    }

    #[Test]
    public function rejectsDuplicateAndUnexpectedArtifacts(): void
    {
        $observation = $this->observation();
        $entry = ['name' => 'result', 'sha256' => hash('sha256', 'sample')];
        $observation['artifacts'] = [$entry, $entry, ['name' => 'lost', 'sha256' => hash('sha256', 'missing')]];
        $errors = new ObservationIntegrity()->verify(observation: $observation, expected: $this->context(), artifacts: ['result' => 'sample', 'extra' => 'extra']);
        self::assertContains('duplicate-artifact', $errors);
        self::assertContains('artifact-mismatch', $errors);
        self::assertContains('unexpected-artifact', $errors);
    }

    /** @return array<string, mixed> */
    private function context(): array
    {
        return [
            'requirementId' => 'ARFA-1.3-I1',
            'subject' => ['revision' => str_repeat('a', 40)],
            'verifier' => ['id' => 'fixture'],
            'execution' => ['runId' => 'run-1', 'outcome' => 'completed'],
        ];
    }

    /** @return array<string, mixed> */
    private function observation(): array
    {
        return [...$this->context(), 'artifacts' => [['name' => 'result', 'sha256' => hash('sha256', 'sample')]]];
    }
}
