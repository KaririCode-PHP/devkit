<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Integration;

use KaririCode\Devkit\Command\DocumentationQualityCommand;
use KaririCode\Devkit\Core\DocumentationQuality;
use KaririCode\Devkit\Documentation\QualityPolicy;
use KaririCode\Devkit\Exception\InvalidDocumentationCommandArgumentsException;
use KaririCode\Devkit\Tests\Integration\Support\KcodeTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;

#[CoversClass(DocumentationQualityCommand::class)]
#[CoversClass(DocumentationQuality::class)]
#[CoversClass(QualityPolicy::class)]
#[CoversClass(InvalidDocumentationCommandArgumentsException::class)]
final class DocumentationQualityTest extends KcodeTestCase
{
    #[Test]
    public function coverageUsesExactThresholdAndExcludesInternalDeclarations(): void
    {
        file_put_contents($this->projectRoot . '/src/Service.php', <<<'PHP'
            <?php
            /** Service. */
            class Service
            {
                /** @api */
                public function run(): void {}
                public function missing(): void {}
                /** @internal */
                public function hidden(): void {}
                private function secret(): void {}
            }
            PHP);

        $result = $this->kcode(['docs:coverage', '--min=66']);
        $this->assertSame(0, $result['exitCode'], $result['stdout'] . $result['stderr']);
        $report = json_decode($result['stdout'], true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame(3, $report['candidates']);
        $this->assertSame(2, $report['documented']);
        $this->assertSame(1, $report['undocumented']);
        $this->assertSame(66.67, $report['percentage']);
        $this->assertSame(['missing'], array_column($report['missing'], 'name'));
        $this->assertSame(1, $this->kcode(['docs:coverage', '--min=67'])['exitCode']);
        $this->assertSame(1, $this->kcode(['docs:coverage', '--min=101'])['exitCode']);
    }

    #[Test]
    public function emptyCoverageIsNotAutomaticallyOneHundredPercent(): void
    {
        $result = $this->kcode(['docs:coverage']);
        $this->assertSame(0, $result['exitCode'], $result['stdout'] . $result['stderr']);
        $report = json_decode($result['stdout'], true, 512, JSON_THROW_ON_ERROR);
        $this->assertNull($report['percentage']);
        $this->assertSame(1, $this->kcode(['docs:coverage', '--min=1'])['exitCode']);
    }

    #[Test]
    public function exampleGateRejectsInvalidSyntaxAndNeverExecutesExamples(): void
    {
        mkdir($this->projectRoot . '/examples', 0o700);
        file_put_contents($this->projectRoot . '/examples/safe.php', '<?php throw new \RuntimeException("must not execute");');
        file_put_contents($this->projectRoot . '/README.md', "# Demo\n~~~php\nreturn 1;\n~~~\n~~~php\n<?phpx echo 1;\n~~~\n");
        $result = $this->kcode(['docs:examples:verify']);
        $this->assertSame(0, $result['exitCode'], $result['stdout'] . $result['stderr']);
        $report = json_decode($result['stdout'], true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame(1, $report['parsed']);
        $this->assertSame(2, $report['fragments']);
        $this->assertSame(0, $report['invalid']);
        $this->assertSame(1, $this->kcode(['docs:examples:verify', '--require-complete'])['exitCode']);
        file_put_contents($this->projectRoot . '/examples/broken.php', '<?php echo ;');
        $result = $this->kcode(['docs:examples:verify']);
        $this->assertSame(1, $result['exitCode']);
        $report = json_decode($result['stdout'], true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame(1, $report['invalid']);
        $this->assertStringContainsString('examples/broken.php:1', $report['issues'][0]);
        $this->assertSame('', $this->composerCalls());
        $this->assertSame('', $this->dockerCalls());
    }

    #[Test]
    public function eachCommandPrintsItsUsageAndPurpose(): void
    {
        $helps = [
            'docs:coverage' => "Usage: kcode docs:coverage [--min=0..100]\n\nMeasure direct API candidate PHPDoc presence (host, JSON)\n",
            'docs:examples:verify' => "Usage: kcode docs:examples:verify [--require-complete]\n\nGate PHP example tokenizer syntax without execution (host, JSON)\n",
        ];

        foreach ($helps as $command => $help) {
            $result = $this->kcode([$command, '--help']);

            $this->assertSame(0, $result['exitCode'], $result['stderr']);
            $this->assertSame($help, $result['stdout'], $command);
        }
    }

    #[Test]
    public function exampleGateRefusesAnArgumentItDoesNotTake(): void
    {
        foreach ([['--strict'], ['--require-complete', '--require-complete']] as $arguments) {
            $result = $this->kcode(['docs:examples:verify', ...$arguments]);

            $this->assertSame(1, $result['exitCode'], implode(' ', $arguments));
            $this->assertSame('', $result['stdout']);
            $this->assertStringContainsString('Expected --require-complete or no arguments.', $result['stderr']);
        }
    }
}
