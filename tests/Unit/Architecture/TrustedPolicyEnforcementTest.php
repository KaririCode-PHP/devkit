<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Architecture;

use KaririCode\Devkit\Architecture\TrustedPolicyEnforcement;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(TrustedPolicyEnforcement::class)]
#[Group('fail-closed')]
final class TrustedPolicyEnforcementTest extends TestCase
{
    #[Test]
    public function boundsCatalogSizeAndDecoderDepthIndependentlyOfThePin(): void
    {
        $enforcement = new TrustedPolicyEnforcement();
        $prefix = '{"schemaVersion":"0.1","requirements":[{"id":"I1"}],"metadata":';
        $limit = str_pad($prefix . 'null}', 8_388_608);
        self::assertTrue($enforcement->acceptsCatalog($this->policy($limit), $limit));
        $large = $limit . ' ';
        self::assertFalse($enforcement->acceptsCatalog($this->policy($large), $large));

        // The root object consumes the first level of the 32-level decoder budget.
        foreach ([30 => true, 31 => false] as $levels => $accepted) {
            $catalog = $prefix . str_repeat('[', $levels) . '0' . str_repeat(']', $levels) . '}';
            self::assertSame($accepted, $enforcement->acceptsCatalog($this->policy($catalog), $catalog));
        }
    }

    #[Test]
    public function rejectsMalformedCatalogsEvenWhenTheirDigestMatches(): void
    {
        $enforcement = new TrustedPolicyEnforcement();
        foreach ([
            '{',
            'null',
            '{"schemaVersion":"0.2","requirements":[{"id":"I1"}]}',
            '{"schemaVersion":"0.1"}',
            '{"schemaVersion":"0.1","requirements":{"first":{"id":"I1"}}}',
            '{"schemaVersion":"0.1","requirements":[{"id":"I1"},null]}',
            '{"schemaVersion":"0.1","requirements":[{"id":"I1"},{"id":""}]}',
        ] as $bytes) {
            self::assertFalse($enforcement->acceptsCatalog($this->policy($bytes), $bytes));
        }
    }

    #[Test]
    public function catalogMembershipAndUniqueness(): void
    {
        $enforcement = new TrustedPolicyEnforcement();
        $valid = '{"schemaVersion":"0.1","requirements":[{"id":"I1"}]}';
        self::assertTrue($enforcement->acceptsCatalog($this->policy($valid), $valid));
        foreach (['{"schemaVersion":"0.1","requirements":[{"id":"I2"}]}', '{"schemaVersion":"0.1","requirements":[{"id":"I1"},{"id":"I1"}]}'] as $invalid) {
            self::assertFalse($enforcement->acceptsCatalog($this->policy($invalid), $invalid));
        }
        self::assertFalse($enforcement->acceptsCatalog($this->policy($valid), $valid . ' '));
    }

    #[Test]
    public function contextMustMatchPolicy(): void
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
            ['requirementId' => []],
            ['verifier' => []],
            ['verifier' => ['id' => 'v']],
            ['verifier' => ['id' => [], 'sha256' => str_repeat('a', 64)]],
            ['subject' => ['catalogSha256' => str_repeat('b', 64)]],
            ['verifier' => ['id' => 'other', 'sha256' => str_repeat('a', 64)]],
            ['verifier' => ['id' => 'v', 'sha256' => str_repeat('b', 64)]],
        ] as $override) {
            self::assertFalse($enforcement->acceptsContext($policy, array_replace($context, $override)));
        }
    }

    /** @return array{schemaVersion: string, specification: string, arfa: string, catalogSha256: string, required: array<string, bool>, verifiers: array<string, string>, requirementVerifiers: array<string, string>} */
    private function policy(string $catalog): array
    {
        return [
            'schemaVersion' => '0.2',
            'specification' => '4.8.1',
            'arfa' => '1.3',
            'catalogSha256' => hash('sha256', $catalog),
            'required' => ['I1' => true],
            'verifiers' => ['v' => str_repeat('a', 64), 'other' => str_repeat('a', 64)],
            'requirementVerifiers' => ['I1' => 'v'],
        ];
    }
}
