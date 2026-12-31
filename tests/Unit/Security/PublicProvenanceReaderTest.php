<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Security;

use KaririCode\Devkit\Security\PublicOccurrence;
use KaririCode\Devkit\Security\PublicProvenanceReader;
use KaririCode\Devkit\Security\PublicProvenanceRecord;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(PublicOccurrence::class)]
#[CoversClass(PublicProvenanceReader::class)]
#[CoversClass(PublicProvenanceRecord::class)]
final class PublicProvenanceReaderTest extends TestCase
{
    private const string SHIPPED = __DIR__ . '/../../../resources/security/public-valkey-provenance.json';

    private string $file = '';

    #[Override]
    protected function setUp(): void
    {
        $this->file = sys_get_temp_dir() . '/kcode-provenance-record-' . bin2hex(random_bytes(6)) . '.json';
    }

    #[Override]
    protected function tearDown(): void
    {
        @unlink($this->file);
    }

    #[Test]
    public function readsTheRecordDevKitShips(): void
    {
        $source = json_decode((string) file_get_contents(self::SHIPPED), true, flags: JSON_THROW_ON_ERROR);
        $record = PublicProvenanceReader::read();

        $this->assertInstanceOf(PublicProvenanceRecord::class, $record);
        $this->assertSame($source['project_manifest_sha256'], $record->manifestSha256->digits);
        $this->assertCount(3, $record->occurrences);
        foreach ($record->occurrences as $index => $occurrence) {
            $expected = $source['occurrences'][$index];
            [$start, $end] = $expected['columns'];
            $this->assertSame([$expected['path'], $expected['line'], $expected['source_sha256']], [$occurrence->path, $occurrence->line, $occurrence->sourceSha256->digits]);
            $this->assertSame("{$expected['line']}:{$start}-{$expected['line']}:{$end}", $occurrence->position);
            $this->assertSame(str_replace(['{revision}', '{catalog_digest}'], [$source['revision'], $source['catalog_digest']], $expected['assignment']), $occurrence->text);
        }
    }

    #[Test]
    #[Group('fail-closed')]
    public function readsNoRecordFromAFileThatIsMissingOrNotTheOneItsDigestNames(): void
    {
        $bytes = (string) file_get_contents(self::SHIPPED);
        $this->assertNull(PublicProvenanceReader::read($this->file));

        file_put_contents($this->file, $bytes);
        $this->assertEquals(PublicProvenanceReader::read(), PublicProvenanceReader::read($this->file));

        foreach (['', '{', $bytes . "\n", str_replace('451', '452', $bytes)] as $changed) {
            file_put_contents($this->file, $changed);
            $this->assertNull(PublicProvenanceReader::read($this->file));
        }
    }
}
