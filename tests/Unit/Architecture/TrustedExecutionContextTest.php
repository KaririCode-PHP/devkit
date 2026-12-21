<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Architecture;

use KaririCode\Devkit\Architecture\TrustedExecutionContext;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(TrustedExecutionContext::class)]
final class TrustedExecutionContextTest extends TestCase
{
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
