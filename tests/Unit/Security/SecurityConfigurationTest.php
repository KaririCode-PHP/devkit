<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Security;

use InvalidArgumentException;
use KaririCode\Devkit\Security\SecurityConfiguration;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(SecurityConfiguration::class)]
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
        $this->assertSame('/not-installed/provider', $config->providers['a']['path']);
    }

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

    #[Test]
    public function rejectsUnknownAndDuplicateRequiredProviders(): void
    {
        $provider = $this->provider('audit');
        $this->assertRejected($this->manifest([$provider], []));
        $this->assertRejected($this->manifest([$provider], ['missing']));
        $this->assertRejected($this->manifest([$provider], ['audit', 'audit']));
        $this->assertRejected($this->manifest([$provider, $provider]));
    }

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
            $this->assertNotSame('', $exception->getMessage());
        }
    }
}
