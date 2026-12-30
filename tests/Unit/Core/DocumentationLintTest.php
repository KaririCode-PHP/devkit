<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Core;

use KaririCode\Devkit\Core\DocumentationLint;
use KaririCode\Devkit\Core\TextLines;
use KaririCode\Devkit\Documentation\KnowledgeSection;
use KaririCode\Devkit\Documentation\LintRecord;
use KaririCode\Devkit\Documentation\LintReport;
use KaririCode\Devkit\Documentation\MarkdownLink;
use KaririCode\Devkit\Documentation\Prose;
use KaririCode\Devkit\Documentation\Source;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;

#[CoversClass(DocumentationLint::class)]
#[CoversClass(LintRecord::class)]
#[CoversClass(LintReport::class)]
#[CoversClass(Source::class)]
#[CoversClass(TextLines::class)]
#[CoversClass(MarkdownLink::class)]
#[CoversClass(Prose::class)]
#[CoversClass(KnowledgeSection::class)]
final class DocumentationLintTest extends DocumentationProjectTestCase
{
    #[Test]
    public function reportsBrokenLocalLinksFencesAndHeadingsOutsideCode(): void
    {
        $fence = str_repeat(\chr(96), 3);
        $this->write('README.md', implode("\n", [
            '# Example',
            '[guide](docs/guide.md) [anchor](#usage) [section](docs/guide.md#install)',
            '[missing](docs/missing.md) [escape](../outside.md) [web](https://example.com) [absolute](/docs/guide.md) [query](docs/guide.md?x) [parent](..) [nul](a%00b.md)',
            '![image](docs/missing.png)',
            \chr(96) . '[code](missing.md)' . \chr(96),
            '[escaped](missing.md) \\',
            $fence . 'md',
            '# Fenced',
            '[fenced](missing.md)',
            '~~~',
            '[still fenced](missing.md)',
            $fence . \chr(96),
            '[after](docs/missing%20file.md)',
            '~~~~ info',
            '[open](missing.md)',
        ]));
        $this->write('README.pt-br.md', "Sem título\n");
        $this->write('docs/guide.md', "# Guide\n## Install\n[readme](../README.md) [self](guide.md) [directory](.)\n");
        $this->write('docs/two.md', "# One\n# Two\n");
        $this->write('docs/crlf.md', "# CRLF\r\n[missing](nothing.md)\r\n");

        $this->assertSame([
            'schemaVersion' => '1.0',
            'checked' => 5,
            'issues' => [
                'README.md:3: missing or external local link: docs/missing.md',
                'README.md:3: missing or external local link: ../outside.md',
                'README.md:3: missing or external local link: ..',
                'README.md:3: missing or external local link: a%00b.md',
                'README.md:13: missing or external local link: docs/missing%20file.md',
                'README.md: unclosed fenced code block',
                'README.pt-br.md: expected exactly one ATX level-one heading',
                'docs/crlf.md:2: missing or external local link: nothing.md',
            ],
        ], LintRecord::fields(new DocumentationLint()->check($this->root)));
    }

    #[Test]
    public function countsTheLinesOfADocumentAsAnEditorDoes(): void
    {
        $this->write('README.md', "# \u{c5}land\n\n\u{445} \u{c5} \u{5168}\n\n[missing](nothing.md)\n");

        $this->assertSame(['README.md:5: missing or external local link: nothing.md'], new DocumentationLint()->check($this->root)->issues);
    }

    #[Test]
    public function countsOnlyTheHeadingsOutsideFences(): void
    {
        $fence = str_repeat(\chr(96), 3);
        $this->write('README.md', "# Example\n{$fence}\n# Fenced\n{$fence}\n");
        $this->write('README.pt-br.md', "{$fence}\n# Fenced\n{$fence}\n");

        $this->assertSame(
            ['schemaVersion' => '1.0', 'checked' => 2, 'issues' => ['README.pt-br.md: expected exactly one ATX level-one heading']],
            LintRecord::fields(new DocumentationLint()->check($this->root)),
        );
    }
}
