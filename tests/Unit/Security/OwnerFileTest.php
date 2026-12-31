<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Security;

use KaririCode\Devkit\Security\ActiveScanAuthorization;
use KaririCode\Devkit\Security\OwnerFile;
use KaririCode\Devkit\Security\SecurityConfiguration;
use KaririCode\Devkit\Security\SecurityPolicy;
use KaririCode\Devkit\Security\Severity;
use KaririCode\Devkit\Security\TrustedPolicyLoader;
use KaririCode\Devkit\Security\Workspace;
use KaririCode\Devkit\ValueObject\Sha256;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(OwnerFile::class)]
final class OwnerFileTest extends TestCase
{
    private const string CONFIGURATION = '{"schema_version":"1.0","required":["audit"],"providers":[{"id":"audit","version":"1.0","path":"/opt/audit","sha256":"aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa","timeout_ms":1000,"output_bytes":1024}]}';
    private const string POLICY = '{"minimum_blocking_severity":"high","schema_version":"1.0"}';
    private const string AUTHORIZATION = '{"authorized_targets":["http://127.0.0.1:8080"],"schema_version":"1.0"}';

    private string $directory;

    protected function setUp(): void
    {
        $this->directory = Workspace::create('kcode-owner-') ?? self::fail('No workspace.');
    }

    protected function tearDown(): void
    {
        Workspace::remove($this->directory);
    }

    #[Test]
    public function readsEachDocumentTheOwnerGives(): void
    {
        $this->assertSame(['audit'], $this->file(self::CONFIGURATION)->configuration()?->required);
        $this->assertSame(Severity::High, $this->file(self::POLICY)->policy()?->minimumBlockingSeverity);
        $this->assertSame(['http://127.0.0.1:8080'], $this->file(self::AUTHORIZATION)->authorization()?->targets);
    }

    #[Group('fail-closed')]
    #[Test]
    #[DataProvider('refusedDocuments')]
    public function givesNothingForAFileThatIsNotAdmitted(string $written, string $expected): void
    {
        $this->assertAdmitsNothing($this->file($written, Sha256::of($expected)));
    }

    /** @return iterable<string, array{string, string}> The bytes in the file, and the ones its digest was taken from */
    public static function refusedDocuments(): iterable
    {
        yield 'bytes the digest does not name' => [self::POLICY . "\n", self::POLICY];
        yield 'no document' => ['{', '{'];
        yield 'another document' => ['{"schema_version":"1.0"}', '{"schema_version":"1.0"}'];
        $large = str_repeat(' ', TrustedPolicyLoader::MAX_BYTES) . self::POLICY;
        yield 'more bytes than an owner document has' => [$large, $large];
    }

    #[Group('fail-closed')]
    #[Test]
    public function givesNothingForAFileThatCannotBeRead(): void
    {
        $this->assertAdmitsNothing(new OwnerFile($this->directory . '/missing.json', Sha256::of(self::POLICY)));
        $this->assertAdmitsNothing(new OwnerFile($this->directory, Sha256::of('')));
    }

    private function assertAdmitsNothing(OwnerFile $file): void
    {
        $this->assertNotInstanceOf(SecurityConfiguration::class, $file->configuration());
        $this->assertNotInstanceOf(SecurityPolicy::class, $file->policy());
        $this->assertNotInstanceOf(ActiveScanAuthorization::class, $file->authorization());
    }

    private function file(string $bytes, ?Sha256 $digest = null): OwnerFile
    {
        $path = $this->directory . '/document.json';
        file_put_contents($path, $bytes);

        return new OwnerFile($path, $digest ?? Sha256::of($bytes));
    }
}
