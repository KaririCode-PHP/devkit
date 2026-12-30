<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Core;

use KaririCode\Devkit\Core\DocumentationExamples;
use KaririCode\Devkit\Core\MarkdownFences;
use KaririCode\Devkit\Documentation\Example;
use KaririCode\Devkit\Documentation\ExampleIndexRecord;
use KaririCode\Devkit\Documentation\ExampleRecord;
use KaririCode\Devkit\Documentation\ExampleSyntax;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;

#[CoversClass(DocumentationExamples::class)]
#[CoversClass(Example::class)]
#[CoversClass(ExampleIndexRecord::class)]
#[CoversClass(ExampleRecord::class)]
#[CoversClass(ExampleSyntax::class)]
#[UsesClass(MarkdownFences::class)]
final class DocumentationExamplesTest extends DocumentationProjectTestCase
{
    #[Test]
    public function indexesTheClosedPhpBlocksAndTheExampleFiles(): void
    {
        $fence = str_repeat(\chr(96), 3);
        $this->write('README.md', implode("\n", [
            '# Example',
            $fence . 'php',
            "<?php echo 'one';",
            $fence,
            '~~~ PHP ',
            "echo 'two';",
            $fence,
            '~~ not a fence',
            '~~~~ info',
            '~~',
            '~~~~',
            $fence . 'text',
            "<?php echo 'text';",
            $fence,
            $fence . 'php',
            $fence,
            '   ' . $fence . 'php',
            "<?php echo 'indented';\r",
            '   ' . $fence . \chr(96),
            '    ' . $fence . 'php',
            'not in a block',
            $fence . 'php',
            '<?php echo ;',
            $fence,
            $fence . 'php',
            "<?php echo 'unclosed';",
        ]));
        $this->write('docs/snippet.php', "<?php\nreturn 1;\n");
        $this->write('examples/demo.php', '<?php throw new \RuntimeException("never run");');
        $this->write('src/Service.php', '<?php class Service {}');

        $this->assertSame(['schemaVersion' => '1.0', 'examples' => [
            $this->example('README.md', "<?php echo 'one';", 3, 3, 'parsed'),
            $this->example('README.md', "echo 'two';\n{$fence}\n~~ not a fence\n~~~~ info\n~~", 6, 10, 'fragment'),
            $this->example('README.md', "<?php echo 'indented';\r", 18, 18, 'parsed'),
            $this->example('README.md', '<?php echo ;', 23, 23, 'invalid'),
            $this->example('docs/snippet.php', "<?php\nreturn 1;\n", 1, 3, 'parsed'),
            $this->example('examples/demo.php', '<?php throw new \RuntimeException("never run");', 1, 1, 'parsed'),
        ]], ExampleIndexRecord::fields(new DocumentationExamples()->extract($this->root)));
    }

    /** @return array{path: string, startLine: int, endLine: int, sha256: string, syntax: string} */
    private function example(string $path, string $bytes, int $start, int $end, string $syntax): array
    {
        return ['path' => $path, 'startLine' => $start, 'endLine' => $end, 'sha256' => hash('sha256', $bytes), 'syntax' => $syntax];
    }
}
