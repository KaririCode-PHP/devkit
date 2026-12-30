<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Security;

use InvalidArgumentException;
use KaririCode\Contract\Exception\Configuration;
use KaririCode\Devkit\Exception\InvalidProviderSpecificationException;
use KaririCode\Devkit\Exception\InvalidSecurityConfigurationException;
use KaririCode\Devkit\Security\ConfiguredProvider;
use KaririCode\Devkit\Security\SecurityConfiguration;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(SecurityConfiguration::class)]
#[CoversClass(InvalidSecurityConfigurationException::class)]
#[CoversClass(InvalidProviderSpecificationException::class)]
#[CoversClass(ConfiguredProvider::class)]
final class SecurityConfigurationTest extends TestCase
{
    #[Test]
    public function validManifestIsNormalizedWithoutExecutingOrInspectingProviders(): void
    {
        $first = $this->provider('z');
        $second = $this->provider('a');
        $config = SecurityConfiguration::fromJson(json_encode([
            'schema_version' => '1.0',
            'required' => ['z', 'a'],
            'providers' => [$first, $second],
        ], JSON_THROW_ON_ERROR));

        $this->assertSame(['a', 'z'], $config->required);
        $this->assertSame(['a', 'z'], array_keys($config->providers));
        $this->assertSame('a', $config->providers['a']->id);
        $this->assertSame('/not-installed/provider', $config->providers['a']->pin->path);
    }

    #[Group('fail-closed')]
    #[Test]
    public function rejectsUnknownFieldsDuplicateKeysAndMalformedDocuments(): void
    {
        $valid = $this->manifest([$this->provider('audit')]);
        foreach ([
            '{}', '[]', 'null', '{', str_repeat(' ', 65_537),
            str_replace('"schema_version":', '"schema_version":"1.0","schema_version":', $valid),
            str_replace('"schema_version":', '"schema_\u0076ersion":"1.0","schema_version":', $valid),
            str_replace('"id":', '"id":"other","id":', $valid),
            str_replace('"version":', '"extra":true,"version":', $valid),
            str_replace('"schema_version":', '"extra":true,"schema_version":', $valid),
        ] as $json) {
            $this->assertRejected($json);
        }
    }

    #[Group('fail-closed')]
    #[Test]
    public function rejectsUnknownAndDuplicateRequiredProviders(): void
    {
        $provider = $this->provider('audit');
        $this->assertRejected($this->manifest([$provider], []));
        $this->assertRejected($this->manifest([$provider], ['missing']));
        $this->assertRejected($this->manifest([$provider], ['audit', 'audit']));
        $this->assertRejected($this->manifest([$provider, $provider]));
    }

    #[Group('fail-closed')]
    #[Test]
    public function rejectsInvalidProviderValuesAndBudgets(): void
    {
        foreach ([
            ['path' => 'relative'], ['path' => '/a/../tool'], ['path' => '/a//tool'],
            ['path' => "/a/\n"], ['sha256' => 'bad'], ['id' => 'A'],
            ['version' => ''], ['timeout_ms' => 0], ['timeout_ms' => 300001],
            ['timeout_ms' => '100'], ['output_bytes' => 16777217],
            ['output_bytes' => 0], ['output_bytes' => true],
        ] as $override) {
            $this->assertRejected($this->manifest([array_replace($this->provider('audit'), $override)]));
        }
    }

    #[Test]
    #[DataProvider('invalidDocuments')]
    public function namesTheFirstCheckADocumentFails(string $json, string $message): void
    {
        try {
            SecurityConfiguration::fromJson($json);
            $this->fail('Invalid configuration was admitted.');
        } catch (InvalidArgumentException $exception) {
            $this->assertSame($message, $exception->getMessage());
        }
    }

    /** @return iterable<string, array{string, string}> */
    public static function invalidDocuments(): iterable
    {
        $provider = ['id' => 'audit', 'version' => '1.2.3', 'path' => '/opt/tool', 'sha256' => str_repeat('a', 64), 'timeout_ms' => 1000, 'output_bytes' => 1024];
        $document = static fn(array $providers, array $required = ['audit']): string => json_encode(['schema_version' => '1.0', 'required' => $required, 'providers' => $providers], JSON_THROW_ON_ERROR);
        $valid = $document([$provider]);

        yield 'over the size limit' => [str_repeat(' ', 65_537), 'Security configuration exceeds size limit.'];
        yield 'not JSON' => ['{', 'Invalid security configuration JSON.'];
        yield 'nested deeper than 16' => [str_repeat('[', 17) . str_repeat(']', 17), 'Invalid security configuration JSON.'];
        yield 'a list' => ['[]', 'Invalid security configuration envelope.'];
        yield 'an empty object' => ['{}', 'Invalid security configuration envelope.'];
        yield 'name given twice before the envelope is read' => ['{"a":1,"a":2}', 'Duplicate security configuration property.'];
        yield 'escaped name given twice' => [str_replace('"schema_version":', '"schema_version":"1.0","schema_version":', $valid), 'Duplicate security configuration property.'];
        yield 'name with an escaped quote given twice' => ['{"a\"b":1,"a\"b":2}', 'Duplicate security configuration property.'];
        yield 'provider field given twice' => [str_replace('"id":', '"id":"other","id":', $valid), 'Duplicate security configuration property.'];
        yield 'same names in two objects of a list' => ['[{"a":1},{"a":1}]', 'Invalid security configuration envelope.'];
        yield 'value that holds a colon' => ['{"a":"b:c","b":"a"}', 'Invalid security configuration envelope.'];
        yield 'another schema version' => [str_replace('"1.0"', '"2.0"', $valid), 'Invalid security configuration envelope.'];
        yield 'another top-level field' => [str_replace('"schema_version":', '"extra":true,"schema_version":', $valid), 'Invalid security configuration envelope.'];
        yield 'required as text' => [str_replace('"required":["audit"]', '"required":"audit"', $valid), 'Invalid provider or required-control list.'];
        yield 'no required provider' => [$document([$provider], []), 'Invalid provider or required-control list.'];
        yield 'providers as an object' => [str_replace('"providers":[', '"providers":{"first":', substr($valid, 0, -2)) . '}}', 'Invalid provider or required-control list.'];
        yield 'more than 64 providers' => [$document(array_fill(0, 65, $provider)), 'Invalid provider or required-control list.'];
        yield 'provider as text' => [$document(['audit']), 'Invalid provider fields.'];
        yield 'provider with another field' => [$document([['extra' => true] + $provider]), 'Invalid provider fields.'];
        yield 'provider without a field' => [$document([array_diff_key($provider, ['sha256' => true])]), 'Invalid provider fields.'];
        yield 'provider id' => [$document([['id' => 'A'] + $provider]), 'Invalid provider identifier, version or digest.'];
        yield 'relative path' => [$document([['path' => 'tool'] + $provider]), 'Invalid provider executable path.'];
        yield 'path through the parent' => [$document([['path' => '/a/../tool'] + $provider]), 'Invalid provider executable path.'];
        yield 'path through the current directory' => [$document([['path' => '/a/./tool'] + $provider]), 'Invalid provider executable path.'];
        yield 'path over 4096 bytes' => [$document([['path' => '/' . str_repeat('a', 4096)] + $provider]), 'Invalid provider executable path.'];
        yield 'timeout as text' => [$document([['timeout_ms' => '1000'] + $provider]), 'Invalid provider time or output limit.'];
        yield 'output budget of zero' => [$document([['output_bytes' => 0] + $provider]), 'Invalid provider time or output limit.'];
        yield 'provider listed twice' => [$document([$provider, $provider]), 'Duplicate provider identifier.'];
        yield 'invalid provider after a duplicate' => [$document([$provider, $provider, ['id' => 'A'] + $provider]), 'Duplicate provider identifier.'];
        yield 'invalid provider before an unknown required one' => [$document([['id' => 'A'] + $provider], ['missing']), 'Invalid provider identifier, version or digest.'];
        yield 'unknown required provider' => [$document([$provider], ['missing']), 'Unknown or duplicate required provider.'];
        yield 'required provider listed twice' => [$document([$provider], ['audit', 'audit']), 'Unknown or duplicate required provider.'];
        yield 'required provider as a number' => [$document([$provider], [1]), 'Unknown or duplicate required provider.'];
    }

    /** @return array{id: string, version: string, path: string, sha256: string, timeout_ms: int, output_bytes: int} */
    private function provider(string $id): array
    {
        return ['id' => $id, 'version' => '1.2.3', 'path' => '/not-installed/provider', 'sha256' => str_repeat('a', 64), 'timeout_ms' => 1000, 'output_bytes' => 1024];
    }

    /**
     * @param list<array<string, mixed>> $providers
     * @param list<string> $required
     */
    private function manifest(array $providers, array $required = ['audit']): string
    {
        return json_encode(['schema_version' => '1.0', 'required' => $required, 'providers' => $providers], JSON_THROW_ON_ERROR);
    }

    private function assertRejected(string $json): void
    {
        try {
            SecurityConfiguration::fromJson($json);
            $this->fail('Invalid configuration was admitted.');
        } catch (InvalidArgumentException $exception) {
            $this->assertInstanceOf(Configuration::class, $exception);
            if ($exception instanceof InvalidProviderSpecificationException) {
                $this->assertSame(9805, $exception->getCode());
            } else {
                $this->assertInstanceOf(InvalidSecurityConfigurationException::class, $exception);
                $this->assertSame(9800, $exception->getCode());
            }
            $this->assertNotSame('', $exception->getMessage());
        }
    }
}
