<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Integration;

use KaririCode\Devkit\Command\DocumentationPolicyCommand;
use KaririCode\Devkit\Core\DocumentationReferences;
use KaririCode\Devkit\Core\ProcessExecutor;
use KaririCode\Devkit\Documentation\QualityPolicy;
use KaririCode\Devkit\Tests\Integration\Support\KcodeTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

#[CoversClass(DocumentationPolicyCommand::class)]
#[CoversClass(DocumentationReferences::class)]
#[CoversClass(QualityPolicy::class)]
final class DocumentationPolicyTest extends KcodeTestCase
{
    #[Test]
    public function checksSimpleAnchorsAndAggregatesIndependentGates(): void
    {
        mkdir($this->projectRoot . '/docs', 0o700);
        file_put_contents($this->projectRoot . '/LICENSE', 'Example license');
        file_put_contents($this->projectRoot . '/README.md', "# Demo\n[Local](#demo)\n[Second](docs/guide.md#topic-1)\n[Broken](docs/guide.md#missing)\n");
        file_put_contents($this->projectRoot . '/docs/guide.md', "# Guide\n## Topic\n## Topic\n~~~php\n<?php echo 1;\n~~~\n");
        file_put_contents($this->projectRoot . '/src/Service.php', '<?php /** Service. */ class Service {}');
        $result = $this->kcode(['docs:references']);
        $this->assertSame(1, $result['exitCode'], $result['stdout'] . $result['stderr']);
        $report = json_decode($result['stdout'], true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame(3, $report['checked']);
        $this->assertCount(1, $report['issues']);
        $this->assertStringContainsString('#missing', $report['issues'][0]);

        $result = $this->kcode(['docs:quality', '--min=100', '--require-complete']);
        $this->assertSame(1, $result['exitCode'], $result['stdout'] . $result['stderr']);
        $report = json_decode($result['stdout'], true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame(['references'], $report['failed']);
        $this->assertFalse($report['passed']);
        file_put_contents($this->projectRoot . '/README.md', "# Demo\n[Local](#demo)\n");
        $result = $this->kcode(['docs:quality', '--min=100', '--require-complete']);
        $this->assertSame(0, $result['exitCode'], $result['stdout'] . $result['stderr']);
        $this->assertTrue(json_decode($result['stdout'], true, 512, JSON_THROW_ON_ERROR)['passed']);
    }

    #[Test]
    public function addsTheProvenanceGateOnlyOnRequest(): void
    {
        $executor = new ProcessExecutor($this->projectRoot);
        if (! $executor->execute('git', ['git', '--version'], false)->success) {
            $this->markTestSkipped('Git unavailable.');
        }
        file_put_contents($this->projectRoot . '/README.md', "# Demo\n[Broken](#missing)\n");
        file_put_contents($this->projectRoot . '/LICENSE', 'MIT');
        foreach ([
            ['init'],
            ['add', 'composer.json', 'README.md', 'LICENSE'],
            ['-c', 'user.name=Test', '-c', 'user.email=test@example.invalid', '-c', 'commit.gpgsign=false', 'commit', '-m', 'Fixture'],
        ] as $arguments) {
            $result = $executor->execute('git', ['git', ...$arguments], false);
            $this->assertTrue($result->success, $result->stderr);
        }
        file_put_contents($this->projectRoot . '/LICENSE', 'Changed license');

        $result = $this->kcode(['docs:quality']);
        $this->assertSame(1, $result['exitCode'], $result['stdout'] . $result['stderr']);
        $report = json_decode($result['stdout'], true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame(['structure', 'lint', 'references', 'coverage', 'examples'], array_keys($report['checks']));
        $this->assertSame(['references'], $report['failed']);

        $result = $this->kcode(['docs:quality', '--provenance', '--min=100']);
        $this->assertSame(1, $result['exitCode'], $result['stdout'] . $result['stderr']);
        $report = json_decode($result['stdout'], true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame(['structure', 'lint', 'references', 'coverage', 'examples', 'provenance'], array_keys($report['checks']));
        $this->assertSame(['references', 'coverage', 'provenance'], $report['failed']);
        $this->assertSame(['Source does not match revision: LICENSE'], $report['checks']['provenance']['issues']);
    }

    /** @param non-empty-list<string> $arguments */
    #[Test]
    #[DataProvider('refusedArguments')]
    public function refusesAnUnexpectedArgumentBeforeItChecksAnything(array $arguments, string $message): void
    {
        $result = $this->kcode($arguments);

        $this->assertSame([1, '', '✗ ' . $message . "\n"], [$result['exitCode'], $result['stdout'], $result['stderr']]);
    }

    /** @return iterable<string, array{non-empty-list<string>, string}> */
    public static function refusedArguments(): iterable
    {
        $policy = 'Unexpected or duplicate documentation policy argument';

        yield 'an argument of the reference check' => [['docs:references', '--min=80'], 'Unexpected reference check arguments.'];
        yield 'a second minimum' => [['docs:quality', '--min=80', '--min=90'], $policy . ': --min=90'];
        yield 'a second --require-complete' => [['docs:quality', '--require-complete', '--provenance', '--require-complete'], $policy . ': --require-complete'];
        yield 'a second --provenance' => [['docs:quality', '--provenance', '--min=0', '--provenance'], $policy . ': --provenance'];
        yield 'a minimum over 100' => [['docs:quality', '--min=101'], $policy . ': --min=101'];
        yield 'a minimum with a leading zero' => [['docs:quality', '--min=050'], $policy . ': --min=050'];
        yield 'an empty minimum' => [['docs:quality', '--min='], $policy . ': --min='];
        yield 'a minimum of four digits' => [['docs:quality', '--min=1000'], $policy . '.'];
        yield 'an unknown argument after the valid ones' => [['docs:quality', '--min=100', '--require-complete', '--provenance', 'extra'], $policy . '.'];
        yield 'an option with a value' => [['docs:quality', '--token=value'], $policy . '.'];
    }

    #[Test]
    public function eachCommandPrintsItsUsageAndPurpose(): void
    {
        $helps = [
            'docs:references' => "Usage: kcode docs:references\n\nCheck bounded Markdown anchors (host, JSON)\n",
            'docs:quality' => "Usage: kcode docs:quality [--min=0..100] [--require-complete] [--provenance]\n\nAggregate opt-in documentation quality gates (host, JSON)\n",
        ];

        foreach ($helps as $command => $help) {
            $result = $this->kcode([$command, '--help']);

            $this->assertSame(0, $result['exitCode'], $result['stderr']);
            $this->assertSame($help, $result['stdout'], $command);
        }
    }
}
