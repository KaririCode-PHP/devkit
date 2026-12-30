<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Integration;

use KaririCode\Devkit\Command\DocumentationCommand;
use KaririCode\Devkit\Core\DocumentationInventory;
use KaririCode\Devkit\Documentation\SourceFolder;
use KaririCode\Devkit\Exception\InvalidDocumentationCommandArgumentsException;
use KaririCode\Devkit\Tests\Integration\Support\KcodeTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;

#[CoversClass(DocumentationCommand::class)]
#[CoversClass(DocumentationInventory::class)]
#[CoversClass(InvalidDocumentationCommandArgumentsException::class)]
#[CoversClass(SourceFolder::class)]
final class DocumentationCommandTest extends KcodeTestCase
{
    #[Test]
    public function inventoryIsDeterministicAndClassifiesExistingSourceConventions(): void
    {
        mkdir($this->projectRoot . '/docs/ADR', 0o700, true);
        mkdir($this->projectRoot . '/docs/spec', 0o700, true);
        file_put_contents($this->projectRoot . '/README.md', "# Demo\n");
        file_put_contents($this->projectRoot . '/LICENSE', 'MIT');
        file_put_contents($this->projectRoot . '/docs/ADR/ADR-001.md', '# Decision');
        file_put_contents($this->projectRoot . '/docs/spec/SPEC-001.md', '# Specification');
        file_put_contents($this->projectRoot . '/src/Example.php', '<?php throw new \RuntimeException("Never execute");');

        $result = $this->kcode(['docs:discover'], $this->projectRoot . '/src');
        $this->assertSame(0, $result['exitCode'], $result['stderr']);
        $this->assertSame($result['stdout'], $this->kcode(['docs:discover'])['stdout']);
        $report = json_decode($result['stdout'], true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame('kariricode/demo', $report['package']['name']);
        $sources = array_column($report['sources'], null, 'path');
        $this->assertSame('decision', $sources['docs/ADR/ADR-001.md']['role']);
        $this->assertSame('specification', $sources['docs/spec/SPEC-001.md']['role']);
        $this->assertSame(hash('sha256', "# Demo\n"), $sources['README.md']['sha256']);
        $this->assertSame('implementation', $sources['src/Example.php']['role']);
        $this->assertSame([], $report['issues']);
        $this->assertSame(0, $this->kcode(['docs:verify'])['exitCode']);
    }

    #[Test]
    public function structuralGateFailsWithoutRequiredDocuments(): void
    {
        $result = $this->kcode(['docs:verify']);
        $this->assertSame(1, $result['exitCode']);
        $this->assertStringContainsString('Missing required source: README.md', $result['stdout']);
        $this->assertSame(0, $this->kcode(['docs:discover'])['exitCode']);
        $this->assertSame(1, $this->kcode(['docs:verify', '--unknown'])['exitCode']);
    }

    #[Test]
    public function inventoryRejectsSymbolicLinks(): void
    {
        if (! \function_exists('symlink') || ! @symlink($this->projectRoot . '/composer.json', $this->projectRoot . '/README.md')) {
            $this->markTestSkipped('Symbolic links are unavailable.');
        }

        $result = $this->kcode(['docs:discover']);
        $this->assertSame(1, $result['exitCode']);
        $this->assertSame('✗ Documentation source cannot be a symbolic link: ' . $this->projectRoot . "/README.md\n", $result['stderr']);
    }

    #[Test]
    public function namesTheSourceThatItCannotRead(): void
    {
        if (0 === posix_getuid()) {
            $this->markTestSkipped('The superuser reads every file.');
        }
        file_put_contents($this->projectRoot . '/README.md', "# Example\n");
        chmod($this->projectRoot . '/README.md', 0o000);

        foreach (['docs:discover', 'docs:lint', 'docs:extract'] as $command) {
            $result = $this->kcode([$command]);

            $this->assertSame(1, $result['exitCode'], $command);
            $this->assertSame('', $result['stdout'], $command);
            $this->assertSame("✗ Cannot hash documentation source: README.md\n", $result['stderr'], $command);
        }
    }

    #[Test]
    public function doesNotNameASourceThatATerminalCannotShow(): void
    {
        mkdir($this->projectRoot . '/docs');
        if (! \function_exists('symlink') || ! @symlink($this->projectRoot . '/composer.json', $this->projectRoot . "/docs/a\e[2Jb.md")) {
            $this->markTestSkipped('Symbolic links are unavailable.');
        }

        $result = $this->kcode(['docs:discover']);

        $this->assertSame(1, $result['exitCode']);
        $this->assertSame("✗ Documentation source cannot be a symbolic link.\n", $result['stderr']);
    }

    #[Test]
    public function eachCommandPrintsItsUsageAndPurpose(): void
    {
        $helps = [
            'docs:discover' => "Usage: kcode docs:discover\n\nInventory documentation sources with SHA-256 hashes (host, JSON)\n",
            'docs:verify' => "Usage: kcode docs:verify\n\nCheck minimum documentation source structure (host, JSON)\n",
        ];

        foreach ($helps as $command => $help) {
            $result = $this->kcode([$command, '--help']);

            $this->assertSame(0, $result['exitCode'], $result['stderr']);
            $this->assertSame($help, $result['stdout'], $command);
        }
    }
}
