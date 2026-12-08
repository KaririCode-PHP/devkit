<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Security;

use InvalidArgumentException;
use KaririCode\Devkit\Security\FindingSet;
use KaririCode\Devkit\Security\SecurityFinding;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(SecurityFinding::class)]
#[CoversClass(FindingSet::class)]
final class SecurityFindingTest extends TestCase
{
    #[Test]
    public function canonicalIdentityIsIndependentOfInputOrdering(): void
    {
        $input = $this->fixture();
        $first = SecurityFinding::fromArray($input);
        $second = SecurityFinding::fromArray(array_reverse($input, true));
        $this->assertSame($first->canonicalJson(), $second->canonicalJson());
        $this->assertSame($first->fingerprint(), $second->fingerprint());
        $this->assertMatchesRegularExpression('/\A[0-9a-f]{64}\z/', $first->fingerprint());
        $this->assertSame($first->toArray(), SecurityFinding::fromArray($first->toArray())->toArray());
    }

    #[Test]
    public function deduplicationPreservesConflictsDifferentProvidersAndOccurrences(): void
    {
        $input = $this->fixture();
        $base = SecurityFinding::fromArray($input);
        $conflict = SecurityFinding::fromArray(array_replace($input, ['severity' => 'critical']));
        $other = SecurityFinding::fromArray(array_replace($input, ['provider' => 'other']));
        $occurrence = SecurityFinding::fromArray(array_replace($input, ['occurrence' => 'case-2']));
        $upgraded = SecurityFinding::fromArray(array_replace($input, ['provider_version' => '6.1', 'provider_sha256' => str_repeat('b', 64)]));
        $this->assertSame($base->fingerprint(), $conflict->fingerprint());
        $this->assertSame($base->fingerprint(), $upgraded->fingerprint());
        $this->assertNotSame($base->fingerprint(), $other->fingerprint());
        $this->assertNotSame($base->fingerprint(), $occurrence->fingerprint());
        $items = [$base, SecurityFinding::fromArray($input), $conflict, $other, $occurrence, $upgraded];
        $this->assertCount(5, FindingSet::normalize($items));
        $encode = static fn (SecurityFinding $finding): string => $finding->canonicalJson();
        $this->assertSame(array_map($encode, FindingSet::normalize($items)), array_map($encode, FindingSet::normalize(array_reverse($items))));
        $this->assertSame([], FindingSet::normalize([]));
    }

    #[Test]
    public function callerOwnedReferencesCannotMutateAnAdmittedRecord(): void
    {
        $severity = 'high';
        $input = $this->fixture();
        $input['severity'] = &$severity;
        $finding = SecurityFinding::fromArray($input);
        $severity = 'critical';
        $this->assertSame('high', $finding->toArray()['severity']);
        $copy = $finding->toArray();
        $copy['severity'] = 'low';
        $this->assertSame('high', $finding->toArray()['severity']);
    }

    #[Test]
    public function retainsReportedClassificationWithoutInventingScores(): void
    {
        $finding = SecurityFinding::fromArray(array_replace($this->fixture(), [
            'category' => 'sca', 'subject_kind' => 'package', 'subject' => 'pkg:composer/vendor/name@1.0.0',
            'line' => null, 'cve' => 'CVE-2025-12345', 'cvss_tenths' => 98,
            'cvss_vector' => 'CVSS:3.1/AV:N/AC:L/PR:N/UI:N/S:U/C:H/I:H/A:H',
        ]));
        $this->assertSame(98, $finding->toArray()['cvss_tenths']);
        $this->assertSame('unknown', $finding->toArray()['confidence']);
        $this->assertNull(SecurityFinding::fromArray($this->fixture())->toArray()['cvss_tenths']);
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
                SecurityFinding::fromArray(array_replace($this->fixture(), $override));
                $this->fail('Invalid finding was admitted.');
            } catch (InvalidArgumentException $exception) {
                $this->assertNotSame('', $exception->getMessage());
            }
        }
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
