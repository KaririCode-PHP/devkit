<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Core;

use KaririCode\Devkit\Core\ComponentRepository;
use KaririCode\Devkit\Core\Specification;
use KaririCode\Devkit\Core\SpecificationAsvsMinimums;
use KaririCode\Devkit\Core\SpecificationDeclarations;
use KaririCode\Devkit\Core\SpecificationStatus;
use KaririCode\Devkit\Exception\BundledSpecificationException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(SpecificationAsvsMinimums::class)]
#[CoversClass(SpecificationDeclarations::class)]
#[CoversClass(Specification::class)]
#[Group('fail-closed')]
final class SpecificationAsvsMinimumsTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/kcode_asvs_' . bin2hex(random_bytes(8));
    }

    protected function tearDown(): void
    {
        SpecificationFixture::remove($this->directory);
    }

    #[Test]
    #[DataProvider('declarations')]
    public function checksMinimumAndIdentity(string $package, int $level, ?string $expected, string $status): void
    {
        $manifest = SpecificationFixture::manifest();
        $manifest['rules']['security']['asvsMinimums'] = ['default' => 1, 'components' => ['authenticator' => 2, 'authorization' => 2, 'database' => 2, 'http' => 2, 'nosql' => 2, 'orm' => 2, 'tenancy' => 2]];
        $spec = SpecificationFixture::load($this->directory, $manifest);
        $composer = [
            'name' => $package,
            'extra' => ['kariricode' => ['asvs' => ['level' => $level]]],
        ];
        $result = new SpecificationDeclarations($spec)->check($composer, null === $expected ? null : ComponentRepository::tryFrom($expected));
        $this->assertSame($status, $result[1]->status->value);
    }

    /** @return iterable<string, array{string, int, ?string, string}> */
    public static function declarations(): iterable
    {
        yield 'database floor' => ['kariricode/database', 1, null, 'failed'];
        yield 'orm floor' => ['kariricode/orm', 1, null, 'failed'];
        yield 'http floor' => ['kariricode/http', 1, 'KaririCode-PHP/http', 'failed'];
        yield 'authenticator floor' => ['kariricode/authenticator', 1, 'KaririCode-PHP/authenticator', 'failed'];
        yield 'authorization floor' => ['kariricode/authorization', 1, null, 'failed'];
        yield 'nosql floor' => ['kariricode/nosql', 1, null, 'failed'];
        yield 'tenancy floor' => ['kariricode/tenancy', 1, null, 'failed'];
        yield 'local pass' => ['kariricode/database', 2, null, 'passed'];
        yield 'above floor' => ['kariricode/database', 3, 'KaririCode-PHP/database', 'passed'];
        yield 'expected repo match' => ['kariricode/database', 2, 'KaririCode-PHP/database', 'passed'];
        yield 'rename' => ['kariricode/util', 1, 'KaririCode-PHP/database', 'failed'];
        yield 'vendor spoof' => ['other/database', 1, 'KaririCode-PHP/database', 'failed'];
        yield 'case spoof' => ['KaririCode/database', 1, 'KaririCode-PHP/database', 'failed'];
        yield 'malformed package of an expected repo' => ['kariricode//database', 2, 'KaririCode-PHP/database', 'failed'];
        yield 'malformed package' => ['kariricode//database', 1, null, 'incomplete'];
        yield 'default' => ['kariricode/util', 1, null, 'passed'];
        yield 'third party default' => ['other/database', 1, null, 'passed'];
        yield 'valid double hyphen' => ['other/foo--bar', 1, null, 'passed'];
        yield 'invalid triple hyphen' => ['other/foo---bar', 1, null, 'incomplete'];
        yield 'invalid level' => ['kariricode/database', 4, null, 'failed'];
    }

    #[Test]
    public function legacyManifestCannotEstablishBoundMinimum(): void
    {
        $spec = SpecificationFixture::load($this->directory);
        $composer = ['name' => 'kariricode/database', 'extra' => ['kariricode' => ['asvs' => ['level' => 1]]]];
        $declarations = new SpecificationDeclarations($spec);
        $this->assertSame(SpecificationStatus::Passed, $declarations->check($composer)[1]->status);
        $this->assertSame(SpecificationStatus::Incomplete, $declarations->check($composer, ComponentRepository::tryFrom('KaririCode-PHP/database'))[1]->status);
    }

    #[Test]
    #[DataProvider('malformed')]
    public function rejectsMalformedMinima(mixed $minima): void
    {
        $manifest = SpecificationFixture::manifest();
        $manifest['rules']['security']['asvsMinimums'] = $minima;
        $this->expectException(BundledSpecificationException::class);
        SpecificationFixture::load($this->directory, $manifest);
    }

    /** @return iterable<string, array{mixed}> */
    public static function malformed(): iterable
    {
        yield 'null' => [null];
        yield 'list' => [[1, 2]];
        yield 'missing default' => [['components' => ['database' => 2]]];
        yield 'string default' => [['default' => '1', 'components' => ['database' => 2]]];
        yield 'invalid default' => [['default' => 0, 'components' => ['database' => 2]]];
        yield 'extra field' => [['default' => 1, 'components' => ['database' => 2], 'extra' => true]];
        yield 'no components' => [['default' => 1, 'components' => []]];
        yield 'numeric component key' => [['default' => 1, 'components' => [2]]];
        yield 'wrong component spelling' => [['default' => 1, 'components' => ['Database' => 2]]];
        yield 'string component level' => [['default' => 1, 'components' => ['database' => '2']]];
        yield 'below default' => [['default' => 2, 'components' => ['database' => 1]]];
        yield 'unknown level' => [['default' => 1, 'components' => ['database' => 4]]];
    }
}
