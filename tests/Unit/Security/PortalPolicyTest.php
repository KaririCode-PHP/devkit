<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Security;

use KaririCode\Devkit\Exception\InvalidTrustedPolicyException;
use KaririCode\Devkit\Security\PortalPolicy;
use KaririCode\Devkit\Security\TrustedPolicyLoader;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(PortalPolicy::class)]
#[CoversClass(TrustedPolicyLoader::class)]
final class PortalPolicyTest extends TestCase
{
    #[Test]
    public function acceptsTheExplicitProfileOnlyUnderItsOwnerDigest(): void
    {
        $bytes = self::document();
        $policy = TrustedPolicyLoader::portal($bytes, hash('sha256', $bytes));
        $this->assertSame('KaririCode-PHP/documentation', $policy->repository);
        $this->assertSame('.', $policy->projectRoot);
        $this->assertSame('package.json', $policy->manifest);
        $this->assertSame('package-lock.json', $policy->lock);
        $this->assertSame('dist', $policy->output);
        $this->assertSame(['astro', 'css', 'json', 'md', 'mjs', 'php'], $policy->sourceFormats);
        $this->assertSame(['node' => str_repeat('1', 64)], $policy->toolchain);
        $this->assertSame(PortalPolicy::CONTROLS, $policy->required);
    }

    #[Group('fail-closed')]
    #[Test]
    public function rejectsTheWrongOwnerDigestBeforeReadingTheDocument(): void
    {
        $this->expectException(InvalidTrustedPolicyException::class);
        $this->expectExceptionCode(9804);
        $this->expectExceptionMessage('Owner document integrity check failed.');
        TrustedPolicyLoader::portal('{', str_repeat('0', 64));
    }

    #[Group('fail-closed')]
    #[Test]
    #[DataProvider('invalidDocuments')]
    public function refusesMalformedOrIncompletePolicies(string $bytes): void
    {
        $this->expectException(InvalidTrustedPolicyException::class);
        $this->expectExceptionCode(9804);
        TrustedPolicyLoader::portal($bytes, hash('sha256', $bytes));
    }

    /** @return iterable<string, array{string}> */
    public static function invalidDocuments(): iterable
    {
        yield 'invalid JSON' => ['{'];
        yield 'wrong type' => ['[]'];
        yield 'wrong profile' => [self::document(['profile' => 'kariricode'])];
        yield 'version' => [self::document(['schema_version' => '2.0'])];
        yield 'unknown property' => [self::document(['allow' => true])];
        yield 'repository' => [self::document(['repository' => '../portal'])];
        yield 'traversal' => [self::document(['project_root' => '../portal'])];
        yield 'Git metadata output' => [self::document(['output' => '.git/objects'])];
        yield 'absolute manifest' => [self::document(['manifest' => '/package.json'])];
        yield 'option-like lock' => [self::document(['lock' => '-lock'])];
        yield 'missing control' => [self::document(['required' => ['scope']])];
        yield 'duplicate control' => [self::document(['required' => [...PortalPolicy::CONTROLS, 'scope']])];
        yield 'invalid extra control' => [self::document(['required' => [...PortalPolicy::CONTROLS, 'bad!']])];
        yield 'unknown format' => [self::document(['source_formats' => ['exe']])];
        yield 'duplicate format' => [self::document(['source_formats' => ['md', 'md']])];
        yield 'missing tools' => [self::document(['toolchain' => []])];
        yield 'bad tool digest' => [self::document(['toolchain' => ['node' => 'x']])];
        yield 'bad tool identity' => [self::document(['toolchain' => ['NODE' => str_repeat('1', 64)]])];
        yield 'output overlaps lock' => [self::document(['output' => 'out', 'lock' => 'out/lock.json'])];
        yield 'same manifest and lock' => [self::document(['lock' => 'package.json'])];
        yield 'duplicate JSON member' => [str_replace('"profile":', '"profile":"documentation-portal","profile":', self::document())];
        yield 'trailing whitespace' => [self::document() . "\n"];
    }

    /** @param array<string, mixed> $changes */
    public static function document(array $changes = []): string
    {
        return json_encode(array_replace([
            'schema_version' => '1.0',
            'profile' => 'documentation-portal',
            'repository' => 'KaririCode-PHP/documentation',
            'project_root' => '.',
            'manifest' => 'package.json',
            'lock' => 'package-lock.json',
            'source_formats' => ['astro', 'css', 'json', 'md', 'mjs', 'php'],
            'output' => 'dist',
            'toolchain' => ['node' => str_repeat('1', 64)],
            'required' => PortalPolicy::CONTROLS,
        ], $changes), JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
    }
}
