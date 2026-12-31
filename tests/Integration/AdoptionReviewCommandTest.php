<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Integration;

use const JSON_THROW_ON_ERROR;

use KaririCode\Devkit\Command\AdoptionReviewCommand;
use KaririCode\Devkit\Command\AdoptionReviewRequest;
use KaririCode\Devkit\Core\AdoptionComparison;
use KaririCode\Devkit\Core\AdoptionComparisonRecord;
use KaririCode\Devkit\Core\AdoptionEvidenceReader;
use KaririCode\Devkit\Core\AdoptionPlanRecord;
use KaririCode\Devkit\Core\AdoptionRun;
use KaririCode\Devkit\Core\AdoptionScenario;
use KaririCode\Devkit\Core\AdoptionScenarioReader;
use KaririCode\Devkit\Tests\Integration\Support\KcodeTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;

#[CoversClass(AdoptionReviewCommand::class)]
#[CoversClass(AdoptionComparison::class)]
#[CoversClass(AdoptionComparisonRecord::class)]
#[CoversClass(AdoptionEvidenceReader::class)]
#[CoversClass(AdoptionPlanRecord::class)]
#[CoversClass(AdoptionRun::class)]
#[CoversClass(AdoptionScenario::class)]
#[CoversClass(AdoptionScenarioReader::class)]
#[CoversClass(AdoptionReviewRequest::class)]
final class AdoptionReviewCommandTest extends KcodeTestCase
{
    private const string SCENARIO = __DIR__ . '/../../examples/adoption-review/checkout.json';
    private const string SHA = 'cdbcc39d25588a6c0cce8c560ab9204ea4628695';

    #[Test]
    public function explainsTheExerciseAndRefusesAmbiguousArguments(): void
    {
        self::assertStringContainsString('blind adoption exercise', $this->kcode(['--help', '--json'])['stdout']);
        $help = $this->kcode(['adoption:review', '--help']);
        self::assertStringContainsString('adoption:review plan', $help['stdout']);
        self::assertStringContainsString('adoption:review check', $help['stdout']);
        self::assertStringContainsString('never starts an agent', $help['stdout']);
        foreach ([[], ['check', self::SCENARIO, 'junior'], ['plan', self::SCENARIO, 'junior', 'extra']] as $arguments) {
            $result = $this->kcode(['adoption:review', ...$arguments]);
            self::assertSame(2, $result['exitCode']);
            self::assertStringContainsString('for usage', $result['stderr']);
        }
    }

    #[Test]
    public function refusesMalformedScenariosAndRecordedRunsInsteadOfCoercingThem(): void
    {
        $scenario = json_decode((string) file_get_contents(self::SCENARIO), associative: true, flags: JSON_THROW_ON_ERROR);
        $path = $this->projectRoot . '/scenario.json';
        foreach ([
            [['id' => ' '], 'non-empty adoption scenario field'],
            [['revision' => 'abcd'], 'full Git SHA'],
            [['profiles' => ['junior' => ['']]], 'non-empty string list'],
            [['check' => [...$scenario['check'], 'exit' => '0']], 'integer exit status'],
            [['check' => [...$scenario['check'], 'stdout' => null]], 'stdout as a string'],
        ] as [$override, $reason]) {
            file_put_contents($path, json_encode([...$scenario, ...$override], JSON_THROW_ON_ERROR));
            $result = $this->kcode(['adoption:review', 'plan', $path, 'junior']);
            self::assertSame(2, $result['exitCode']);
            self::assertStringContainsString($reason, $result['stderr']);
        }
        foreach (['exit' => '0', 'stdout' => false] as $field => $bad) {
            $evidence = $this->evidence();
            $evidence['run'][$field] = $bad;
            $result = $this->compare($evidence);
            self::assertSame(2, $result['exitCode']);
            self::assertStringContainsString('recorded', $result['stderr']);
        }
    }

    #[Test]
    public function printsBlindPacketsWithoutPreparingTheToolchain(): void
    {
        foreach (['junior', 'mid', 'senior'] as $profile) {
            $run = $this->kcode(['adoption:review', 'plan', self::SCENARIO, $profile]);
            $this->assertSame(0, $run['exitCode'], $run['stderr']);
            $packet = json_decode($run['stdout'], true, 32, JSON_THROW_ON_ERROR);
            $this->assertSame($profile, $packet['profile']);
            $this->assertSame(self::SHA, $packet['revision']);
            $this->assertNotEmpty($packet['tasks']);
            $this->assertStringNotContainsString('paid 2500', $run['stdout']);
            $this->assertArrayNotHasKey('check', $packet);
        }
        $this->assertDirectoryDoesNotExist($this->projectRoot . '/.kcode');
    }

    #[Test]
    public function distinguishesMatchingAndWrongEvidenceWithoutExecutingAnything(): void
    {
        $run = $this->compare($this->evidence());
        $this->assertSame(0, $run['exitCode'], $run['stderr']);
        $report = json_decode($run['stdout'], true, 32, JSON_THROW_ON_ERROR);
        $this->assertSame('match', $report['comparison']);
        $this->assertSame('submitted-not-attested', $report['provenance']);
        $this->assertSame('not-evaluated', $report['qualitative_review']);

        $negative = $this->evidence();
        $negative['run'] = ['command' => ['touch', 'unexpected'], 'exit' => 9, 'stdout' => "paid 2500\npaid 2500\nconflict -\n"];
        $run = $this->compare($negative);
        $this->assertSame(1, $run['exitCode'], $run['stderr']);
        $report = json_decode($run['stdout'], true, 32, JSON_THROW_ON_ERROR);
        $this->assertSame(['command', 'exit', 'stdout'], $report['mismatches']);
        $this->assertFileDoesNotExist($this->projectRoot . '/unexpected');
    }

    #[Test]
    public function refusesAnUnrelatedRevisionOrMalformedDocuments(): void
    {
        $wrong = $this->evidence();
        $wrong['revision'] = str_repeat('a', 40);
        $run = $this->compare($wrong);
        $this->assertSame(2, $run['exitCode']);
        $this->assertStringContainsString('requested revision', $run['stderr']);
        $this->assertSame('', $run['stdout']);

        $run = $this->kcode(['adoption:review', 'plan', 'file://' . self::SCENARIO, 'junior']);
        $this->assertSame(2, $run['exitCode']);
        $this->assertStringContainsString('local JSON file', $run['stderr']);

        $run = $this->kcode(['adoption:review', 'check', self::SCENARIO, 'junior', 'missing.json']);
        $this->assertSame([2, '', "✗ Expected a local JSON file.\n"], [$run['exitCode'], $run['stdout'], $run['stderr']]);

        $run = $this->kcode(['adoption:review', 'plan', self::SCENARIO, 'unknown']);
        $this->assertSame(2, $run['exitCode']);
        $this->assertStringContainsString('Unsupported scenario version or profile', $run['stderr']);

        $bad = $this->projectRoot . '/bad.json';
        foreach (['{' => 'Syntax error', '[1]' => 'Expected a JSON object.'] as $document => $reason) {
            file_put_contents($bad, $document);
            $run = $this->kcode(['adoption:review', 'plan', $bad, 'junior']);
            $this->assertSame([2, '', "✗ {$reason}\n"], [$run['exitCode'], $run['stdout'], $run['stderr']]);
        }

        file_put_contents($bad, str_repeat(' ', 262145));
        $run = $this->kcode(['adoption:review', 'plan', $bad, 'junior']);
        $this->assertSame(2, $run['exitCode']);
        $this->assertStringContainsString('larger than 256 KiB', $run['stderr']);
    }

    /** @return array<string, mixed> */
    private function evidence(): array
    {
        return [
            'version' => 1,
            'scenario' => 'kariricode-checkout',
            'revision' => self::SHA,
            'profile' => 'junior',
            'run' => ['command' => ['php', 'demo/checkout.php'], 'exit' => 0, 'stdout' => "paid 2500\nreplayed 2500\nconflict -\n"],
        ];
    }

    /**
     * @param array<string, mixed> $evidence
     *
     * @return array{exitCode: int, stdout: string, stderr: string}
     */
    private function compare(array $evidence): array
    {
        $path = $this->projectRoot . '/evidence.json';
        file_put_contents($path, json_encode($evidence, JSON_THROW_ON_ERROR));

        return $this->kcode(['adoption:review', 'check', self::SCENARIO, 'junior', $path]);
    }
}
