<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Security;

use KaririCode\Devkit\Exception\InvalidTrustedPolicyException;
use KaririCode\Devkit\Security\PortalPolicy;
use KaririCode\Devkit\Security\PortalScope;
use KaririCode\Devkit\Security\PortalVerifierRegistry;
use KaririCode\Devkit\Security\TrustedPolicyLoader;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(PortalVerifierRegistry::class)]
#[CoversClass(TrustedPolicyLoader::class)]
final class PortalVerifierRegistryTest extends TestCase
{
    private string $root = '';

    #[Override]
    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/portal-registry-' . bin2hex(random_bytes(6));
        mkdir($this->root, 0o700);
        file_put_contents($this->root . '/package.json', '{}');
        file_put_contents($this->root . '/package-lock.json', '{}');
    }

    #[Override]
    protected function tearDown(): void
    {
        unlink($this->root . '/package.json');
        unlink($this->root . '/package-lock.json');
        rmdir($this->root);
    }

    #[Test]
    public function bindsEveryControlAndExplicitOwnerExtraToPinnedTools(): void
    {
        $scope = $this->scope();
        $bytes = self::document($scope);
        $registry = PortalVerifierRegistry::load($scope, $bytes, hash('sha256', $bytes));
        $this->assertSame($scope->ownerDigest, $registry->ownerDigest);
        $this->assertSame(hash('sha256', $bytes), $registry->digest);
        $this->assertCount(9, $registry->bindings);
        $this->assertSame(str_repeat('1', 64), $registry->verifierDigest('content', 'node'));
        $this->assertSame(str_repeat('2', 64), $registry->verifierDigest('browser', 'chromium'));
        $this->assertSame(str_repeat('2', 64), $registry->verifierDigest('extra', 'chromium'));
    }

    #[Test]
    #[Group('fail-closed')]
    public function rejectsAValidPinnedToolThatIsNotAuthorizedForTheControl(): void
    {
        $scope = $this->scope();
        $bytes = self::document($scope);
        $registry = PortalVerifierRegistry::load($scope, $bytes, hash('sha256', $bytes));
        $this->expectException(InvalidTrustedPolicyException::class);
        $registry->verifierDigest('content', 'chromium');
    }

    #[Test]
    #[Group('fail-closed')]
    public function rejectsUnknownControlEvenForAPinnedVerifier(): void
    {
        $scope = $this->scope();
        $bytes = self::document($scope);
        $registry = PortalVerifierRegistry::load($scope, $bytes, hash('sha256', $bytes));
        $this->expectException(InvalidTrustedPolicyException::class);
        $registry->verifierDigest('unknown', 'node');
    }

    #[Test]
    #[Group('fail-closed')]
    public function rejectsAnUntrustedRegistryDigestBeforeParsing(): void
    {
        $scope = $this->scope();
        $this->expectException(InvalidTrustedPolicyException::class);
        $this->expectExceptionMessage('Owner document integrity check failed.');
        PortalVerifierRegistry::load($scope, self::document($scope), str_repeat('0', 64));
    }

    #[Test]
    #[Group('fail-closed')]
    #[DataProvider('invalidRegistries')]
    public function rejectsMalformedOrIncompleteBindings(string $case): void
    {
        $scope = $this->scope();
        $bytes = self::invalid($scope, $case);
        $this->expectException(InvalidTrustedPolicyException::class);
        PortalVerifierRegistry::load($scope, $bytes, hash('sha256', $bytes));
    }

    /** @return iterable<string, array{string}> */
    public static function invalidRegistries(): iterable
    {
        foreach (['bad JSON', 'list', 'version', 'owner', 'missing', 'missing extra', 'unknown', 'unpinned', 'duplicate', 'noncanonical', 'unknown member', 'non-string'] as $case) {
            yield $case => [$case];
        }
    }

    private static function invalid(PortalScope $scope, string $case): string
    {
        $bytes = self::document($scope);

        return match ($case) {
            'bad JSON' => '{',
            'list' => '[]',
            'version' => self::document($scope, ['schema_version' => '2.0']),
            'owner' => self::document($scope, ['owner_digest' => str_repeat('0', 64)]),
            'missing' => str_replace('"scope":"node",', '', $bytes),
            'missing extra' => str_replace('"extra":"chromium",', '', $bytes),
            'unknown' => str_replace('"scope":"node"', '"scope":"node","unknown":"node"', $bytes),
            'unpinned' => str_replace('"scope":"node"', '"scope":"other"', $bytes),
            'duplicate' => str_replace('"scope":"node"', '"scope":"chromium","scope":"node"', $bytes),
            'noncanonical' => $bytes . "\n",
            'unknown member' => self::document($scope, ['allow' => true]),
            'non-string' => str_replace('"scope":"node"', '"scope":true', $bytes),
            default => throw InvalidTrustedPolicyException::invalidProperty(),
        };
    }

    private function scope(): PortalScope
    {
        $bytes = PortalPolicyTest::document([
            'toolchain' => ['node' => str_repeat('1', 64), 'chromium' => str_repeat('2', 64)],
            'required' => [...PortalPolicy::CONTROLS, 'extra'],
        ]);

        return PortalScope::resolve($bytes, hash('sha256', $bytes), $this->root, 'KaririCode-PHP/documentation');
    }

    /** @param array<string, mixed> $changes */
    private static function document(PortalScope $scope, array $changes = []): string
    {
        $bindings = array_fill_keys($scope->policy->required, 'node');
        $bindings['browser'] = 'chromium';
        $bindings['extra'] = 'chromium';
        ksort($bindings, SORT_STRING);

        return json_encode(array_replace([
            'schema_version' => '1.0',
            'owner_digest' => $scope->ownerDigest,
            'bindings' => $bindings,
        ], $changes), JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
    }
}
