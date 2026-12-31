<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Core;

use KaririCode\Devkit\Core\LockedToolsReader;
use KaririCode\Devkit\Security\PackageVersion;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(LockedToolsReader::class)]
final class LockedToolsReaderTest extends TestCase
{
    #[Test]
    public function namesTheRequiredPackagesOfBothListsByName(): void
    {
        $lock = [
            'packages' => [['name' => 'vimeo/psalm', 'version' => '6.18.0'], ['name' => 'amphp/amp', 'version' => 'v3.1.0'], ['name' => 'phpstan/phpstan', 'version' => '2.2.5']],
            'packages-dev' => [['name' => 'infection/infection', 'version' => '0.31.0']],
        ];
        $manifest = ['require' => ['phpstan/phpstan' => '^2.0', 'infection/infection' => '^0.31', 'vimeo/psalm' => '^6.0', 'rector/rector' => '^2.0']];

        // A package the lock holds for another one is not a tool, and a tool the lock does not hold has no version.
        $this->assertEquals([
            new PackageVersion('infection/infection', '0.31.0'),
            new PackageVersion('phpstan/phpstan', '2.2.5'),
            new PackageVersion('vimeo/psalm', '6.18.0'),
        ], LockedToolsReader::read($lock, $manifest));
    }

    #[Test]
    public function leavesOutAnEntryWhoseNameOrVersionIsNotInItsFormat(): void
    {
        $lock = ['packages' => [
            'text',
            ['name' => 'acme/no-version'],
            ['name' => 'acme/number', 'version' => 1],
            ['name' => 'acme/escape', 'version' => "1.0\e[2J"],
            ['name' => 'Acme/Upper', 'version' => '1.0'],
            ['name' => 'acme', 'version' => '1.0'],
            ['name' => 'acme/tool', 'version' => 'dev-main+b1'],
        ]];
        $names = ['acme/no-version', 'acme/number', 'acme/escape', 'Acme/Upper', 'acme', 'acme/tool'];

        $this->assertEquals([new PackageVersion('acme/tool', 'dev-main+b1')], LockedToolsReader::read($lock, ['require' => array_fill_keys($names, '*')]));
    }

    #[Test]
    public function findsNothingInDocumentsThatAreNotALockAndAManifest(): void
    {
        $lock = ['packages' => [['name' => 'phpstan/phpstan', 'version' => '2.2.5']]];

        $this->assertSame([], LockedToolsReader::read([], []));
        $this->assertSame([], LockedToolsReader::read($lock, []));
        $this->assertSame([], LockedToolsReader::read($lock, ['require' => 'phpstan/phpstan']));
        $this->assertSame([], LockedToolsReader::read(['packages' => 'phpstan/phpstan', 'packages-dev' => null], ['require' => ['phpstan/phpstan' => '*']]));
    }
}
