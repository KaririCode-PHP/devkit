<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Mcp;

use KaririCode\Devkit\Core\ProcessExecutor;
use KaririCode\Devkit\Mcp\CommandLauncher;
use KaririCode\Devkit\Security\Workspace;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(CommandLauncher::class)]
final class CommandLauncherTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        $directory = Workspace::create('kcode-launcher-');
        self::assertNotNull($directory);
        $this->directory = $directory;
        file_put_contents($directory . '/launcher.php', '<?php echo getcwd(), "\n", json_encode(array_slice($argv, 1)); exit(3);');
    }

    protected function tearDown(): void
    {
        Workspace::remove($this->directory);
    }

    #[Test]
    public function runsTheLauncherWithTheModeAndTheCommandInTheProject(): void
    {
        $commands = new CommandLauncher(new ProcessExecutor($this->directory), $this->directory . '/launcher.php', ['--no-docker']);

        $result = $commands->run(['test', '--json', '--filter=a b']);

        self::assertSame($this->directory . "\n" . '["--no-docker","test","--json","--filter=a b"]', $result->stdout);
        self::assertSame(3, $result->exitCode);
        self::assertFalse($result->success);
    }
}
