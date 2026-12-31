<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Security;

use KaririCode\Devkit\Security\BoundedResult;
use KaririCode\Devkit\Security\ExecutableAdmission;
use KaririCode\Devkit\Security\ExecutableVerifier;
use KaririCode\Devkit\Security\ExecutionBudget;
use KaririCode\Devkit\Security\ExecutionOutcome;
use KaririCode\Devkit\Security\PinnedProviderExecutor;
use KaririCode\Devkit\Security\ProviderPin;
use KaririCode\Devkit\ValueObject\Sha256;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(ExecutableAdmission::class)]
#[CoversClass(ExecutableVerifier::class)]
#[CoversClass(PinnedProviderExecutor::class)]
#[CoversClass(ProviderPin::class)]
final class PinnedProviderExecutorTest extends TestCase
{
    private ?string $directory = null;
    private string $path;
    private string $digest;

    protected function setUp(): void
    {
        if ('Linux' !== PHP_OS_FAMILY) {
            $this->markTestSkipped('Executable admission currently supports Linux only.');
        }

        $directory = sys_get_temp_dir() . '/kcode-pin-' . bin2hex(random_bytes(16));
        $this->assertTrue(mkdir($directory, 0o700));
        $this->directory = (string) realpath($directory);
        $this->path = $this->directory . '/tool';
        file_put_contents($this->path, "#!/bin/sh\nprintf '%s' \"\$1\"\n: > \"\$2\"\nexit 7\n");
        chmod($this->path, 0o700);
        $this->digest = (string) hash_file('sha256', $this->path);
    }

    protected function tearDown(): void
    {
        if (null !== $this->directory) {
            foreach (['tool', 'link', 'ran'] as $file) {
                $path = $this->directory . '/' . $file;
                if (is_file($path) || is_link($path)) {
                    unlink($path);
                }
            }
            rmdir($this->directory);
        }
    }

    #[Test]
    public function admitsOnlyMatchingCanonicalExecutable(): void
    {
        $verifier = new ExecutableVerifier();
        $this->assertSame(ExecutableAdmission::Verified, $verifier->verify($this->path, Sha256::from($this->digest)));
        $this->assertSame(ExecutableAdmission::DigestMismatch, $verifier->verify($this->path, Sha256::from(str_repeat('0', 64))));
        $this->assertSame(ExecutableAdmission::InvalidPin, $verifier->verify('tool', Sha256::from($this->digest)));
        $this->assertSame(ExecutableAdmission::Missing, $verifier->verify($this->directory . '/absent', Sha256::from($this->digest)));
        $this->assertTrue(symlink($this->path, $this->directory . '/link'));
        $this->assertSame(ExecutableAdmission::UnsafePath, $verifier->verify($this->directory . '/link', Sha256::from($this->digest)));
        $this->assertSame(ExecutableAdmission::UnsafePath, $verifier->verify($this->directory . '/./tool', Sha256::from($this->digest)));
    }

    #[Group('fail-closed')]
    #[Test]
    public function rejectsUnsafeFileModesAndNonRegularFiles(): void
    {
        $verifier = new ExecutableVerifier();
        foreach ([0o770, 0o702, 0o600, 0o4700] as $mode) {
            chmod($this->path, $mode);
            $this->assertSame(ExecutableAdmission::UnsafeMode, $verifier->verify($this->path, Sha256::from($this->digest)));
        }

        $this->assertSame(ExecutableAdmission::UnsafeMode, $verifier->verify((string) $this->directory, Sha256::from($this->digest)));
    }

    #[Group('fail-closed')]
    #[Test]
    public function rejectsAnEmptyFileAndAPathWithANulByte(): void
    {
        $verifier = new ExecutableVerifier();
        $this->assertSame(ExecutableAdmission::InvalidPin, $verifier->verify($this->path . "\0", Sha256::from($this->digest)));

        file_put_contents($this->path, '');
        $this->assertSame(ExecutableAdmission::UnsafeMode, $verifier->verify($this->path, Sha256::of('')));
    }

    #[Group('fail-closed')]
    #[Test]
    public function reportsAnExecutableItCannotRead(): void
    {
        chmod($this->path, 0o100);
        clearstatcache(true);
        if (is_readable($this->path)) {
            $this->markTestSkipped('The file stays readable to this user, as it does to root.');
        }

        $this->assertSame(ExecutableAdmission::Unreadable, new ExecutableVerifier()->verify($this->path, Sha256::from($this->digest)));
    }

    #[Group('fail-closed')]
    #[Test]
    public function denialNeverRunsTheProviderAndTamperingInvalidatesAdmission(): void
    {
        $executor = new PinnedProviderExecutor();
        $directory = (string) $this->directory;
        $marker = $directory . '/ran';
        $result = $executor->execute(new ProviderPin($this->path, Sha256::from(str_repeat('0', 64)), new ExecutionBudget(1000, 1024)), ['hello', $marker], $directory, []);
        $this->assertSame(ExecutableAdmission::DigestMismatch, $result);
        $this->assertFileDoesNotExist($marker);

        $result = $executor->execute(new ProviderPin($this->path, Sha256::from($this->digest), new ExecutionBudget(1000, 1024)), ['hello', $marker], $directory, []);
        $this->assertInstanceOf(BoundedResult::class, $result);
        $this->assertSame(ExecutionOutcome::Completed, $result->outcome);
        $this->assertSame(7, $result->exitCode);
        $this->assertSame('hello', $result->stdout);
        $this->assertFileExists($marker);

        unlink($marker);
        file_put_contents($this->path, "\n# changed\n", FILE_APPEND);
        $result = $executor->execute(new ProviderPin($this->path, Sha256::from($this->digest), new ExecutionBudget(1000, 1024)), ['hello', $marker], $directory, []);
        $this->assertSame(ExecutableAdmission::DigestMismatch, $result);
        $this->assertFileDoesNotExist($marker);
    }
}
