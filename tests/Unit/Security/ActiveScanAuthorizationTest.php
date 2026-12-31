<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Security;

use InvalidArgumentException;
use KaririCode\Devkit\Exception\InvalidActiveScanAuthorizationException;
use KaririCode\Devkit\Security\ActiveScanAuthorization;
use KaririCode\Devkit\Security\LoopbackTarget;
use KaririCode\Devkit\Security\TrustedPolicyLoader;
use KaririCode\Devkit\ValueObject\Sha256;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(ActiveScanAuthorization::class)]
#[CoversClass(InvalidActiveScanAuthorizationException::class)]
#[CoversClass(TrustedPolicyLoader::class)]
final class ActiveScanAuthorizationTest extends TestCase
{
    private const string ONE = '{"authorized_targets":["http://127.0.0.1:8080"],"schema_version":"1.0"}';

    #[Group('fail-closed')]
    #[Test]
    public function allowsTheTargetsItListsAndNoOther(): void
    {
        $authorization = ActiveScanAuthorization::fromJson('{"authorized_targets":["http://127.0.0.1:3000","http://127.0.0.1:8080"],"schema_version":"1.0"}');

        $this->assertSame(['http://127.0.0.1:3000', 'http://127.0.0.1:8080'], $authorization->targets);
        $this->assertTrue($authorization->allows($this->target('http://127.0.0.1:8080')));
        $this->assertTrue($authorization->allows($this->target('http://127.0.0.1:3000')));
        $this->assertFalse($authorization->allows($this->target('http://127.0.0.1:8081')));
        $this->assertFalse($authorization->allows($this->target('http://127.0.0.2:8080')));
    }

    #[Test]
    public function holdsUpToSixteenTargets(): void
    {
        $targets = array_map(static fn(int $port): string => 'http://127.0.0.1:' . $port, range(8001, 8016));
        $this->assertCount(16, ActiveScanAuthorization::fromJson($this->document($targets))->targets);

        $this->expectException(InvalidArgumentException::class);
        ActiveScanAuthorization::fromJson($this->document([...$targets, 'http://127.0.0.1:8017']));
    }

    #[Group('fail-closed')]
    #[Test]
    #[DataProvider('otherDocuments')]
    public function refusesADocumentThatIsNotTheCanonicalFormOfItsSchema(string $document, string $message): void
    {
        $this->expectException(InvalidActiveScanAuthorizationException::class);
        $this->expectExceptionCode(9803);
        $this->expectExceptionMessage($message);
        ActiveScanAuthorization::fromJson($document);
    }

    /** @return iterable<string, array{string, string}> */
    public static function otherDocuments(): iterable
    {
        $json = 'Invalid authorization JSON.';
        $document = 'Invalid authorization document.';
        $target = 'Invalid authorized target.';
        $canonical = 'Authorization document is not canonical.';

        yield 'empty' => ['', $json];
        yield 'not JSON' => ['authorized_targets: http://127.0.0.1:8080', $json];
        yield 'nested deeper than the schema' => ['{"authorized_targets":[[["http://127.0.0.1:8080"]]],"schema_version":"1.0"}', $json];
        yield 'a number' => ['5', $document];
        yield 'a list' => ['["http://127.0.0.1:8080"]', $document];
        yield 'no target' => ['{"authorized_targets":[],"schema_version":"1.0"}', $document];
        yield 'targets as one string' => ['{"authorized_targets":"http://127.0.0.1:8080","schema_version":"1.0"}', $document];
        yield 'targets by name' => ['{"authorized_targets":{"application":"http://127.0.0.1:8080"},"schema_version":"1.0"}', $document];
        yield 'target that is no string' => ['{"authorized_targets":[8080],"schema_version":"1.0"}', $target];
        yield 'target in a list' => ['{"authorized_targets":[["http://127.0.0.1:8080"]],"schema_version":"1.0"}', $target];
        yield 'another machine' => ['{"authorized_targets":["http://192.168.0.10:8080"],"schema_version":"1.0"}', $target];
        yield 'a name' => ['{"authorized_targets":["http://localhost:8080"],"schema_version":"1.0"}', $target];
        yield 'any port' => ['{"authorized_targets":["http://127.0.0.1:*"],"schema_version":"1.0"}', $target];
        yield 'target with a path' => ['{"authorized_targets":["http://127.0.0.1:8080/"],"schema_version":"1.0"}', $target];
        yield 'targets out of order' => ['{"authorized_targets":["http://127.0.0.1:8080","http://127.0.0.1:3000"],"schema_version":"1.0"}', $target];
        yield 'target listed twice' => ['{"authorized_targets":["http://127.0.0.1:8080","http://127.0.0.1:8080"],"schema_version":"1.0"}', $target];
        yield 'no schema version' => ['{"authorized_targets":["http://127.0.0.1:8080"]}', $document];
        yield 'another schema version' => ['{"authorized_targets":["http://127.0.0.1:8080"],"schema_version":"2.0"}', $document];
        yield 'schema version as a number' => ['{"authorized_targets":["http://127.0.0.1:8080"],"schema_version":1.0}', $document];
        yield 'schema version before a target' => ['{"authorized_targets":[8080],"schema_version":"2.0"}', $document];
        yield 'another property' => ['{"authorized_targets":["http://127.0.0.1:8080"],"note":"temporary","schema_version":"1.0"}', $canonical];
        yield 'properties in another order' => ['{"schema_version":"1.0","authorized_targets":["http://127.0.0.1:8080"]}', $canonical];
        yield 'property given twice' => ['{"authorized_targets":["http://127.0.0.1:9090"],"authorized_targets":["http://127.0.0.1:8080"],"schema_version":"1.0"}', $canonical];
        yield 'escaped slashes' => ['{"authorized_targets":["http:\/\/127.0.0.1:8080"],"schema_version":"1.0"}', $canonical];
        yield 'spaces' => ['{"authorized_targets": ["http://127.0.0.1:8080"], "schema_version": "1.0"}', $canonical];
        yield 'final line break' => [self::ONE . "\n", $canonical];
    }

    #[Group('fail-closed')]
    #[Test]
    public function isAdmittedOnlyUnderTheDigestOfItsBytes(): void
    {
        $this->assertSame(['http://127.0.0.1:8080'], TrustedPolicyLoader::authorization(self::ONE, Sha256::of(self::ONE))->targets);

        foreach ([Sha256::from(str_repeat('0', 64)), Sha256::of(self::ONE . ' '), Sha256::of('')] as $digest) {
            try {
                TrustedPolicyLoader::authorization(self::ONE, $digest);
                $this->fail('A document was admitted under another digest.');
            } catch (InvalidArgumentException $exception) {
                $this->assertSame('Owner document integrity check failed.', $exception->getMessage());
            }
        }
    }

    #[Group('fail-closed')]
    #[Test]
    public function isNotAdmittedOverTheSizeOfAnOwnerDocument(): void
    {
        $large = str_repeat(' ', 65_537);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Owner document integrity check failed.');
        TrustedPolicyLoader::authorization($large, Sha256::of($large));
    }

    /** The published schema describes the same documents, in the regular expression dialect of JSON Schema. */
    #[Test]
    public function isDescribedByThePublishedSchema(): void
    {
        $file = \dirname(__DIR__, 3) . '/docs/schema/active-scan-authorization-1.0.schema.json';
        $schema = json_decode((string) file_get_contents($file), true, 16, JSON_THROW_ON_ERROR);
        $this->assertIsArray($schema);
        $targets = $schema['properties']['authorized_targets'] ?? null;
        $this->assertIsArray($targets);

        $this->assertFalse($schema['additionalProperties']);
        $this->assertSame(['authorized_targets', 'schema_version'], $schema['required']);
        $this->assertSame('1.0', $schema['properties']['schema_version']['const'] ?? null);
        $this->assertSame(1, $targets['minItems']);
        $this->assertSame(16, $targets['maxItems']);
        $this->assertTrue($targets['uniqueItems']);

        $pattern = $targets['items']['pattern'] ?? null;
        $this->assertIsString($pattern);
        // A dollar sign of JSON Schema ends at the end of the text only, as PCRE does with the D modifier.
        foreach (LoopbackTargetTest::origins() as [$origin]) {
            $this->assertSame(1, preg_match('~' . $pattern . '~D', $origin), $origin);
        }
        foreach (LoopbackTargetTest::otherValues() as [$value]) {
            $this->assertSame(0, preg_match('~' . $pattern . '~D', $value), $value);
        }
    }

    private function target(string $origin): LoopbackTarget
    {
        return LoopbackTarget::fromOrigin($origin) ?? throw new InvalidArgumentException('Invalid test origin.');
    }

    /** @param list<string> $targets */
    private function document(array $targets): string
    {
        return json_encode(['authorized_targets' => $targets, 'schema_version' => '1.0'], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
    }
}
