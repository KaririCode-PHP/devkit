<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Architecture;

use KaririCode\Devkit\Architecture\ObservationIntegrity;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ObservationIntegrity::class)]
final class ObservationIntegrityTest extends TestCase
{
    public function testAcceptsMatchingContextAndBytes(): void
    {
        $context = $this->context();
        self::assertSame([], new ObservationIntegrity()->verify($this->observation(), $context, ['result' => 'sample']));
    }

    public function testRejectsChangedBytesAndMissingArtifacts(): void
    {
        $verifier = new ObservationIntegrity();
        foreach ([[], ['result' => 'tampered']] as $artifacts) {
            self::assertContains('artifact-mismatch', $verifier->verify($this->observation(), $this->context(), $artifacts));
        }
    }

    public function testRejectsWrongRevision(): void
    {
        $observation = $this->observation();
        $observation['subject'] = ['revision' => str_repeat('b', 40)];
        self::assertContains('context-mismatch:subject', new ObservationIntegrity()->verify($observation, $this->context(), ['result' => 'sample']));
    }

    public function testRejectsDuplicateAndUnexpectedArtifacts(): void
    {
        $observation = $this->observation();
        $entry = ['name' => 'result', 'sha256' => hash('sha256', 'sample')];
        $observation['artifacts'] = [$entry, $entry];
        $errors = new ObservationIntegrity()->verify($observation, $this->context(), ['result' => 'sample', 'extra' => 'extra']);
        self::assertContains('duplicate-artifact', $errors);
        self::assertContains('unexpected-artifact', $errors);
    }

    /** @return array<string, mixed> */
    private function context(): array
    {
        return [
            'requirementId' => 'ARFA-1.3-I1',
            'subject' => ['revision' => str_repeat('a', 40)],
            'verifier' => ['id' => 'fixture'],
            'execution' => ['runId' => 'run-1'],
        ];
    }

    /** @return array<string, mixed> */
    private function observation(): array
    {
        return [...$this->context(), 'artifacts' => [['name' => 'result', 'sha256' => hash('sha256', 'sample')]]];
    }
}
