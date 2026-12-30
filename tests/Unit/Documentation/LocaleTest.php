<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Documentation;

use KaririCode\Devkit\Documentation\Locale;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(Locale::class)]
final class LocaleTest extends TestCase
{
    #[Test]
    public function isTheOneThatTheNameOfADocumentTells(): void
    {
        foreach (['README.md', 'docs/guide.en.md', 'docs/GUIDE.EN.MD'] as $path) {
            $this->assertSame(Locale::English, Locale::ofDocument($path), $path);
        }
        foreach (['README.pt-br.md', 'README.pt-BR.md', 'docs/guide.pt-br.md', 'docs/Guide.PT-BR.md'] as $path) {
            $this->assertSame(Locale::BrazilianPortuguese, Locale::ofDocument($path), $path);
        }
        foreach (['', 'readme.md', 'docs/README.md', 'docs/guide.md', 'docs/guide.fr.md', 'docs/guide.pt-br.md.txt', 'docs/guide.en.adoc', 'docs/token.md'] as $path) {
            $this->assertNull(Locale::ofDocument($path), $path);
        }
    }
}
