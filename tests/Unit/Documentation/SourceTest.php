<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Documentation;

use KaririCode\Devkit\Documentation\Source;
use KaririCode\Devkit\Documentation\SourceFolder;
use KaririCode\Devkit\Documentation\SourceRole;
use KaririCode\Devkit\ValueObject\Sha256;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(Source::class)]
#[CoversClass(SourceFolder::class)]
final class SourceTest extends TestCase
{
    #[Test]
    public function isKnownByItsBytesAndByTheNameOfItsFile(): void
    {
        $readme = new Source('README.MD', SourceRole::Overview, Sha256::of('# Library'));
        $example = new Source('examples/first.PHP', SourceRole::Example, Sha256::of('<?php'));

        $this->assertTrue($readme->matches('# Library'));
        $this->assertFalse($readme->matches('# library'));
        $this->assertTrue($readme->isMarkdown());
        $this->assertFalse($readme->isPhp());
        $this->assertNotInstanceOf(SourceFolder::class, $readme->folder());
        $this->assertFalse($example->isMarkdown());
        $this->assertTrue($example->isPhp());
        $this->assertSame(SourceFolder::Examples, $example->folder());
    }
}
