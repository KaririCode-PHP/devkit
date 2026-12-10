<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Core;

use KaririCode\Devkit\Core\StartupTrust;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(StartupTrust::class)]
final class StartupTrustTest extends TestCase
{
    #[Test]
    public function anUntrustedFlagAfterTheEndOfTheOptionsBelongsToTheCommand(): void
    {
        // Before `--` the flag would refuse the command with status 2; after it, the launcher goes on.
        $this->assertNull(StartupTrust::intercept(['kcode', 'run', 'phpunit', '--', '--untrusted'], false));
        $this->assertNull(StartupTrust::intercept(['kcode', 'security:doctor', '--', '--untrusted'], '0'));
    }
}
