<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Security;

use KaririCode\Devkit\Security\ImageSelection;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(ImageSelection::class)]
final class ImageSelectionTest extends TestCase
{
    private const string DIGEST = '72c42ed48c3a2db31b7dafe17d275b634664a708d901ec9fd57b1529280f01fb';

    private string $directory = '';

    #[Override]
    protected function setUp(): void
    {
        $directory = sys_get_temp_dir() . '/kcode-image-selection-' . bin2hex(random_bytes(6));
        mkdir($directory, 0o700);
        $this->directory = (string) realpath($directory);
    }

    #[Override]
    protected function tearDown(): void
    {
        exec('rm -rf ' . escapeshellarg($this->directory));
    }

    #[Test]
    #[DataProvider('references')]
    public function selectsARegistryReferenceByItsDigest(string $repository): void
    {
        $selection = ImageSelection::reference($repository . '@sha256:' . self::DIGEST);

        $this->assertNotNull($selection);
        $this->assertSame($repository . '@sha256:' . self::DIGEST, $selection->target);
        $this->assertFalse($selection->archive);
        $this->assertSame(self::DIGEST, $selection->sha256->digits);
        $this->assertTrue($selection->unchanged());
    }

    /** @return iterable<string, array{string}> */
    public static function references(): iterable
    {
        yield 'official image' => ['alpine'];
        yield 'namespace' => ['library/alpine'];
        yield 'registry host' => ['docker.io/library/alpine'];
        yield 'separators in a name' => ['ghcr.io/kariricode-php/dev.kit_base-image'];
        yield 'registry port' => ['localhost:5000/app'];
        yield 'host, port and nested path' => ['registry.example.com:5000/team/services/api'];
        yield 'public mirror' => ['public.ecr.aws/docker/library/alpine'];
    }

    #[Test]
    #[DataProvider('invalidReferences')]
    public function refusesAReferenceThatIsNotARepositoryAndADigest(string $reference): void
    {
        $this->assertNull(ImageSelection::reference($reference));
    }

    /** @return iterable<string, array{string}> */
    public static function invalidReferences(): iterable
    {
        $digest = '@sha256:' . self::DIGEST;

        yield 'tag' => ['php:8.4-cli'];
        yield 'name only' => ['alpine'];
        yield 'tag and digest' => ['alpine:3.10.2' . $digest];
        yield 'port without a path' => ['alpine:5000' . $digest];
        yield 'uppercase repository' => ['Alpine' . $digest];
        yield 'short digest' => ['alpine@sha256:' . substr(self::DIGEST, 1)];
        yield 'uppercase digest' => ['alpine@sha256:' . strtoupper(self::DIGEST)];
        yield 'another algorithm' => ['alpine@sha512:' . self::DIGEST . self::DIGEST];
        yield 'digest only' => ['sha256:' . self::DIGEST];
        yield 'no repository' => [$digest];
        yield 'empty' => [''];
        yield 'leading slash' => ['/alpine' . $digest];
        yield 'trailing slash' => ['library/' . $digest];
        yield 'empty path component' => ['library//alpine' . $digest];
        yield 'scheme' => ['https://docker.io/library/alpine' . $digest];
        yield 'option' => ['--input=/etc/passwd' . $digest];
        yield 'space' => ['alpine ' . $digest];
        yield 'two digests' => ['alpine' . $digest . $digest];
        yield 'trailing line break' => ['alpine' . $digest . "\n"];
        yield 'leading separator' => ['-alpine' . $digest];
        yield 'archive path' => ['/tmp/image.tar'];
        yield 'over the length limit' => [str_repeat('a/', 230) . 'alpine' . $digest];
    }

    #[Test]
    public function selectsAnArchiveByItsCanonicalPathAndMeasuresIt(): void
    {
        $archive = $this->directory . '/image.tar';
        file_put_contents($archive, 'archive bytes');
        $selection = ImageSelection::archive($archive);

        $this->assertNotNull($selection);
        $this->assertSame($archive, $selection->target);
        $this->assertTrue($selection->archive);
        $this->assertSame(hash('sha256', 'archive bytes'), $selection->sha256->digits);
        $this->assertTrue($selection->unchanged());
    }

    #[Test]
    public function refusesAnArchiveThatIsNotACanonicalRegularFile(): void
    {
        $archive = $this->directory . '/image.tar';
        file_put_contents($archive, 'archive bytes');
        mkdir($this->directory . '/nested');
        symlink($archive, $this->directory . '/link.tar');

        $this->assertNull(ImageSelection::archive($this->directory . '/missing.tar'));
        $this->assertNull(ImageSelection::archive($this->directory . '/nested'));
        $this->assertNull(ImageSelection::archive($this->directory . '/link.tar'));
        $this->assertNull(ImageSelection::archive($this->directory . '/nested/../image.tar'));
        $this->assertNull(ImageSelection::archive('image.tar'));
        $this->assertNull(ImageSelection::archive(''));
    }

    #[Test]
    public function noticesAnArchiveThatIsNoLongerTheMeasuredFile(): void
    {
        $archive = $this->directory . '/image.tar';
        file_put_contents($archive, 'archive bytes');

        $rewritten = ImageSelection::archive($archive);
        $this->assertNotNull($rewritten);
        file_put_contents($archive, 'other archive bytes');
        $this->assertFalse($rewritten->unchanged());

        $replaced = ImageSelection::archive($archive);
        $this->assertNotNull($replaced);
        file_put_contents($this->directory . '/other.tar', 'other archive bytes');
        rename($this->directory . '/other.tar', $archive);
        $this->assertFalse($replaced->unchanged());

        $removed = ImageSelection::archive($archive);
        $this->assertNotNull($removed);
        unlink($archive);
        $this->assertFalse($removed->unchanged());

        file_put_contents($this->directory . '/real.tar', 'archive bytes');
        $linked = ImageSelection::archive($this->directory . '/real.tar');
        $this->assertNotNull($linked);
        rename($this->directory . '/real.tar', $this->directory . '/moved.tar');
        symlink($this->directory . '/moved.tar', $this->directory . '/real.tar');
        $this->assertFalse($linked->unchanged());
    }
}
