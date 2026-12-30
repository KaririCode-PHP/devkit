<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Security;

use KaririCode\Devkit\Security\DocumentFile;
use KaririCode\Devkit\Security\DocumentWrite;
use KaririCode\Devkit\Security\Workspace;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(DocumentFile::class)]
final class DocumentFileTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        $this->directory = (string) Workspace::create('kcode-document-file-test-');
        $this->assertDirectoryExists($this->directory);
    }

    protected function tearDown(): void
    {
        Workspace::remove($this->directory);
    }

    #[Test]
    public function readsARegularFileOfAtMostTheLimit(): void
    {
        file_put_contents($this->directory . '/report.json', '{"passed": true}');

        $this->assertSame('{"passed": true}', DocumentFile::read($this->directory . '/report.json', 16));
        $this->assertNull(DocumentFile::read($this->directory . '/report.json', 15));
        $this->assertNull(DocumentFile::read($this->directory . '/missing.json', 16));
        $this->assertNull(DocumentFile::read($this->directory, 16));
    }

    #[Test]
    public function aDocumentFitsWhenDecodingItLeavesTheProcessWithinItsMemoryLimit(): void
    {
        $configured = \ini_get('memory_limit');

        try {
            ini_set('memory_limit', '-1');
            $unlimited = DocumentFile::fits(1_073_741_824, 12);
            // 32 MiB more than this process holds: decoding 1 MiB at twelve times its size fits, 4 MiB does not.
            ini_set('memory_limit', (string) (memory_get_usage(true) + 33_554_432));
            $small = DocumentFile::fits(1_048_576, 12);
            $large = DocumentFile::fits(4_194_304, 12);
        } finally {
            ini_set('memory_limit', $configured);
        }

        $this->assertTrue($unlimited);
        $this->assertTrue($small);
        $this->assertFalse($large);
    }

    #[Test]
    public function aReportGoesToAFileNameInADirectoryThatExists(): void
    {
        file_put_contents($this->directory . '/existing.json', '{}');
        mkdir($this->directory . '/reports');
        symlink($this->directory . '/existing.json', $this->directory . '/link.json');

        $this->assertTrue(DocumentFile::writable($this->directory . '/report.json'));
        $this->assertTrue(DocumentFile::writable($this->directory . '/existing.json'));
        $this->assertFalse(DocumentFile::writable($this->directory . '/reports'));
        $this->assertFalse(DocumentFile::writable($this->directory . '/link.json'));
        $this->assertFalse(DocumentFile::writable($this->directory . '/missing/report.json'));
    }

    #[Test]
    public function writingReplacesTheFileAndLeavesNoTemporaryFile(): void
    {
        file_put_contents($this->directory . '/report.json', 'old');

        $this->assertSame(DocumentWrite::Done, DocumentFile::write($this->directory . '/report.json', 'new'));
        $this->assertSame('new', file_get_contents($this->directory . '/report.json'));
        $this->assertSame(['report.json'], array_values(array_diff((array) scandir($this->directory), ['.', '..'])));
    }

    #[Test]
    public function aReportThatCannotBeWrittenLeavesNoTemporaryFile(): void
    {
        mkdir($this->directory . '/report.json');

        $this->assertSame(DocumentWrite::Failed, DocumentFile::write($this->directory . '/report.json', 'new'));
        $this->assertSame(DocumentWrite::Failed, DocumentFile::write($this->directory . '/missing/report.json', 'new'));
        $this->assertDirectoryExists($this->directory . '/report.json');
        $this->assertSame(['report.json'], array_values(array_diff((array) scandir($this->directory), ['.', '..'])));
    }
}
