<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Core;

use InvalidArgumentException;
use KaririCode\Devkit\Core\ConformanceProfile;
use KaririCode\Devkit\Core\ScopeInventory;
use KaririCode\Devkit\Core\ScopePolicy;
use PHPUnit\Framework\TestCase;

final class ScopePolicyTest extends TestCase
{
    public function testExactInventory(): void
    {
        $json = $this->policy();
        $policy = $this->read($json, ['app']);
        self::assertSame(ConformanceProfile::Application, $policy->profiles['app']);
        self::assertSame(['.', 'app'], ScopeInventory::fromTrackedPaths("app/composer.lock\0composer.lock\0README.md\0"));
    }

    public function testMissingScopeRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->read($this->policy(), ['app', 'other']);
    }

    public function testUnexpectedScopeRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->read($this->policy(), []);
    }

    public function testDuplicateScopeRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->read($this->policy('app', 'application', true), ['app']);
    }

    public function testUnknownProfileRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->read($this->policy('app', 'unknown'), ['app']);
    }

    public function testTraversalRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->read($this->policy('../app'), ['../app']);
    }

    public function testDigestMismatchRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        ScopePolicy::fromJson($this->policy(), str_repeat('0', 64), 'KaririCode-PHP/examples', str_repeat('a', 40), str_repeat('b', 40), ['app']);
    }

    public function testTruncatedInventoryRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        ScopeInventory::fromTrackedPaths('app/composer.lock');
    }

    private function policy(string $path = 'app', string $profile = 'application', bool $duplicate = false): string
    {
        $scope = ['path' => $path, 'profile' => $profile, 'rationale' => 'Reviewed scope'];
        return json_encode([
            'schemaVersion' => '0.1',
            'repository' => 'KaririCode-PHP/examples',
            'candidateCommit' => str_repeat('a', 40),
            'specificationRevision' => str_repeat('b', 40),
            'scopes' => $duplicate ? [$scope, $scope] : [$scope],
        ], JSON_THROW_ON_ERROR);
    }

    /** @param list<string> $inventory */
    private function read(string $json, array $inventory): ScopePolicy
    {
        return ScopePolicy::fromJson($json, hash('sha256', $json), 'KaririCode-PHP/examples', str_repeat('a', 40), str_repeat('b', 40), $inventory);
    }
}
