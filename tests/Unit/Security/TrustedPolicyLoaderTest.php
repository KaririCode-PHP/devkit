<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Security;

use InvalidArgumentException;
use KaririCode\Devkit\Exception\InvalidTrustedPolicyException;
use KaririCode\Devkit\Security\Severity;
use KaririCode\Devkit\Security\TrustedPolicyLoader;
use KaririCode\Devkit\ValueObject\Sha256;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(TrustedPolicyLoader::class)]
#[CoversClass(InvalidTrustedPolicyException::class)]
final class TrustedPolicyLoaderTest extends TestCase
{
    private const string POLICY = '{"minimum_blocking_severity":"high","schema_version":"1.0"}';

    #[Test]
    public function admitsAConfigurationUnderTheDigestOfItsBytes(): void
    {
        $bytes = json_encode([
            'schema_version' => '1.0',
            'required' => ['audit'],
            'providers' => [['id' => 'audit', 'version' => '1.2.3', 'path' => '/opt/audit', 'sha256' => str_repeat('a', 64), 'timeout_ms' => 1000, 'output_bytes' => 1024]],
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);

        $configuration = TrustedPolicyLoader::configuration($bytes, Sha256::of($bytes));

        $this->assertSame(['audit'], $configuration->required);
        $this->assertSame('/opt/audit', $configuration->providers['audit']->pin->path);

        $this->expectException(InvalidTrustedPolicyException::class);
        $this->expectExceptionCode(9804);
        $this->expectExceptionMessage('Owner document integrity check failed.');
        TrustedPolicyLoader::configuration($bytes, Sha256::of($bytes . ' '));
    }

    #[Test]
    public function admitsThePolicyInItsCanonicalForm(): void
    {
        $policy = TrustedPolicyLoader::policy(self::POLICY, Sha256::of(self::POLICY));

        $this->assertSame(Severity::High, $policy->minimumBlockingSeverity);
        $this->assertTrue($policy->blocks(Severity::Critical));
        $this->assertFalse($policy->blocks(Severity::Medium));
    }

    #[Group('fail-closed')]
    #[Test]
    public function checksTheDigestOfAPolicyBeforeItReadsIt(): void
    {
        $this->expectException(InvalidTrustedPolicyException::class);
        $this->expectExceptionCode(9804);
        $this->expectExceptionMessage('Owner document integrity check failed.');
        TrustedPolicyLoader::policy('{', Sha256::from(str_repeat('0', 64)));
    }

    #[Group('fail-closed')]
    #[Test]
    #[DataProvider('otherPolicies')]
    public function refusesAPolicyThatIsNotTheCanonicalFormOfItsSchema(string $bytes, string $message): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage($message);
        TrustedPolicyLoader::policy($bytes, Sha256::of($bytes));
    }

    /** @return iterable<string, array{string, string}> */
    public static function otherPolicies(): iterable
    {
        yield 'empty' => ['', 'Invalid policy JSON.'];
        yield 'not JSON' => ['{', 'Invalid policy JSON.'];
        yield 'nested deeper than 16' => [str_repeat('[', 17) . str_repeat(']', 17), 'Invalid policy JSON.'];
        yield 'a string' => ['"high"', 'Invalid policy document.'];
        yield 'a number' => ['5', 'Invalid policy document.'];
        yield 'a list' => ['["high","1.0"]', 'Invalid policy property.'];
        yield 'a numeric property name' => ['{"0":"high","schema_version":"1.0"}', 'Invalid policy property.'];
        yield 'an unknown severity' => ['{"minimum_blocking_severity":"unknown","schema_version":"1.0"}', 'Invalid security policy.'];
        yield 'another schema version' => ['{"minimum_blocking_severity":"high","schema_version":"2.0"}', 'Invalid security policy.'];
        yield 'another property' => ['{"allow":true,"minimum_blocking_severity":"high","schema_version":"1.0"}', 'Invalid security policy.'];
        yield 'properties in another order' => ['{"schema_version":"1.0","minimum_blocking_severity":"high"}', 'Policy document is not canonical.'];
        yield 'property given twice' => ['{"minimum_blocking_severity":"low","minimum_blocking_severity":"high","schema_version":"1.0"}', 'Policy document is not canonical.'];
        yield 'spaces' => ['{"minimum_blocking_severity": "high", "schema_version": "1.0"}', 'Policy document is not canonical.'];
        yield 'final line break' => [self::POLICY . "\n", 'Policy document is not canonical.'];
    }
}
