<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Architecture;

use KaririCode\Devkit\Architecture\TrustedPolicyLoader;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(TrustedPolicyLoader::class)]
final class TrustedPolicyLoaderTest extends TestCase
{
    public function testPinnedPolicyAndCatalogAreAccepted(): void
    {
        $bytes = $this->policy();
        self::assertNotNull(new TrustedPolicyLoader()->load($bytes, hash('sha256', $bytes), '{}'));
    }

    public function testTamperedPolicyAndCatalogAreRejected(): void
    {
        $bytes = $this->policy();
        $digest = hash('sha256', $bytes);
        $loader = new TrustedPolicyLoader();
        self::assertNull($loader->load($bytes . ' ', $digest, '{}'));
        self::assertNull($loader->load($bytes, $digest, '{"changed":true}'));
    }

    public function testMalformedAndEmptyPoliciesAreRejectedEvenWhenPinned(): void
    {
        $loader = new TrustedPolicyLoader();
        foreach (['{', '{}', $this->policy(['required' => []]), $this->policy(['specification' => '4.3.3']), $this->policy(['verifiers' => ['v' => 'invalid']]), $this->policy(['extra' => true])] as $bytes) {
            self::assertNull($loader->load($bytes, hash('sha256', $bytes), '{}'));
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
