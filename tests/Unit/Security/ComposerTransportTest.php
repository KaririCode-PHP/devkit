<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Security;

use InvalidArgumentException;
use KaririCode\Devkit\Security\ComposerTransport;
use KaririCode\Devkit\Security\EvidenceContext;
use KaririCode\Devkit\Security\ExecutionPlan;
use KaririCode\Devkit\Security\ScannedSource;
use KaririCode\Devkit\Security\SecurityConfiguration;
use KaririCode\Devkit\Security\SecurityEvidence;
use KaririCode\Devkit\Security\SecurityOrchestrator;
use KaririCode\Devkit\Security\SecurityPolicyReader;
use KaririCode\Devkit\Security\TrustedPolicyLoader;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(ComposerTransport::class)]
#[CoversClass(SecurityConfiguration::class)]
#[CoversClass(SecurityEvidence::class)]
#[CoversClass(SecurityOrchestrator::class)]
#[CoversClass(TrustedPolicyLoader::class)]
final class ComposerTransportTest extends TestCase
{
    /** @param array<string, mixed> $transport */
    private static function document(array $transport): string
    {
        return json_encode([
            'schema_version' => '1.1', 'required' => ['composer-audit'],
            'providers' => [[
                'id' => 'composer-audit', 'version' => '2.11.3', 'path' => '/opt/composer',
                'sha256' => str_repeat('a', 64), 'timeout_ms' => 1000, 'output_bytes' => 1024,
            ]],
            'composer_transport' => $transport,
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
    }

    #[Test]
    public function directModeDoesNotSupplyProxyVariables(): void
    {
        $document = self::document(['mode' => 'direct']);
        $transport = TrustedPolicyLoader::configuration($document, hash('sha256', $document))->composerTransport;
        self::assertInstanceOf(ComposerTransport::class, $transport);
        self::assertSame(['mode' => 'direct'], $transport->canonicalRecord());
        self::assertSame([], $transport->environment());
    }

    #[Test]
    #[DataProvider('validEndpoints')]
    public function acceptsCanonicalEndpoints(string $endpoint): void
    {
        $document = self::document(['mode' => 'proxy', 'endpoint' => $endpoint]);
        $transport = TrustedPolicyLoader::configuration($document, hash('sha256', $document))->composerTransport;
        self::assertInstanceOf(ComposerTransport::class, $transport);
        self::assertSame(['mode' => 'proxy', 'endpoint' => $endpoint], $transport->canonicalRecord());
        self::assertSame(['http_proxy' => $endpoint, 'https_proxy' => $endpoint], $transport->environment());
    }

    /** @return iterable<array{string}> */
    public static function validEndpoints(): iterable
    {
        yield ['https://proxy.example.invalid:443'];
        yield ['http://192.0.2.1:65535'];
        yield ['https://[2001:db8::1]:1'];
    }

    #[Group('fail-closed')]
    #[Test]
    #[DataProvider('invalidTransport')]
    public function rejectsInvalidDeclarations(array $transport): void
    {
        $this->expectException(InvalidArgumentException::class);
        SecurityConfiguration::fromJson(self::document($transport));
    }

    /** @return iterable<array{array<string, mixed>}> */
    public static function invalidTransport(): iterable
    {
        yield [['mode' => 'direct', 'endpoint' => null]];
        yield [['mode' => 'proxy']];
        yield [['mode' => 'automatic']];
        yield [['mode' => 'proxy', 'endpoint' => 'https://proxy.example.invalid:443', 'extra' => true]];
        foreach ([
            'https://proxy.example.invalid', 'https://proxy.example.invalid:0', 'https://proxy.example.invalid:65536',
            'https://proxy.example.invalid:0443', 'https://proxy.example.invalid:443/', 'https://proxy.example.invalid:443?query',
            'https://proxy.example.invalid:443#fragment', 'https://user@proxy.example.invalid:443', 'https://proxy%2eexample.invalid:443',
            'HTTPS://proxy.example.invalid:443', 'https://Proxy.example.invalid:443', 'https://proxy..example.invalid:443',
            'https://-proxy.example.invalid:443', 'https://proxy-.example.invalid:443', 'https://127.1:443',
            'https://0177.0.0.1:443', 'https://0x7f000001:443', 'https://[2001:0db8::1]:443', 'https://[:::]:443',
            "https://proxy.example.invalid:443\n", 'https://' . str_repeat('a', 64) . '.invalid:443',
            'https://' . str_repeat('a.', 127) . 'invalid:443', 'https://' . str_repeat('a.', 160) . 'invalid:443',
        ] as $endpoint) {
            yield [['mode' => 'proxy', 'endpoint' => $endpoint]];
        }
    }

    #[Group('fail-closed')]
    #[Test]
    public function rejectsNonObjectTransport(): void
    {
        $this->expectException(InvalidArgumentException::class);
        SecurityConfiguration::fromJson(str_replace('{"mode":"direct"}', '[]', self::document(['mode' => 'direct'])));
    }

    #[Group('fail-closed')]
    #[Test]
    public function rejectsOwnerDigestMismatchBeforeAdmittingTransport(): void
    {
        $this->expectException(InvalidArgumentException::class);
        TrustedPolicyLoader::configuration(self::document(['mode' => 'direct']), str_repeat('0', 64));
    }

    #[Group('fail-closed')]
    #[Test]
    public function rejectsTransportInTheLegacyEnvelopeAndDuplicateTransportKeys(): void
    {
        $valid = self::document(['mode' => 'direct']);
        foreach ([str_replace('"1.1"', '"1.0"', $valid), str_replace('"mode":"direct"', '"mode":"direct","mode":"proxy"', $valid)] as $document) {
            try {
                SecurityConfiguration::fromJson($document);
                self::fail('A malformed envelope was admitted.');
            } catch (InvalidArgumentException) {
                self::assertTrue(true);
            }
        }
    }

    #[Group('fail-closed')]
    #[Test]
    public function scopeBindsTransportAndRejectsEvidenceFromAnotherEndpoint(): void
    {
        $policy = SecurityPolicyReader::read(['schema_version' => '1.0', 'minimum_blocking_severity' => 'high']);
        $source = new ScannedSource(str_repeat('a', 40), str_repeat('b', 64), false);
        $direct = SecurityConfiguration::fromJson(self::document(['mode' => 'direct']));
        $proxy = SecurityConfiguration::fromJson(self::document(['mode' => 'proxy', 'endpoint' => 'https://proxy.example.invalid:443']));
        $context = new EvidenceContext($direct, $policy, $source, str_repeat('c', 32));
        $other = new EvidenceContext($proxy, $policy, $source, str_repeat('c', 32));
        self::assertNotSame(SecurityEvidence::scope($context), SecurityEvidence::scope($other));
        $changed = SecurityConfiguration::fromJson(self::document(['mode' => 'proxy', 'endpoint' => 'https://proxy.example.invalid:444']));
        self::assertNotSame(SecurityEvidence::scope($other), SecurityEvidence::scope(new EvidenceContext($changed, $policy, $source, str_repeat('c', 32))));
        $bytes = SecurityEvidence::create($context, []);
        $this->expectException(InvalidArgumentException::class);
        SecurityEvidence::verify($bytes, hash('sha256', $bytes), $other);
    }

    #[Group('fail-closed')]
    #[Test]
    #[DataProvider('forbiddenEnvironment')]
    public function rejectsUnauthorizedExecutionEnvironment(string $name): void
    {
        $config = SecurityConfiguration::fromJson(self::document(['mode' => 'direct']));
        $policy = SecurityPolicyReader::read(['schema_version' => '1.0', 'minimum_blocking_severity' => 'high']);
        $source = new ScannedSource(str_repeat('a', 40), str_repeat('b', 64), false);
        $this->expectException(InvalidArgumentException::class);
        new SecurityOrchestrator()->run($config, $policy, $source, new ExecutionPlan(__DIR__, [], [$name => 'canary']));
    }

    /** @return iterable<array{string}> */
    public static function forbiddenEnvironment(): iterable
    {
        foreach (['http_proxy', 'https_proxy', 'HTTP_PROXY', 'HTTPS_PROXY', 'NO_PROXY', 'COMPOSER_AUTH', 'CURL_CA_BUNDLE', 'SSL_CERT_FILE', 'OTHER'] as $name) {
            yield [$name];
        }
    }
}
