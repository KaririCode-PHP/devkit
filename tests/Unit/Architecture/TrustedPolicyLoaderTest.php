<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Architecture;

use KaririCode\Devkit\Architecture\TrustedPolicy;
use KaririCode\Devkit\Architecture\TrustedPolicyLoader;
use KaririCode\Devkit\Architecture\TrustedPolicyReader;
use KaririCode\Devkit\ValueObject\Sha256;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(TrustedPolicyLoader::class)]
#[CoversClass(TrustedPolicyReader::class)]
#[CoversClass(TrustedPolicy::class)]
#[Group('fail-closed')]
final class TrustedPolicyLoaderTest extends TestCase
{
    /** @return iterable<string, array{string, string, list<int>}> */
    public static function runtimePlans(): iterable
    {
        yield 'original catalog' => ['4.8.1', 'I1 I2 I3 I4 A2 A3 L1-DPO L1-SYNC L1-PROTOCOL', [22, 34, 43]];
        yield 'published catalog' => ['4.12.0', 'I1 I2 I3 I4 A1 A2 A3 ERROR-COMPLETENESS L1-DPO L1-SYNC L1-PROTOCOL', [24, 36, 45]];
    }

    /** @param list<int> $counts */
    #[Test]
    #[DataProvider('runtimePlans')]
    public function rejectsEverySingleOmissionFromCumulativeLevelPlans(string $specification, string $core, array $counts): void
    {
        $loader = new TrustedPolicyLoader();
        $required = [];
        foreach ([
            1 => [$core, 1, 13],
            2 => ['L2-FUTURE L2-LOOP L2-PIPELINE L2-IO L2-DOC L2-DETECT', 14, 19],
            3 => ['L3-WORKER L3-STREAM L3-METRICS L3-ADAPT', 20, 24],
        ] as $level => [$ids, $first, $last]) {
            foreach (explode(' ', $ids) as $id) {
                $required['ARFA-1.3-' . $id] = true;
            }
            foreach (range($first, $last) as $number) {
                $required['ARFA-1.3-D' . str_pad((string) $number, 2, '0', STR_PAD_LEFT)] = true;
            }
            $catalog = json_encode(['schemaVersion' => '0.1', 'requirements' => array_map(static fn(string $id): array => ['id' => $id], array_keys($required))], JSON_THROW_ON_ERROR);
            self::assertCount($counts[$level - 1], $required);
            $base = ['specification' => $specification, 'experimentalLevel' => $level, 'catalogSha256' => hash('sha256', $catalog)];
            $policy = $this->policy($base + ['required' => $required]);
            self::assertNotNull($loader->loadPlan(bytes: $policy, trustedDigest: Sha256::of($policy), catalogBytes: $catalog));
            foreach (array_keys($required) as $id) {
                $partial = $required;
                unset($partial[$id]);
                $policy = $this->policy($base + ['required' => $partial]);
                self::assertNull($loader->loadPlan(bytes: $policy, trustedDigest: Sha256::of($policy), catalogBytes: $catalog), $id);
            }
        }
        foreach ([null, '1', 0, 4, true] as $invalid) {
            $policy = $this->policy(['specification' => $specification, 'experimentalLevel' => $invalid, 'required' => $required, 'catalogSha256' => hash('sha256', $catalog)]);
            self::assertNull($loader->loadPlan(bytes: $policy, trustedDigest: Sha256::of($policy), catalogBytes: $catalog));
        }
    }

    #[Test]
    public function loadsOnlyPlansWithPinnedCatalogMembership(): void
    {
        $loader = new TrustedPolicyLoader();
        $catalog = '{"schemaVersion":"0.1","requirements":[{"id":"I1"}]}';
        $policy = $this->policy(['catalogSha256' => hash('sha256', $catalog)]);
        $plan = $loader->loadPlan(bytes: $policy, trustedDigest: Sha256::of($policy), catalogBytes: $catalog);
        self::assertEquals(new TrustedPolicy(
            catalogSha256: Sha256::of($catalog),
            required: ['I1' => true],
            verifiers: ['v' => Sha256::from(str_repeat('a', 64))],
            requirementVerifiers: ['I1' => 'v'],
        ), $plan);

        $absent = $this->policy(['catalogSha256' => hash('sha256', $catalog), 'required' => ['I2' => true]]);
        self::assertNull($loader->loadPlan(bytes: $absent, trustedDigest: Sha256::of($absent), catalogBytes: $catalog));
        self::assertNull($loader->loadPlan(bytes: $policy, trustedDigest: Sha256::of($absent), catalogBytes: $catalog));
    }

    #[Test]
    public function enforcesBothSizeLimitsIndependentlyEvenWithMatchingPins(): void
    {
        $loader = new TrustedPolicyLoader();
        $catalog = str_pad('{}', 8_388_608);
        $policy = str_pad($this->policy(['catalogSha256' => hash('sha256', $catalog)]), 1_048_576);
        self::assertNotNull($loader->load(bytes: $policy, trustedDigest: Sha256::of($policy), catalogBytes: $catalog));
        $large = $policy . ' ';
        self::assertNull($loader->load(bytes: $large, trustedDigest: Sha256::of($large), catalogBytes: $catalog));
        $catalog .= ' ';
        $policy = $this->policy(['catalogSha256' => hash('sha256', $catalog)]);
        self::assertNull($loader->load(bytes: $policy, trustedDigest: Sha256::of($policy), catalogBytes: $catalog));
    }

    #[Test]
    public function rejectsEmptyAndNumericMapKeys(): void
    {
        foreach ([['required' => ['' => true]], ['required' => [true]], ['required' => ['I1' => 1]], ['verifiers' => ['' => hash('sha256', 'v')], 'requirementVerifiers' => ['I1' => '']], ['verifiers' => []]] as $override) {
            $bytes = $this->policy($override);
            self::assertNull(new TrustedPolicyLoader()->load(bytes: $bytes, trustedDigest: Sha256::of($bytes), catalogBytes: '{}'));
        }
    }

    #[Test]
    public function pinnedPolicyAndCatalogAreAccepted(): void
    {
        $bytes = $this->policy();
        self::assertNotNull(new TrustedPolicyLoader()->load(bytes: $bytes, trustedDigest: Sha256::of($bytes), catalogBytes: '{}'));
    }

    #[Test]
    public function tamperedPolicyAndCatalogAreRejected(): void
    {
        $bytes = $this->policy();
        $digest = Sha256::of($bytes);
        $loader = new TrustedPolicyLoader();
        self::assertNull($loader->load(bytes: $bytes . ' ', trustedDigest: $digest, catalogBytes: '{}'));
        self::assertNull($loader->load(bytes: $bytes, trustedDigest: $digest, catalogBytes: '{"changed":true}'));
    }

    #[Test]
    public function malformedAndEmptyPoliciesAreRejectedEvenWhenPinned(): void
    {
        $loader = new TrustedPolicyLoader();
        foreach (['{', '{}', $this->policy(['required' => []]), $this->policy(['specification' => '4.3.3']), $this->policy(['verifiers' => ['v' => 'invalid']]), $this->policy(['extra' => true])] as $bytes) {
            self::assertNull($loader->load(bytes: $bytes, trustedDigest: Sha256::of($bytes), catalogBytes: '{}'));
        }
    }

    #[Test]
    public function rejectsAPlanWithoutOneRegisteredVerifierPerRequiredId(): void
    {
        $loader = new TrustedPolicyLoader();
        foreach ([
            ['schemaVersion' => '0.1'],
            ['specification' => '4.12'],
            ['specification' => null],
            ['specification' => '4.12.0', 'arfa' => '1.2'],
            ['specification' => '4.12.0', 'schemaVersion' => '0.1'],
            ['requirementVerifiers' => null],
            ['requirementVerifiers' => []],
            ['required' => ['I1' => true, 'I2' => false], 'requirementVerifiers' => ['I1' => 'v']],
            ['requirementVerifiers' => ['I1' => 'v', 'I2' => 'v']],
            ['requirementVerifiers' => ['I1' => 'unknown']],
            ['requirementVerifiers' => ['I1' => ['v']]],
        ] as $override) {
            $bytes = $this->policy($override);
            self::assertNull($loader->load(bytes: $bytes, trustedDigest: Sha256::of($bytes), catalogBytes: '{}'));
        }
    }

    /** @param array<string, mixed> $overrides */
    private function policy(array $overrides = []): string
    {
        $required = $overrides['required'] ?? ['I1' => true];

        return json_encode(array_replace([
            'schemaVersion' => '0.2',
            'specification' => '4.8.1',
            'arfa' => '1.3',
            'catalogSha256' => hash('sha256', '{}'),
            'required' => $required,
            'verifiers' => ['v' => str_repeat('a', 64)],
            'requirementVerifiers' => \is_array($required) ? array_fill_keys(array_keys($required), 'v') : [],
        ], $overrides), JSON_THROW_ON_ERROR);
    }
}
