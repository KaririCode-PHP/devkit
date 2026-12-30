<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Performance;

use KaririCode\Devkit\Exception\InvalidPerfProfileEvidenceException;
use KaririCode\Devkit\Performance\StackProfile;
use KaririCode\Devkit\Performance\StackProfileReader;
use KaririCode\Devkit\Performance\StackProfileRecord;
use KaririCode\Devkit\ValueObject\Sha256;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(InvalidPerfProfileEvidenceException::class)]
#[CoversClass(StackProfile::class)]
#[CoversClass(StackProfileReader::class)]
#[CoversClass(StackProfileRecord::class)]
final class StackProfileTest extends TestCase
{
    private const array PROBE = [
        'provider' => 'excimer',
        'provider_version' => '1.2.5',
        'php_version' => '8.4.21',
        'period_ms' => 10,
        'sample_records' => 3,
        'dropped_records' => 1,
        'stacks' => [['stack' => ['work', 'main'], 'records' => 2]],
    ];

    #[Test]
    public function publishesWhatTheProbeRecordedUnderTheDigestOfTheWorkload(): void
    {
        $profile = StackProfileReader::read(self::PROBE, 10, Sha256::from(str_repeat('c', 64)));

        $this->assertSame([
            'schema_version' => '1.0',
            'command' => 'perf:profile',
            'status' => 'collected',
            'workload_sha256' => str_repeat('c', 64),
            'provider' => 'excimer',
            'provider_version' => '1.2.5',
            'php_version' => '8.4.21',
            'period_ms' => 10,
            'sample_records' => 3,
            'dropped_records' => 1,
            'stacks' => [['stack' => ['work', 'main'], 'records' => 2]],
        ], StackProfileRecord::fields($profile));
    }

    #[Test]
    public function reportsAsNullWhatTheProbeLeftOut(): void
    {
        $profile = StackProfileReader::read(['provider' => 'excimer', 'period_ms' => 10, 'sample_records' => 1, 'stacks' => [[]]], 10, Sha256::of('workload'));

        $this->assertNull($profile->providerVersion);
        $this->assertNull($profile->phpVersion);
        $this->assertNull($profile->droppedRecords);
    }

    /** @param array<string, mixed> $changes */
    #[Test]
    #[DataProvider('refusals')]
    public function refusesARecordThatIsNotOneOfThisRunBeforeOneWithoutSamples(array $changes, string $message): void
    {
        $this->expectException(InvalidPerfProfileEvidenceException::class);
        $this->expectExceptionMessage($message);
        StackProfileReader::read([...self::PROBE, ...$changes], 10, Sha256::of('workload'));
    }

    /** @return iterable<string, array{array<string, mixed>, string}> */
    public static function refusals(): iterable
    {
        yield 'another provider' => [['provider' => 'xhprof', 'stacks' => []], 'usable profile record'];
        yield 'another period' => [['period_ms' => 11], 'usable profile record'];
        yield 'period as text' => [['period_ms' => '10'], 'usable profile record'];
        yield 'no sample' => [['sample_records' => 0], 'No valid stack sample'];
        yield 'samples as text' => [['sample_records' => '3'], 'No valid stack sample'];
        yield 'no stack' => [['stacks' => []], 'No valid stack sample'];
        yield 'stacks as text' => [['stacks' => 'work'], 'No valid stack sample'];
    }
}
