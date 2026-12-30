<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Security;

use InvalidArgumentException;
use KaririCode\Devkit\Exception\InvalidSecurityFindingException;
use KaririCode\Devkit\Security\Confidence;
use KaririCode\Devkit\Security\CvssRating;
use KaririCode\Devkit\Security\FindingCategory;
use KaririCode\Devkit\Security\FindingClassification;
use KaririCode\Devkit\Security\FindingSet;
use KaririCode\Devkit\Security\SecurityFinding;
use KaririCode\Devkit\Security\SecurityFindingReader;
use KaririCode\Devkit\Security\SecurityFindingRecord;
use KaririCode\Devkit\Security\Severity;
use KaririCode\Devkit\Security\SubjectKind;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(SecurityFinding::class)]
#[CoversClass(SecurityFindingReader::class)]
#[CoversClass(SecurityFindingRecord::class)]
#[CoversClass(InvalidSecurityFindingException::class)]
#[CoversClass(FindingSet::class)]
#[CoversClass(Confidence::class)]
#[CoversClass(CvssRating::class)]
#[CoversClass(FindingCategory::class)]
#[CoversClass(FindingClassification::class)]
#[CoversClass(Severity::class)]
#[CoversClass(SubjectKind::class)]
final class SecurityFindingTest extends TestCase
{
    #[Test]
    public function canonicalIdentityIsIndependentOfInputOrdering(): void
    {
        $input = $this->fixture();
        $first = SecurityFindingReader::read($input);
        $second = SecurityFindingReader::read(array_reverse($input, true));
        $this->assertSame(SecurityFindingRecord::canonicalJson($first), SecurityFindingRecord::canonicalJson($second));
        $this->assertSame($first->fingerprint()->digits, $second->fingerprint()->digits);
        $this->assertMatchesRegularExpression('/\A[0-9a-f]{64}\z/', $first->fingerprint()->digits);
        $this->assertSame(SecurityFindingRecord::fields($first), SecurityFindingRecord::fields(SecurityFindingReader::read(SecurityFindingRecord::fields($first))));
    }

    #[Test]
    public function publishedBytesOfSchemaOneStayTheSame(): void
    {
        // Recorded with DevKit 1.16.0: evidence, blocking reasons and SARIF fingerprints digest these bytes (ADR-042).
        $finding = SecurityFindingReader::read(array_replace($this->fixture(), ['subject' => 'src/Http/Query.php']));
        $this->assertSame(
            '{"category":"sast","confidence":"unknown","cve":null,"cvss_tenths":null,"cvss_vector":null,"cwe":"CWE-89","line":1,"occurrence":"case-1","provider":"psalm","provider_sha256":"aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa","provider_version":"6.0","rule":"TaintedSql","schema_version":"1.0","severity":"high","subject":"src/Http/Query.php","subject_kind":"source"}',
            SecurityFindingRecord::canonicalJson($finding),
        );
        $this->assertSame('8cacf65df83ac93b3524219cb91060072336a2bac91bf11071347e45199788c9', $finding->fingerprint()->digits);
    }

    #[Test]
    public function deduplicationPreservesConflictsDifferentProvidersAndOccurrences(): void
    {
        $input = $this->fixture();
        $base = SecurityFindingReader::read($input);
        $conflict = SecurityFindingReader::read(array_replace($input, ['severity' => 'critical']));
        $other = SecurityFindingReader::read(array_replace($input, ['provider' => 'other']));
        $occurrence = SecurityFindingReader::read(array_replace($input, ['occurrence' => 'case-2']));
        $upgraded = SecurityFindingReader::read(array_replace($input, ['provider_version' => '6.1', 'provider_sha256' => str_repeat('b', 64)]));
        $this->assertSame($base->fingerprint()->digits, $conflict->fingerprint()->digits);
        $this->assertSame($base->fingerprint()->digits, $upgraded->fingerprint()->digits);
        $this->assertNotSame($base->fingerprint()->digits, $other->fingerprint()->digits);
        $this->assertNotSame($base->fingerprint()->digits, $occurrence->fingerprint()->digits);
        $items = [$base, SecurityFindingReader::read($input), $conflict, $other, $occurrence, $upgraded];
        $this->assertCount(5, FindingSet::normalize($items));
        $encode = static fn(SecurityFinding $finding): string => SecurityFindingRecord::canonicalJson($finding);
        $this->assertSame(array_map($encode, FindingSet::normalize($items)), array_map($encode, FindingSet::normalize(array_reverse($items))));
        $this->assertSame([], FindingSet::normalize([]));
    }

    #[Test]
    public function callerOwnedReferencesCannotMutateAnAdmittedRecord(): void
    {
        $severity = 'high';
        $input = $this->fixture();
        $input['severity'] = &$severity;
        $finding = SecurityFindingReader::read($input);
        $this->assertSame('high', SecurityFindingRecord::fields($finding)['severity']);
        $copy = SecurityFindingRecord::fields($finding);
        $copy['severity'] = 'low';
        $this->assertSame('high', SecurityFindingRecord::fields($finding)['severity']);
    }

    #[Test]
    public function retainsReportedClassificationWithoutInventingScores(): void
    {
        $finding = SecurityFindingReader::read(array_replace($this->fixture(), [
            'category' => 'sca', 'subject_kind' => 'package', 'subject' => 'pkg:composer/vendor/name@1.0.0',
            'line' => null, 'cve' => 'CVE-2025-12345', 'cvss_tenths' => 98,
            'cvss_vector' => 'CVSS:3.1/AV:N/AC:L/PR:N/UI:N/S:U/C:H/I:H/A:H',
        ]));
        $this->assertSame(98, SecurityFindingRecord::fields($finding)['cvss_tenths']);
        $this->assertSame('unknown', SecurityFindingRecord::fields($finding)['confidence']);
        $this->assertNull(SecurityFindingRecord::fields(SecurityFindingReader::read($this->fixture()))['cvss_tenths']);
    }

    #[Group('fail-closed')]
    #[Test]
    public function anotherClassificationKeepsWhatWasObserved(): void
    {
        $finding = SecurityFindingReader::read($this->fixture());
        $judged = $finding->withClassification(FindingCategory::Other, new FindingClassification(Severity::Info, Confidence::High));

        $before = SecurityFindingRecord::fields($finding);
        $after = SecurityFindingRecord::fields($judged);
        $this->assertSame(['other', 'high', null, 'info'], [$after['category'], $after['confidence'], $after['cwe'], $after['severity']]);
        $this->assertSame(['category', 'confidence', 'cwe', 'severity'], array_keys(array_filter($before, static fn(mixed $value, string $field): bool => $value !== $after[$field], ARRAY_FILTER_USE_BOTH)));
        $this->assertSame(array_keys($before), array_keys($after));
    }

    #[Test]
    public function rejectsInvalidIdentityClassificationAndRawOutputFields(): void
    {
        foreach ([
            ['extra' => 'raw secret'], ['schema_version' => '2'], ['provider' => ''],
            ['provider_sha256' => 'bad'], ['rule' => "a\n"], ['occurrence' => ''],
            ['category' => 'bad'], ['subject_kind' => 'bad'], ['subject' => '/etc/passwd'],
            ['subject' => 'src/../file'], ['subject' => 'src//file'], ['subject' => "src/a\n.php"],
            ['line' => 0], ['line' => '1'], ['line' => 2147483648],
            ['severity' => 'severe'], ['confidence' => 'certain'], ['cwe' => 'CWE-0'],
            ['cve' => 'CVE-foo'], ['cvss_tenths' => 101], ['cvss_tenths' => 9.8],
            ['cvss_tenths' => 90], ['cvss_vector' => 'garbage'], ['subject_kind' => 'package'],
            ['subject_kind' => 'package', 'line' => null, 'subject' => 'bad path'],
        ] as $override) {
            try {
                SecurityFindingReader::read(array_replace($this->fixture(), $override));
                $this->fail('Invalid finding was admitted.');
            } catch (InvalidArgumentException $exception) {
                $this->assertNotSame('', $exception->getMessage());
            }
        }
    }

    /** @param array<string, mixed> $override */
    #[Test]
    #[DataProvider('invalidFields')]
    public function namesTheFirstCheckAnInvalidFindingFails(array $override, string $message): void
    {
        try {
            SecurityFindingReader::read(array_replace($this->fixture(), $override));
            $this->fail('Invalid finding was admitted.');
        } catch (InvalidArgumentException $exception) {
            $this->assertInstanceOf(InvalidSecurityFindingException::class, $exception);
            $this->assertSame(9801, $exception->getCode());
            $this->assertSame($message, $exception->getMessage());
        }
    }

    /** @return iterable<string, array{array<string, mixed>, string}> */
    public static function invalidFields(): iterable
    {
        yield 'extra field' => [['extra' => 'raw secret'], 'Invalid finding envelope.'];
        yield 'schema version' => [['schema_version' => '2'], 'Invalid finding envelope.'];
        yield 'empty provider' => [['provider' => ''], 'Invalid finding identity.'];
        yield 'provider version with a space' => [['provider_version' => '6 0'], 'Invalid finding identity.'];
        yield 'rule with a line break' => [['rule' => "a\n"], 'Invalid finding identity.'];
        yield 'empty occurrence' => [['occurrence' => ''], 'Invalid finding identity.'];
        yield 'provider digest' => [['provider_sha256' => 'bad'], 'Invalid finding origin.'];
        yield 'category' => [['category' => 'bad'], 'Invalid finding origin.'];
        yield 'subject kind' => [['subject_kind' => 'bad'], 'Invalid finding origin.'];
        yield 'empty subject' => [['subject' => ''], 'Invalid finding subject.'];
        yield 'subject that is not text' => [['subject' => 42], 'Invalid finding subject.'];
        yield 'subject over 1024 bytes' => [['subject' => str_repeat('a', 1025)], 'Invalid finding subject.'];
        yield 'absolute source path' => [['subject' => '/etc/passwd'], 'Invalid source location.'];
        yield 'source path that leaves its directory' => [['subject' => 'src/../file'], 'Invalid source location.'];
        yield 'source path through the current directory' => [['subject' => './file'], 'Invalid source location.'];
        yield 'line zero' => [['line' => 0], 'Invalid source location.'];
        yield 'line as text' => [['line' => '1'], 'Invalid source location.'];
        yield 'line past the largest' => [['line' => 2_147_483_648], 'Invalid source location.'];
        yield 'package with a line' => [['subject_kind' => 'package'], 'Invalid non-source subject.'];
        yield 'package name with a space' => [['subject_kind' => 'package', 'line' => null, 'subject' => 'bad path'], 'Invalid non-source subject.'];
        yield 'severity' => [['severity' => 'severe'], 'Invalid finding classification.'];
        yield 'confidence' => [['confidence' => 'certain'], 'Invalid finding classification.'];
        yield 'weakness zero' => [['cwe' => 'CWE-0'], 'Invalid vulnerability identifier.'];
        yield 'weakness as a number' => [['cwe' => 89], 'Invalid vulnerability identifier.'];
        yield 'vulnerability' => [['cve' => 'CVE-foo'], 'Invalid vulnerability identifier.'];
        yield 'score over ten' => [['cvss_tenths' => 101, 'cvss_vector' => 'CVSS:3.1/AV:N'], 'Invalid reported CVSS metadata.'];
        yield 'negative score' => [['cvss_tenths' => -1, 'cvss_vector' => 'CVSS:3.1/AV:N'], 'Invalid reported CVSS metadata.'];
        yield 'fractional score' => [['cvss_tenths' => 9.8, 'cvss_vector' => 'CVSS:3.1/AV:N'], 'Invalid reported CVSS metadata.'];
        yield 'score without a vector' => [['cvss_tenths' => 90], 'Invalid reported CVSS metadata.'];
        yield 'vector' => [['cvss_vector' => 'garbage'], 'Invalid reported CVSS metadata.'];
        yield 'rule that is not text' => [['rule' => 42], 'Invalid finding identity.'];
        yield 'provider digest that is not text' => [['provider_sha256' => null], 'Invalid finding origin.'];
        yield 'package with a line as text' => [['subject_kind' => 'package', 'line' => '1'], 'Invalid non-source subject.'];
        yield 'severity that is not text' => [['severity' => null], 'Invalid finding classification.'];
        yield 'vulnerability as a number' => [['cve' => 1], 'Invalid vulnerability identifier.'];
        yield 'vector that is not text' => [['cvss_vector' => 3], 'Invalid reported CVSS metadata.'];
        yield 'malformed members before identity' => [['provider' => '', 'provider_sha256' => 'bad'], 'Invalid finding origin.'];
        yield 'origin before subject' => [['category' => 'bad', 'subject' => ''], 'Invalid finding origin.'];
        // The members of the classification are read before the subject they are about is checked.
        yield 'classification before subject' => [['subject' => '', 'severity' => 'severe'], 'Invalid finding classification.'];
        yield 'classification before location' => [['line' => 0, 'severity' => 'severe'], 'Invalid finding classification.'];
        yield 'classification before identifiers' => [['confidence' => 'certain', 'cwe' => 'CWE-0'], 'Invalid finding classification.'];
        yield 'identifiers before scores' => [['cve' => 'CVE-foo', 'cvss_tenths' => 101], 'Invalid vulnerability identifier.'];
    }

    #[Test]
    public function admitsAVectorWithoutAScoreAndTheBoundsOfTheScore(): void
    {
        foreach ([[null, 'CVSS:4.0/AV:N'], [0, 'CVSS:3.0/AV:N'], [100, 'CVSS:3.1/AV:N/AC:L']] as [$score, $vector]) {
            $record = SecurityFindingRecord::fields(SecurityFindingReader::read(array_replace($this->fixture(), ['cvss_tenths' => $score, 'cvss_vector' => $vector])));
            $this->assertSame([$score, $vector], [$record['cvss_tenths'], $record['cvss_vector']]);
        }
    }

    #[Test]
    public function admitsAFindingThatNoIdentifierClassifies(): void
    {
        $record = SecurityFindingRecord::fields(SecurityFindingReader::read(array_replace($this->fixture(), ['cwe' => null])));

        $this->assertSame([null, null], [$record['cve'], $record['cwe']]);
    }

    /** @return array<string, string|int|null> */
    private function fixture(): array
    {
        return [
            'schema_version' => '1.0', 'provider' => 'psalm', 'provider_version' => '6.0',
            'provider_sha256' => str_repeat('a', 64), 'rule' => 'TaintedSql', 'category' => 'sast',
            'subject_kind' => 'source', 'subject' => 'src/Query.php', 'line' => 1,
            'occurrence' => 'case-1', 'severity' => 'high', 'confidence' => 'unknown',
            'cwe' => 'CWE-89', 'cve' => null, 'cvss_tenths' => null, 'cvss_vector' => null,
        ];
    }
}
