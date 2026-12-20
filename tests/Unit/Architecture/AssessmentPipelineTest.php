<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Architecture;

use KaririCode\Devkit\Architecture\AssessmentPipeline;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(AssessmentPipeline::class)]
final class AssessmentPipelineTest extends TestCase
{
    public function testValidEvidenceAndTamperedBytes(): void
    {
        $hash = str_repeat('a', 64);
        $context = [
            'requirementId' => 'I1',
            'subject' => ['repository' => 'owner/repo', 'revision' => str_repeat('a', 40), 'catalogSha256' => $hash, 'lockSha256' => $hash],
            'verifier' => ['id' => 'fixture', 'sha256' => $hash],
            'execution' => ['runId' => 'run', 'outcome' => 'completed', 'environmentSha256' => $hash],
        ];
        $bytes = json_encode([
            ...$context,
            'schemaVersion' => '0.1',
            'observation' => 'observed',
            'artifacts' => [['name' => 'result', 'sha256' => hash('sha256', 'sample')]],
        ], JSON_THROW_ON_ERROR);
        $entry = ['bytes' => $bytes, 'expected' => $context, 'artifacts' => ['result' => 'sample'], 'trustedDigest' => hash('sha256', $bytes)];
        $pipeline = new AssessmentPipeline();
        self::assertSame('admitted', $pipeline->evaluate(['I1' => true], [$entry])['verdict']);
        $tampered = [...$entry, 'bytes' => $bytes . ' '];
        self::assertSame('inconclusive', $pipeline->evaluate(['I1' => true], [$entry, $tampered])['verdict']);
        self::assertSame('inconclusive', $pipeline->evaluate(['I1' => true], [[...$entry, 'artifacts' => []]])['verdict']);
    }
}
