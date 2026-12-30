<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Security;

use KaririCode\Devkit\Security\FindingCategory;
use KaririCode\Devkit\Security\FindingClassification;
use KaririCode\Devkit\Security\PublicOccurrence;
use KaririCode\Devkit\Security\PublicProvenanceRecord;
use KaririCode\Devkit\Security\PublicValkeyProvenance;
use KaririCode\Devkit\Security\SecurityFinding;
use KaririCode\Devkit\Security\Severity;
use KaririCode\Devkit\Security\SubjectKind;
use KaririCode\Devkit\ValueObject\Sha256;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** The rules of the exception on a small project with a record of its own; the real values are checked by the scanner tests. */
#[CoversClass(PublicValkeyProvenance::class)]
#[CoversClass(PublicOccurrence::class)]
#[CoversClass(PublicProvenanceRecord::class)]
final class PublicValkeyProvenanceTest extends TestCase
{
    private const string MANIFEST = '{"name":"kariricode/redis"}';
    private const string SOURCE = "first\nVALUE = published\nlast";
    private const string PATH = 'src/Table.php';

    private string $root = '';

    #[Override]
    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/kcode-public-provenance-' . bin2hex(random_bytes(6));
        mkdir($this->root . '/src', 0o700, true);
        file_put_contents($this->root . '/composer.json', self::MANIFEST);
        file_put_contents($this->root . '/' . self::PATH, self::SOURCE);
    }

    #[Override]
    protected function tearDown(): void
    {
        exec('rm -rf ' . escapeshellarg($this->root));
    }

    #[Test]
    public function knowsAPublishedValueInTheExactFileOnTheExactLine(): void
    {
        $this->assertTrue($this->knows(new PublicOccurrence(self::PATH, 1, '1:1-1:5', 'first', Sha256::of(self::SOURCE)), $this->finding(line: 1, occurrence: '1:1-1:5')));
        $this->assertTrue($this->knows($this->published(), $this->finding()));
        $this->assertTrue($this->knows(new PublicOccurrence(self::PATH, 3, '3:1-3:4', 'last', Sha256::of(self::SOURCE)), $this->finding(line: 3, occurrence: '3:1-3:4')));
    }

    #[Test]
    #[Group('fail-closed')]
    public function knowsNothingWithoutAVerifiedRecordOrInAnotherProject(): void
    {
        $this->assertFalse(new PublicValkeyProvenance(null)->contains($this->root, $this->finding()));
        $this->assertFalse(new PublicValkeyProvenance(new PublicProvenanceRecord(Sha256::of(self::MANIFEST), []))->contains($this->root, $this->finding()));

        foreach (['{"name":"kariricode/other"}', '{}', '{', '', str_pad(self::MANIFEST, 65_537)] as $manifest) {
            file_put_contents($this->root . '/composer.json', $manifest);
            $this->assertFalse($this->knows($this->published(), $this->finding(), $manifest));
        }
        file_put_contents($this->root . '/composer.json', str_pad(self::MANIFEST, 65_536));
        $this->assertTrue($this->knows($this->published(), $this->finding(), str_pad(self::MANIFEST, 65_536)));

        file_put_contents($this->root . '/composer.json', self::MANIFEST . ' ');
        $this->assertFalse($this->knows($this->published(), $this->finding()));
        unlink($this->root . '/composer.json');
        $this->assertFalse($this->knows($this->published(), $this->finding()));
    }

    #[Test]
    #[Group('fail-closed')]
    #[DataProvider('otherFindings')]
    public function doesNotKnowAFindingThatDiffersInOneThing(string $rule, string $subject, int $line, string $occurrence): void
    {
        $this->assertFalse($this->knows($this->published(), $this->finding($rule, $subject, $line, $occurrence)));
    }

    /** @return iterable<string, array{string, string, int, string}> */
    public static function otherFindings(): iterable
    {
        yield 'another rule' => ['github-pat', self::PATH, 2, '2:1-2:17'];
        yield 'another file' => ['generic-api-key', 'src/Other.php', 2, '2:1-2:17'];
        yield 'another line' => ['generic-api-key', self::PATH, 3, '2:1-2:17'];
        yield 'another position' => ['generic-api-key', self::PATH, 2, '2:2-2:17'];
    }

    #[Test]
    #[Group('fail-closed')]
    public function doesNotKnowAValueWhoseFileOrLineIsAnother(): void
    {
        $digest = hash('sha256', self::SOURCE);
        $this->assertFalse($this->knows(new PublicOccurrence(self::PATH, 2, '2:1-2:17', 'VALUE = published ', Sha256::from($digest)), $this->finding()));
        $this->assertFalse($this->knows(new PublicOccurrence(self::PATH, 9, '9:1-9:17', 'last', Sha256::from($digest)), $this->finding(line: 9, occurrence: '9:1-9:17')));
        $this->assertFalse($this->knows(new PublicOccurrence(self::PATH, 2, '2:1-2:17', 'VALUE = published', Sha256::of(self::SOURCE . "\n")), $this->finding()));

        file_put_contents($this->root . '/' . self::PATH, self::SOURCE . "\n");
        $this->assertFalse($this->knows($this->published(), $this->finding()));

        file_put_contents($this->root . '/copy', self::SOURCE);
        unlink($this->root . '/' . self::PATH);
        $this->assertFalse($this->knows($this->published(), $this->finding()));
        symlink($this->root . '/copy', $this->root . '/' . self::PATH);
        $this->assertFalse($this->knows($this->published(), $this->finding()));
    }

    private function published(): PublicOccurrence
    {
        return new PublicOccurrence(self::PATH, 2, '2:1-2:17', 'VALUE = published', Sha256::of(self::SOURCE));
    }

    /** @param string $manifest The manifest the record is for */
    private function knows(PublicOccurrence $occurrence, SecurityFinding $finding, string $manifest = self::MANIFEST): bool
    {
        return new PublicValkeyProvenance(new PublicProvenanceRecord(Sha256::of($manifest), [$occurrence]))->contains($this->root, $finding);
    }

    private function finding(string $rule = 'generic-api-key', string $subject = self::PATH, int $line = 2, string $occurrence = '2:1-2:17'): SecurityFinding
    {
        return new SecurityFinding('gitleaks', '8.30.1', Sha256::from(str_repeat('a', 64)), FindingCategory::Secret, SubjectKind::Source, $subject, $line, $rule, $occurrence, new FindingClassification(Severity::Unknown));
    }
}
