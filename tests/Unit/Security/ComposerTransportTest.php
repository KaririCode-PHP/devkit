<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Security;

use InvalidArgumentException;
use KaririCode\Devkit\Exception\InvalidSecurityConfigurationException;
use KaririCode\Devkit\Exception\InvalidSecurityExecutionPlanException;
use KaririCode\Devkit\Security\ComposerTransport;
use KaririCode\Devkit\Security\EvidenceContext;
use KaririCode\Devkit\Security\EvidenceContextRecord;
use KaririCode\Devkit\Security\ExecutionPlan;
use KaririCode\Devkit\Security\RunId;
use KaririCode\Devkit\Security\ScannedSource;
use KaririCode\Devkit\Security\SecurityConfiguration;
use KaririCode\Devkit\Security\SecurityConfigurationRecord;
use KaririCode\Devkit\Security\SecurityEvidence;
use KaririCode\Devkit\Security\SecurityOrchestrator;
use KaririCode\Devkit\Security\SecurityPolicy;
use KaririCode\Devkit\Security\SecurityPolicyReader;
use KaririCode\Devkit\Security\Severity;
use KaririCode\Devkit\Security\TrustedPolicyLoader;
use KaririCode\Devkit\ValueObject\GitRevision;
use KaririCode\Devkit\ValueObject\Sha256;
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
#[CoversClass(EvidenceContextRecord::class)]
#[CoversClass(SecurityConfigurationRecord::class)]
#[CoversClass(InvalidSecurityConfigurationException::class)]
#[CoversClass(InvalidSecurityExecutionPlanException::class)]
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
        $transport = TrustedPolicyLoader::configuration($document, Sha256::of($document))->composerTransport;
        self::assertInstanceOf(ComposerTransport::class, $transport);
        self::assertNull($transport->endpoint);
        self::assertSame([], $transport->environment());
    }

    #[Test]
    #[DataProvider('validEndpoints')]
    public function acceptsCanonicalEndpoints(string $endpoint): void
    {
        $document = self::document(['mode' => 'proxy', 'endpoint' => $endpoint]);
        $transport = TrustedPolicyLoader::configuration($document, Sha256::of($document))->composerTransport;
        self::assertInstanceOf(ComposerTransport::class, $transport);
        self::assertSame($endpoint, $transport->endpoint);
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

    /** @param array<string, mixed> $transport */
    #[Test]
    #[DataProvider('recordedTransports')]
    public function theDigestOfAConfigurationWithATransportStaysTheSame(array $transport, string $digest): void
    {
        $configuration = SecurityConfiguration::fromJson(self::document($transport));
        $context = new EvidenceContext($configuration, new SecurityPolicy(Severity::High), new ScannedSource(GitRevision::from(str_repeat('a', 40)), Sha256::from(str_repeat('b', 64)), false), RunId::random());

        self::assertSame($digest, EvidenceContextRecord::fields($context)['configuration_sha256']);
    }

    /** @return iterable<string, array{array<string, mixed>, string}> Recorded with DevKit 1.16.0 */
    public static function recordedTransports(): iterable
    {
        yield 'direct' => [['mode' => 'direct'], 'd983c105b46075801dadea5946685e6e7ef1b872709210f42543f8969073b17c'];
        yield 'proxy by name' => [['mode' => 'proxy', 'endpoint' => 'https://proxy.example.invalid:443'], '8d7bb232d3062250c153a33130bc749465181c4d9b59856bf49575b4a7a37211'];
        yield 'proxy by address' => [['mode' => 'proxy', 'endpoint' => 'https://[2001:db8::1]:1'], '0bc50ba73efed9351f4c1b129ac5dcc1070210df9e4bceec2ce22455064617e7'];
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
        TrustedPolicyLoader::configuration(self::document(['mode' => 'direct']), Sha256::from(str_repeat('0', 64)));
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
        $source = new ScannedSource(GitRevision::from(str_repeat('a', 40)), Sha256::from(str_repeat('b', 64)), false);
        $direct = SecurityConfiguration::fromJson(self::document(['mode' => 'direct']));
        $proxy = SecurityConfiguration::fromJson(self::document(['mode' => 'proxy', 'endpoint' => 'https://proxy.example.invalid:443']));
        $run = RunId::random();
        $context = new EvidenceContext($direct, $policy, $source, $run);
        $other = new EvidenceContext($proxy, $policy, $source, $run);
        self::assertNotSame(SecurityEvidence::scope($context)->digits, SecurityEvidence::scope($other)->digits);
        $changed = SecurityConfiguration::fromJson(self::document(['mode' => 'proxy', 'endpoint' => 'https://proxy.example.invalid:444']));
        self::assertNotSame(SecurityEvidence::scope($other)->digits, SecurityEvidence::scope(new EvidenceContext($changed, $policy, $source, $run))->digits);
        $bytes = SecurityEvidence::create($context, []);
        $this->expectException(InvalidArgumentException::class);
        SecurityEvidence::verify($bytes, Sha256::of($bytes), $other);
    }

    #[Group('fail-closed')]
    #[Test]
    #[DataProvider('forbiddenEnvironment')]
    public function rejectsUnauthorizedExecutionEnvironment(string $name): void
    {
        $config = SecurityConfiguration::fromJson(self::document(['mode' => 'direct']));
        $policy = SecurityPolicyReader::read(['schema_version' => '1.0', 'minimum_blocking_severity' => 'high']);
        $source = new ScannedSource(GitRevision::from(str_repeat('a', 40)), Sha256::from(str_repeat('b', 64)), false);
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
