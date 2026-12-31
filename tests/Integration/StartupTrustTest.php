<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Integration;

use KaririCode\Devkit\Core\StartupTrust;
use KaririCode\Devkit\Tests\Integration\Support\KcodeTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;

#[CoversClass(StartupTrust::class)]
final class StartupTrustTest extends KcodeTestCase
{
    #[Group('fail-closed')]
    #[Test]
    public function untrustedModeRefusesProjectCommandsBeforeConfigurationAndProvisioning(): void
    {
        $this->plantConfigurationSentinel();

        foreach (['init', 'quality', 'security', 'secret:scan', 'docs:discover', 'exec', '--help', '--version'] as $command) {
            $result = $this->kcode(['--untrusted', $command], $this->projectRoot . '/src');
            $this->assertSame(2, $result['exitCode'], $result['stdout'] . $result['stderr']);
            $this->assertStringContainsString('Untrusted mode refuses project commands', $result['stderr']);
        }

        $this->assertNoProjectExecution();
    }

    #[Test]
    public function environmentRefusesCommandsEvenWithDockerFlagsAndRejectsInvalidValues(): void
    {
        $this->plantConfigurationSentinel();

        $result = $this->kcode(['--docker', 'quality'], environment: ['KCODE_UNTRUSTED' => '1']);
        $this->assertSame(2, $result['exitCode']);

        $result = $this->kcode(['quality'], environment: ['KCODE_UNTRUSTED' => 'typo']);
        $this->assertSame(2, $result['exitCode']);
        $this->assertStringContainsString('Invalid KCODE_UNTRUSTED', $result['stderr']);

        $this->assertNoProjectExecution();
    }

    #[Test]
    public function doctorReportsNoChecksWithoutLoadingConfiguration(): void
    {
        $this->plantConfigurationSentinel();

        $result = $this->kcode(['security:doctor', '--untrusted']);
        $this->assertSame(0, $result['exitCode']);
        $this->assertStringContainsString('Trust mode: untrusted', $result['stdout']);
        $this->assertStringContainsString('Security checks: not performed', $result['stdout']);

        $result = $this->kcode(['security:doctor']);
        $this->assertSame(0, $result['exitCode']);
        $this->assertStringContainsString('Trust mode: legacy-trusted', $result['stdout']);

        $result = $this->kcode(['--untrusted', 'security:doctor', '--docker']);
        $this->assertSame(2, $result['exitCode']);
        $this->assertNoProjectExecution();
    }

    #[Test]
    public function doctorHasNothingToSayAboutAReaderThatIsGone(): void
    {
        $result = $this->kcode(['security:doctor'], environment: $this->withNoticesOnStandardError(), isRead: false);

        $this->assertSame([0, ''], [$result['exitCode'], $result['stderr']]);
    }

    #[Test]
    public function trustedLegacyModeRetainsConfigurationExecution(): void
    {
        $this->plantConfigurationSentinel();

        $result = $this->kcode(['--version'], environment: ['KCODE_UNTRUSTED' => '0']);
        $this->assertSame(0, $result['exitCode'], $result['stderr']);
        $this->assertFileExists($this->projectRoot . '/executed');
    }

    private function plantConfigurationSentinel(): void
    {
        file_put_contents(
            $this->projectRoot . '/devkit.php',
            '<?php file_put_contents(__DIR__ . "/executed", "yes"); return [];',
        );
    }

    private function assertNoProjectExecution(): void
    {
        $this->assertFileDoesNotExist($this->projectRoot . '/executed');
        $this->assertDirectoryDoesNotExist($this->projectRoot . '/.kcode');
        $this->assertSame('', $this->composerCalls());
        $this->assertSame('', $this->dockerCalls());
    }
}
