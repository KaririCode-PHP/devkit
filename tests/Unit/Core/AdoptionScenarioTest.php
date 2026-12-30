<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Core;

use KaririCode\Devkit\Core\AdoptionComparison;
use KaririCode\Devkit\Core\AdoptionComparisonRecord;
use KaririCode\Devkit\Core\AdoptionEvidenceReader;
use KaririCode\Devkit\Core\AdoptionPlanRecord;
use KaririCode\Devkit\Core\AdoptionProfile;
use KaririCode\Devkit\Core\AdoptionRun;
use KaririCode\Devkit\Core\AdoptionRunField;
use KaririCode\Devkit\Core\AdoptionScenario;
use KaririCode\Devkit\Core\AdoptionScenarioReader;
use KaririCode\Devkit\Core\AdoptionVerdict;
use KaririCode\Devkit\Exception\InvalidAdoptionEvidenceException;
use KaririCode\Devkit\Exception\InvalidAdoptionScenarioException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(AdoptionComparison::class)]
#[CoversClass(AdoptionComparisonRecord::class)]
#[CoversClass(AdoptionEvidenceReader::class)]
#[CoversClass(AdoptionPlanRecord::class)]
#[CoversClass(AdoptionRun::class)]
#[CoversClass(AdoptionScenario::class)]
#[CoversClass(AdoptionScenarioReader::class)]
#[CoversClass(InvalidAdoptionEvidenceException::class)]
#[CoversClass(InvalidAdoptionScenarioException::class)]
#[CoversClass(AdoptionRunField::class)]
#[CoversClass(AdoptionVerdict::class)]
final class AdoptionScenarioTest extends TestCase
{
    private const array SCENARIO = [
        'version' => 1,
        'id' => 'checkout',
        'revision' => 'cdbcc39d25588a6c0cce8c560ab9204ea4628695',
        'entry' => 'README.md',
        'profiles' => ['junior' => ['run it'], 'mid' => ['change it', 'test it'], 'senior' => ['review it']],
        'check' => ['command' => ['php', 'demo.php'], 'exit' => 0, 'stdout' => "paid\n"],
    ];

    private const array EVIDENCE = [
        'version' => 1,
        'scenario' => 'checkout',
        'revision' => 'cdbcc39d25588a6c0cce8c560ab9204ea4628695',
        'profile' => 'mid',
        'run' => ['command' => ['php', 'demo.php'], 'exit' => 0, 'stdout' => "paid\n"],
    ];

    #[Test]
    public function readsTheTasksOfOneProfileAndWritesThePacketWithoutTheExpectedRun(): void
    {
        $scenario = AdoptionScenarioReader::read(self::SCENARIO, 'mid');

        $this->assertSame(AdoptionProfile::Mid, $scenario->profile);
        $this->assertEquals(new AdoptionRun(['php', 'demo.php'], 0, "paid\n"), $scenario->expected);
        $this->assertSame([
            'version' => 1,
            'scenario' => 'checkout',
            'revision' => 'cdbcc39d25588a6c0cce8c560ab9204ea4628695',
            'profile' => 'mid',
            'entry' => 'README.md',
            'tasks' => ['change it', 'test it'],
        ], AdoptionPlanRecord::fields($scenario));
    }

    /**
     * @param array<string, mixed> $run
     * @param list<string>         $mismatches
     */
    #[Test]
    #[DataProvider('recordedRuns')]
    public function namesTheFieldsOfTheRecordedRunThatDiffer(array $run, string $comparison, array $mismatches): void
    {
        $scenario = AdoptionScenarioReader::read(self::SCENARIO, 'mid');
        $result = $scenario->compare(AdoptionEvidenceReader::read(['run' => [...self::EVIDENCE['run'], ...$run]] + self::EVIDENCE, $scenario));

        $this->assertSame($comparison, $result->verdict()->value);
        $this->assertSame([
            'version' => 1,
            'scenario' => 'checkout',
            'revision' => 'cdbcc39d25588a6c0cce8c560ab9204ea4628695',
            'profile' => 'mid',
            'comparison' => $comparison,
            'mismatches' => $mismatches,
            'provenance' => 'submitted-not-attested',
            'qualitative_review' => 'not-evaluated',
        ], AdoptionComparisonRecord::fields($result));
    }

    /** @return iterable<string, array{array<string, mixed>, string, list<string>}> */
    public static function recordedRuns(): iterable
    {
        yield 'the expected run' => [[], 'match', []];
        yield 'another command' => [['command' => ['php', 'other.php']], 'mismatch', ['command']];
        yield 'another exit status' => [['exit' => 1], 'mismatch', ['exit']];
        yield 'everything else' => [['command' => ['true'], 'exit' => 2, 'stdout' => ''], 'mismatch', ['command', 'exit', 'stdout']];
    }

    /** @param array<string, mixed> $changes */
    #[Test]
    #[DataProvider('invalidScenarios')]
    public function refusesAScenarioItCannotType(array $changes, string $profile, string $message): void
    {
        $this->expectException(InvalidAdoptionScenarioException::class);
        $this->expectExceptionMessage($message);

        AdoptionScenarioReader::read($changes + self::SCENARIO, $profile);
    }

    /** @return iterable<string, array{array<string, mixed>, string, string}> */
    public static function invalidScenarios(): iterable
    {
        yield 'another version' => [['version' => 2], 'mid', 'Unsupported scenario version or profile'];
        yield 'an unknown profile' => [[], 'principal', 'Unsupported scenario version or profile'];
        yield 'a blank id' => [['id' => ' '], 'mid', 'non-empty adoption scenario field'];
        yield 'a short revision' => [['revision' => 'cdbcc39'], 'mid', 'full Git SHA'];
        yield 'no tasks for the profile' => [['profiles' => ['junior' => ['run it']]], 'mid', 'non-empty string list'];
        yield 'an empty command' => [['check' => ['command' => []] + self::SCENARIO['check']], 'mid', 'non-empty string list'];
        yield 'an exit status in quotes' => [['check' => ['exit' => '0'] + self::SCENARIO['check']], 'mid', 'integer exit status'];
        yield 'no output' => [['check' => ['stdout' => null] + self::SCENARIO['check']], 'mid', 'stdout as a string'];
    }

    /** @param array<string, mixed> $changes */
    #[Test]
    #[DataProvider('invalidEvidence')]
    public function refusesEvidenceOfAnotherExerciseOrWithoutARun(array $changes, string $message, ?string $field): void
    {
        $scenario = AdoptionScenarioReader::read(self::SCENARIO, 'mid');

        try {
            AdoptionEvidenceReader::read($changes + self::EVIDENCE, $scenario);
            $this->fail('The evidence was accepted.');
        } catch (InvalidAdoptionEvidenceException $refusal) {
            $this->assertSame([$message, $field], [$refusal->getMessage(), $refusal->field]);
        }
    }

    /** @return iterable<string, array{array<string, mixed>, string, string|null}> */
    public static function invalidEvidence(): iterable
    {
        yield 'another version' => [['version' => '1'], 'Evidence does not match the requested version.', 'version'];
        yield 'another scenario' => [['scenario' => 'refund'], 'Evidence does not match the requested scenario.', 'scenario'];
        yield 'another revision' => [['revision' => str_repeat('a', 40)], 'Evidence does not match the requested revision.', 'revision'];
        yield 'another profile' => [['profile' => 'junior'], 'Evidence does not match the requested profile.', 'profile'];
        yield 'no run' => [['run' => null], 'Expected a non-empty string list for the recorded command.', null];
        yield 'an exit status in quotes' => [['run' => ['exit' => '0'] + self::EVIDENCE['run']], 'Expected a recorded integer exit status.', null];
        yield 'no output' => [['run' => ['stdout' => false] + self::EVIDENCE['run']], 'Expected recorded stdout as a string.', null];
    }
}
