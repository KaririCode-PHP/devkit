<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Performance;

use KaririCode\Devkit\Core\ProjectContext;
use KaririCode\Devkit\Performance\Benchmark;
use KaririCode\Devkit\Performance\BenchmarkPlan;
use KaririCode\Devkit\Performance\ComplexityLaneContext;
use KaririCode\Devkit\Performance\ComplexityLanesRecord;
use KaririCode\Devkit\Performance\RunMode;
use KaririCode\Devkit\Performance\Workload;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(ComplexityLanesRecord::class)]
#[CoversClass(ComplexityLaneContext::class)]
final class ComplexityLanesRecordTest extends TestCase
{
    #[Test]
    public function namesEveryLaneOfThePlan(): void
    {
        $plan = new BenchmarkPlan(['work' => new Benchmark('work', new Workload('/project/bench/work.php', [], 1))], [RunMode::Opcache, RunMode::Jit], 0.01);

        $this->assertSame(['lanes' => ['work/opcache', 'work/jit'], 'problem' => null, 'legacy' => null], ComplexityLanesRecord::fields($plan, $this->project()));
    }

    #[Test]
    public function describesTheWorkloadThatTheLegacyEntriesRestOn(): void
    {
        $workload = new Workload('/project/bench/parse.php', ['--nikic'], 2);
        $plan = new BenchmarkPlan([
            'parser' => new Benchmark('parser', $workload),
            'parser-nikic' => new Benchmark('parser-nikic', $workload, 'parser'),
        ], [RunMode::Jit], 0.02, 'perf/instructions.json');

        $this->assertSame([
            'lanes' => ['parser/jit', 'parser-nikic/jit'],
            'problem' => null,
            'legacy' => [
                'script' => 'bench/parse.php',
                'arguments' => ['--nikic'],
                'warmup' => 2,
                'reference' => 'parser',
                'baseline' => 'perf/instructions.json',
                'tolerance' => 0.02,
            ],
        ], ComplexityLanesRecord::fields($plan, $this->project()));
    }

    #[Test]
    public function aPlanThatIsRefusedOffersNoLaneAndSaysWhy(): void
    {
        $this->assertSame('{"lanes":[],"problem":null,"legacy":null}', ComplexityLaneContext::document($this->project()));

        $refused = json_decode(ComplexityLaneContext::document($this->project(['speed' => 1])), true, 4, JSON_THROW_ON_ERROR);
        $this->assertIsArray($refused);
        $this->assertSame(['lanes', 'problem', 'legacy'], array_keys($refused));
        $this->assertSame([], $refused['lanes']);
        $this->assertIsString($refused['problem']);
        $this->assertStringContainsString('speed', $refused['problem']);
        $this->assertNull($refused['legacy']);
    }

    /** @param array<string, mixed> $performance */
    private function project(array $performance = []): ProjectContext
    {
        return new ProjectContext(
            projectRoot: '/project',
            projectName: 'acme/project',
            namespace: 'Acme',
            phpVersion: '8.4',
            phpstanLevel: 9,
            psalmLevel: 1,
            sourceDirs: ['/project/src'],
            testDirs: [],
            excludeDirs: [],
            testSuites: [],
            coverageExclude: [],
            csFixerRules: [],
            rectorSets: [],
            toolVersions: [],
            performance: $performance,
        );
    }
}
