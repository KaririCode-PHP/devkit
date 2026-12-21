<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Architecture;

use KaririCode\Devkit\Architecture\TrustedExecutionContext;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(TrustedExecutionContext::class)]
#[Group('fail-closed')]
final class TrustedExecutionContextTest extends TestCase
{
    #[Test]
    public function rejectsInvalidPinsEvenWhenTheEntryRepeatsThemExactly(): void
    {
        $signer = ['repository' => 'owner/trusted', 'revision' => str_repeat('a', 40), 'ref' => 'refs/heads/main', 'workflow' => '.github/workflows/check.yml'];
        $pins = [
            'repository' => 'owner/repo',
            'revision' => str_repeat('b', 40),
            'lockSha256' => hash('sha256', 'lock'),
            'environmentSha256' => hash('sha256', 'environment'),
            'runId' => 'run',
        ];
        foreach (array_keys($pins) as $field) {
            $bad = [...$pins, $field => ''];
            $context = new TrustedExecutionContext(...[...$bad, 'signer' => $signer]);
            $expected = [
                'subject' => array_intersect_key($bad, array_flip(['repository', 'revision', 'lockSha256'])),
                'execution' => array_intersect_key($bad, array_flip(['environmentSha256', 'runId'])),
            ];
            self::assertFalse($context->accepts($expected, $signer), $field);
        }
    }

    #[Test]
    public function acceptsOnlyThePinnedExecution(): void
    {
        $revision = str_repeat('a', 40);
        $digest = str_repeat('b', 64);
        $signer = [
            'repository' => 'owner/trusted',
            'revision' => $revision,
            'ref' => 'refs/heads/main',
            'workflow' => '.github/workflows/assessment.yml',
        ];
        $context = new TrustedExecutionContext(
            repository: 'owner/repo',
            revision: $revision,
            lockSha256: $digest,
            environmentSha256: $digest,
            runId: 'run-1',
            signer: $signer,
        );
        $expected = [
            'subject' => ['repository' => 'owner/repo', 'revision' => $revision, 'lockSha256' => $digest],
            'execution' => ['environmentSha256' => $digest, 'runId' => 'run-1'],
        ];

        self::assertTrue($context->accepts($expected, $signer));
        self::assertTrue($context->accepts($expected, array_reverse($signer)));
        self::assertFalse($context->accepts($expected, [...$signer, 'ref' => 'refs/heads/untrusted']));
        self::assertFalse($context->accepts([], $signer));

        foreach ($expected as $section => $fields) {
            foreach (array_keys($fields) as $field) {
                $tampered = $expected;
                $tampered[$section][$field] = 'tampered';
                self::assertFalse($context->accepts($tampered, $signer));
            }
        }

        self::assertFalse($context->accepts([...$expected, 'subject' => 'invalid'], $signer));
        self::assertFalse($context->accepts([...$expected, 'execution' => 'invalid'], $signer));
    }
}
