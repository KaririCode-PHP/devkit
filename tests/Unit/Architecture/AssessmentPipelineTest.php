<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Architecture;

use KaririCode\Devkit\Architecture\AssessmentPipeline;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(AssessmentPipeline::class)]
#[Group('fail-closed')]
final class AssessmentPipelineTest extends TestCase
{
    #[Test]
    public function rejectsAValidDocumentBeyondTheByteLimitOrWithAnUnrelatedPin(): void
    {
        $pipeline = new AssessmentPipeline();
        $entry = $this->entry('I1', 'run-1');
        $bytes = str_pad($entry['bytes'], 8_388_608);
        $limit = [...$entry, 'bytes' => $bytes, 'trustedDigest' => hash('sha256', $bytes)];
        self::assertSame('admitted', $pipeline->evaluate(['I1' => true], [$limit])['verdict']);
        $large = [...$entry, 'bytes' => $bytes . ' ', 'trustedDigest' => hash('sha256', $bytes . ' ')];
        $wrongPin = [...$entry, 'trustedDigest' => hash('sha256', 'other')];
        foreach ([$large, $wrongPin] as $invalid) {
            $result = $pipeline->evaluate(['I1' => true], [$invalid]);
            self::assertSame(['I1'], $result['incomplete']);
            self::assertSame(1, $result['invalidEvidence']);
        }
    }

    #[Test]
    public function countsPinnedButInvalidDocumentsWithoutHidingARejection(): void
    {
        $entry = $this->entry('I1', 'run-1', state: 'disproven');
        $batch = [$entry];
        foreach (['{', 'null', '{}', str_repeat(' ', 8_388_609)] as $bytes) {
            $batch[] = [...$entry, 'bytes' => $bytes, 'trustedDigest' => hash('sha256', $bytes)];
        }

        self::assertSame(
            ['verdict' => 'rejected', 'rejected' => ['I1'], 'incomplete' => [], 'invalidEvidence' => 4],
            new AssessmentPipeline()->evaluate(['I1' => true], $batch),
        );
    }

    #[Test]
    public function validEvidenceAndTamperedBytes(): void
    {
        $entry = $this->entry('I1', 'run-1');
        $pipeline = new AssessmentPipeline();
        self::assertSame('admitted', $pipeline->evaluate(['I1' => true], [$entry])['verdict']);
        $tampered = [...$entry, 'bytes' => $entry['bytes'] . ' '];
        self::assertSame('inconclusive', $pipeline->evaluate(['I1' => true], [$entry, $tampered])['verdict']);
        self::assertSame('inconclusive', $pipeline->evaluate(['I1' => true], [[...$entry, 'artifacts' => []]])['verdict']);
    }

    #[Test]
    public function batchRequiresEveryObligationAndAllowsIndependentRuns(): void
    {
        $pipeline = new AssessmentPipeline();
        $required = ['I1' => true, 'I2' => true];
        $first = $this->entry('I1', 'run-1', reverseSubject: true);
        $second = $this->entry('I2', 'run-1');
        $independent = $this->entry('I1', 'run-2');

        self::assertSame(['I2'], $pipeline->evaluate($required, [$first])['incomplete']);
        self::assertSame(
            ['verdict' => 'admitted', 'rejected' => [], 'incomplete' => [], 'invalidEvidence' => 0],
            $pipeline->evaluate($required, [$first, $second, $independent]),
        );
    }

    #[Test]
    public function replayedRunCannotAdmitOrMaskCounterexample(): void
    {
        $pipeline = new AssessmentPipeline();
        $passing = $this->entry('I1', 'run-1');
        $counterexample = $this->entry('I1', 'run-1', state: 'disproven');

        $duplicate = $pipeline->evaluate(['I1' => true], [$passing, $passing]);
        self::assertSame('inconclusive', $duplicate['verdict']);
        self::assertSame(1, $duplicate['invalidEvidence']);
        foreach ([[$passing, $counterexample], [$counterexample, $passing]] as $batch) {
            $result = $pipeline->evaluate(['I1' => true], $batch);
            self::assertSame('rejected', $result['verdict']);
            self::assertSame(['I1'], $result['rejected']);
            self::assertSame(1, $result['invalidEvidence']);
        }
    }

    /** @return array{bytes: string, expected: array<string, mixed>, artifacts: array<string, string>, trustedDigest: string} */
    private function entry(string $requirement, string $runId, string $state = 'observed', bool $reverseSubject = false): array
    {
        $hash = str_repeat('a', 64);
        $subject = ['repository' => 'owner/repo', 'revision' => str_repeat('a', 40), 'catalogSha256' => $hash, 'lockSha256' => $hash];
        $context = [
            'requirementId' => $requirement,
            'subject' => $subject,
            'verifier' => ['id' => 'fixture', 'sha256' => $hash],
            'execution' => ['runId' => $runId, 'outcome' => 'completed', 'environmentSha256' => $hash],
        ];
        $bytes = json_encode([
            ...$context,
            'subject' => $reverseSubject ? array_reverse($subject, true) : $subject,
            'schemaVersion' => '0.1',
            'observation' => $state,
            'artifacts' => [['name' => 'result', 'sha256' => hash('sha256', 'sample')]],
        ], JSON_THROW_ON_ERROR);

        return ['bytes' => $bytes, 'expected' => $context, 'artifacts' => ['result' => 'sample'], 'trustedDigest' => hash('sha256', $bytes)];
    }
}
