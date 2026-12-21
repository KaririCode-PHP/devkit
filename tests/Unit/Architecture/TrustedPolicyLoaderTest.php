<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Architecture;

use KaririCode\Devkit\Architecture\TrustedPolicyLoader;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(TrustedPolicyLoader::class)]
#[Group('fail-closed')]
final class TrustedPolicyLoaderTest extends TestCase
{
    #[Test]
    public function loadsOnlyPlansWithPinnedCatalogMembership(): void
    {
        $loader = new TrustedPolicyLoader();
        $catalog = '{"schemaVersion":"0.1","requirements":[{"id":"I1"}]}';
        $policy = $this->policy(['catalogSha256' => hash('sha256', $catalog)]);
        $plan = $loader->loadPlan(bytes: $policy, trustedDigest: hash('sha256', $policy), catalogBytes: $catalog);
        self::assertSame(['I1' => true], $plan['required'] ?? null);

        $absent = $this->policy(['catalogSha256' => hash('sha256', $catalog), 'required' => ['I2' => true]]);
        self::assertNull($loader->loadPlan(bytes: $absent, trustedDigest: hash('sha256', $absent), catalogBytes: $catalog));
        self::assertNull($loader->loadPlan(bytes: $policy, trustedDigest: hash('sha256', $absent), catalogBytes: $catalog));
    }

    #[Test]
    public function enforcesBothSizeLimitsIndependentlyEvenWithMatchingPins(): void
    {
        $loader = new TrustedPolicyLoader();
        $catalog = str_pad('{}', 8_388_608);
        $policy = str_pad($this->policy(['catalogSha256' => hash('sha256', $catalog)]), 1_048_576);
        self::assertNotNull($loader->load(bytes: $policy, trustedDigest: hash('sha256', $policy), catalogBytes: $catalog));
        $large = $policy . ' ';
        self::assertNull($loader->load(bytes: $large, trustedDigest: hash('sha256', $large), catalogBytes: $catalog));
        $catalog .= ' ';
        $policy = $this->policy(['catalogSha256' => hash('sha256', $catalog)]);
        self::assertNull($loader->load(bytes: $policy, trustedDigest: hash('sha256', $policy), catalogBytes: $catalog));
    }

    #[Test]
    public function rejectsEmptyAndNumericMapKeys(): void
    {
        foreach ([['required' => ['' => true]], ['required' => [true]], ['verifiers' => ['' => hash('sha256', 'v')]]] as $override) {
            $bytes = $this->policy($override);
            self::assertNull(new TrustedPolicyLoader()->load(bytes: $bytes, trustedDigest: hash('sha256', $bytes), catalogBytes: '{}'));
        }
    }

    #[Test]
    public function pinnedPolicyAndCatalogAreAccepted(): void
    {
        $bytes = $this->policy();
        self::assertNotNull(new TrustedPolicyLoader()->load(bytes: $bytes, trustedDigest: hash('sha256', $bytes), catalogBytes: '{}'));
    }

    #[Test]
    public function tamperedPolicyAndCatalogAreRejected(): void
    {
        $bytes = $this->policy();
        $digest = hash('sha256', $bytes);
        $loader = new TrustedPolicyLoader();
        self::assertNull($loader->load(bytes: $bytes . ' ', trustedDigest: $digest, catalogBytes: '{}'));
        self::assertNull($loader->load(bytes: $bytes, trustedDigest: $digest, catalogBytes: '{"changed":true}'));
    }

    #[Test]
    public function malformedAndEmptyPoliciesAreRejectedEvenWhenPinned(): void
    {
        $loader = new TrustedPolicyLoader();
        foreach (['{', '{}', $this->policy(['required' => []]), $this->policy(['specification' => '4.3.3']), $this->policy(['verifiers' => ['v' => 'invalid']]), $this->policy(['extra' => true])] as $bytes) {
            self::assertNull($loader->load(bytes: $bytes, trustedDigest: hash('sha256', $bytes), catalogBytes: '{}'));
        }
    }

    /** @param array<string, mixed> $overrides */
    private function policy(array $overrides = []): string
    {
        return json_encode(array_replace([
            'schemaVersion' => '0.1',
            'specification' => '4.8.1',
            'arfa' => '1.3',
            'catalogSha256' => hash('sha256', '{}'),
            'required' => ['I1' => true],
            'verifiers' => ['v' => str_repeat('a', 64)],
        ], $overrides), JSON_THROW_ON_ERROR);
    }
}
