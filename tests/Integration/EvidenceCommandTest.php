<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Integration;

use KaririCode\Devkit\Command\EvidenceCommand;
use KaririCode\Devkit\Tests\Integration\Support\KcodeTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;

#[CoversClass(EvidenceCommand::class)]
final class EvidenceCommandTest extends KcodeTestCase
{
    #[Test]
    public function helpAndUnknownOperationsDoNotProvisionTools(): void
    {
        $help = $this->kcode(['evidence', '--help']);
        $this->assertSame(0, $help['exitCode']);
        $this->assertStringContainsString('inventory', $help['stdout']);
        $this->assertStringContainsString('self-test', $help['stdout']);
        $this->assertSame(2, $this->kcode(['evidence', '../../untrusted.py'])['exitCode']);
        $this->assertSame(2, $this->kcode(['evidence', 'self-test', 'unexpected'])['exitCode']);
        $this->assertSame('', $this->composerCalls());
    }

    #[Test]
    public function dockerModeRequiresAnExplicitHostChoice(): void
    {
        $result = $this->kcode(['evidence', 'self-test', '--docker']);
        $this->assertSame(2, $result['exitCode']);
        $this->assertStringContainsString('--no-docker', $result['stderr']);
        $this->assertSame('', $this->dockerCalls());
    }
}
