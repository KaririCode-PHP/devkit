<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Architecture;

use KaririCode\Devkit\Architecture\TrustedPolicyEnforcement;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(TrustedPolicyEnforcement::class)]
final class TrustedPolicyEnforcementTest extends TestCase
{
    public function testCatalogMembershipAndUniqueness(): void
    {
        $enforcement = new TrustedPolicyEnforcement();
        $valid = '{"schemaVersion":"0.1","requirements":[{"id":"I1"}]}';
        self::assertTrue($enforcement->acceptsCatalog($this->policy($valid), $valid));
        foreach (['{"schemaVersion":"0.1","requirements":[{"id":"I2"}]}', '{"schemaVersion":"0.1","requirements":[{"id":"I1"},{"id":"I1"}]}'] as $invalid) {
            self::assertFalse($enforcement->acceptsCatalog($this->policy($invalid), $invalid));
        }
        self::assertFalse($enforcement->acceptsCatalog($this->policy($valid), $valid . ' '));
    }

    public function testContextMustMatchPolicy(): void
    {
        $policy = $this->policy('{}');
        $context = [
            'requirementId' => 'I1',
            'subject' => ['catalogSha256' => $policy['catalogSha256']],
            'verifier' => ['id' => 'v', 'sha256' => str_repeat('a', 64)],
        ];
        $enforcement = new TrustedPolicyEnforcement();
        self::assertTrue($enforcement->acceptsContext($policy, $context));
        foreach ([
            ['requirementId' => 'I2'],
            ['subject' => ['catalogSha256' => str_repeat('b', 64)]],
            ['verifier' => ['id' => 'other', 'sha256' => str_repeat('a', 64)]],
            ['verifier' => ['id' => 'v', 'sha256' => str_repeat('b', 64)]],
        ] as $override) {
            self::assertFalse($enforcement->acceptsContext($policy, array_replace($context, $override)));
        }
    }

    /** @return array{schemaVersion: string, specification: string, arfa: string, catalogSha256: string, required: array<string, bool>, verifiers: array<string, string>} */
    private function policy(string $catalog): array
    {
        return [
            'schemaVersion' => '0.1',
            'specification' => '4.8.1',
            'arfa' => '1.3',
            'catalogSha256' => hash('sha256', $catalog),
            'required' => ['I1' => true],
            'verifiers' => ['v' => str_repeat('a', 64)],
        ];
    }
}
