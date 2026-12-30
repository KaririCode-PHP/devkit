<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Command;

use KaririCode\Devkit\Command\SupportedProvider;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(SupportedProvider::class)]
final class SupportedProviderTest extends TestCase
{
    #[Test]
    #[DataProvider('providers')]
    public function supportsTheReleasesThatItsRequirementNames(string $id, string $supported, string $refused, string $requirement): void
    {
        $provider = SupportedProvider::from($id);
        self::assertTrue($provider->supports($supported));
        self::assertFalse($provider->supports($refused));
        self::assertSame($requirement, $provider->requirement());
    }

    /** @return iterable<string, array{string, string, string, string}> The provider id, a release it supports, one it refuses, and its requirement */
    public static function providers(): iterable
    {
        yield 'project audit' => ['composer-audit', '2.8.0', '2.7.9', 'Composer, a stable 2.x release from 2.8.0'];
        yield 'toolchain audit' => ['composer-audit-toolchain', '2.10.1', '3.0.0', 'Composer, a stable 2.x release from 2.8.0'];
        yield 'Gitleaks' => ['gitleaks', '8.25.0', '8.24.3', 'Gitleaks, a stable 8.x release from 8.25.0'];
        yield 'Psalm' => ['psalm-taint', '6.24.0', '7.0.0-beta1', 'Psalm, a stable 6.x release'];
        yield 'Semgrep' => ['semgrep', '1.188.0', '1.187.0', 'Semgrep, a stable 1.x release from 1.188.0'];
        yield 'Semgrep on the configuration files' => ['semgrep-config', '1.190.0', '2.2.0', 'Semgrep, a stable 1.x release from 1.188.0'];
        yield 'OpenGrep' => ['opengrep', '2.2.0', '1.188.0', 'OpenGrep 2.2.0'];
        yield 'OpenGrep on the configuration files' => ['opengrep-config', '2.2.0', '2.2.1', 'OpenGrep 2.2.0'];
    }

    #[Test]
    public function everyProviderIsHeldToItsRequirement(): void
    {
        self::assertSame(array_column(SupportedProvider::cases(), 'value'), array_column(iterator_to_array(self::providers(), false), 0));
    }
}
