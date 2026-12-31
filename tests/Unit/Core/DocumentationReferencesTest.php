<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Core;

use KaririCode\Devkit\Core\DocumentationReferences;
use KaririCode\Devkit\Documentation\AnchorRecord;
use KaririCode\Devkit\Documentation\AnchorReport;
use KaririCode\Devkit\Documentation\KnowledgeSection;
use KaririCode\Devkit\Documentation\MarkdownLink;
use KaririCode\Devkit\Documentation\Prose;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;

#[CoversClass(DocumentationReferences::class)]
#[CoversClass(AnchorRecord::class)]
#[CoversClass(AnchorReport::class)]
#[CoversClass(MarkdownLink::class)]
#[CoversClass(Prose::class)]
#[CoversClass(KnowledgeSection::class)]
final class DocumentationReferencesTest extends DocumentationProjectTestCase
{
    #[Test]
    public function checksTheLocalFragmentsItCanResolve(): void
    {
        $this->write('README.md', implode("\n", [
            '# Example',
            '',
            '## Usage',
            '',
            '[usage](#usage) [missing](#nowhere) [empty](#)',
            '[guide](docs/guide.md#install) [guide missing](docs/guide.md#remove) [guide top](docs/guide.md)',
            '[absolute](/docs/guide.md#install) [query](docs/guide.md?plain#install) [web](https://example.com/page#top) [upper](#Usage)',
            '[encoded](#usag%65) [outside](../outside.md#top) [unknown](docs/unknown.md#top) [rendered](docs/rendered.md#top)',
            '![image](docs/guide.md#nowhere)',
            '`[code](#nowhere)`',
            '[escaped](#nowhere) \\',
            '~~~',
            '[fenced](#nowhere)',
            '~~~',
            '',
        ]));
        $this->write('docs/guide.md', implode("\n", [
            '# Guide',
            '',
            '## Install',
            '',
            '## Install',
            '',
            '[back](../README.md#usage) [self](#install-1) [twice](#install-2)',
            '',
        ]));
        $this->write('docs/rendered.md', "# Rendered\n\n<div>html</div>\n");

        $this->assertSame([
            'schemaVersion' => '1.0',
            'checked' => 8,
            'skipped' => 7,
            'issues' => [
                'README.md:5: missing Markdown anchor: #nowhere',
                'README.md:6: missing Markdown anchor: docs/guide.md#remove',
                'docs/guide.md:7: missing Markdown anchor: #install-2',
            ],
        ], AnchorRecord::fields(new DocumentationReferences()->check($this->root)));
    }

    #[Test]
    public function skipsEveryLinkToADocumentThatNeedsARenderer(): void
    {
        $this->write('README.md', "# Example\n\n[cafe](docs/cafe.md#top) [setext](docs/setext.md#top) [quote](docs/quote.md#top)\n");
        $this->write('docs/cafe.md', "# Café\n");
        $this->write('docs/setext.md', "Title\n=====\n");
        $this->write('docs/quote.md', "# Quote\n\n> quoted\n");

        $this->assertSame(['schemaVersion' => '1.0', 'checked' => 0, 'skipped' => 3, 'issues' => []], AnchorRecord::fields(new DocumentationReferences()->check($this->root)));
    }

    #[Test]
    public function skipsALinkWhoseDecodedPathIsAbsoluteOrHoldsABackslashOrANullByte(): void
    {
        $this->write('README.md', "# Example\n\n[slash](%2Fdocs%2Fguide.md#install) [backslash](docs%5Cguide.md#install) [null](docs/guide.md%00#install) [plain](docs/guide.md#install)\n");
        $this->write('docs/guide.md', "# Guide\n\n## Install\n");

        $this->assertSame(['schemaVersion' => '1.0', 'checked' => 1, 'skipped' => 3, 'issues' => []], AnchorRecord::fields(new DocumentationReferences()->check($this->root)));
    }
}
