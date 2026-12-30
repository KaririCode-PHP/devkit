<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Core;

use KaririCode\Devkit\Core\DocumentationExampleCollection;
use KaririCode\Devkit\Core\DocumentationInventory;
use KaririCode\Devkit\Core\MarkdownFences;
use KaririCode\Devkit\Documentation\CodeExample;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;

#[CoversClass(DocumentationExampleCollection::class)]
#[CoversClass(CodeExample::class)]
#[UsesClass(DocumentationInventory::class)]
#[UsesClass(MarkdownFences::class)]
final class DocumentationExampleCollectionTest extends DocumentationProjectTestCase
{
    private const string FENCE = '```';

    #[Test]
    public function collectsTheReadmeTheDocumentsAndTheDocblockFencesButNotTheDecisionRecords(): void
    {
        $this->write('README.md', implode("\n", ['# Example', '', self::FENCE . 'php', 'echo 1;', self::FENCE, '', self::FENCE . 'bash', 'kcode test', self::FENCE]));
        $this->write('README.pt-br.md', implode("\n", ['# Exemplo', self::FENCE . 'PHP title="x"', 'echo 2;', self::FENCE]));
        $this->write('docs/guide.md', implode("\n", ['# Guide', '~~~php', '// illustrative: needs a database', '$db->query();', '~~~']));
        $this->write('docs/adr/ADR-001-choice.md', implode("\n", ['# ADR-001', self::FENCE . 'php', 'rejected();', self::FENCE]));
        $this->write('CHANGELOG.md', implode("\n", ['# Changelog', self::FENCE . 'php', 'not documentation();', self::FENCE]));
        $this->write('src/Greeter.php', implode("\n", [
            '<?php',
            '',
            '/**',
            ' * Greets.',
            ' *',
            ' * ' . self::FENCE . 'php',
            ' * echo new Greeter()->greet();',
            ' *     $indented = true;',
            ' * ' . self::FENCE,
            ' */',
            'final class Greeter {}',
            '/** No example here. */',
        ]));

        $examples = new DocumentationExampleCollection()->collect($this->root);

        $this->assertEquals([
            new CodeExample('README.md', 4, 'echo 1;', true),
            new CodeExample('README.pt-br.md', 3, 'echo 2;', true),
            new CodeExample('docs/guide.md', 3, "// illustrative: needs a database\n\$db->query();", false),
            new CodeExample('src/Greeter.php', 7, "echo new Greeter()->greet();\n    \$indented = true;", true),
        ], $examples);
    }

    #[Test]
    public function aProjectWithoutExamplesHasNone(): void
    {
        $this->assertSame([], new DocumentationExampleCollection()->collect($this->root));
    }
}
