<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Integration;

use const JSON_THROW_ON_ERROR;

use KaririCode\Devkit\Command\DocumentationKnowledgeCommand;
use KaririCode\Devkit\Core\DocumentationArtifactFiles;
use KaririCode\Devkit\Core\DocumentationKnowledgeFederation;
use KaririCode\Devkit\Core\DocumentationKnowledgeIntegrity;
use KaririCode\Devkit\Core\DocumentationReleaseIdentity;
use KaririCode\Devkit\Core\ProcessExecutor;
use KaririCode\Devkit\Documentation\ExportedInventoryProblem;
use KaririCode\Devkit\Tests\Integration\Support\KcodeTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

#[CoversClass(DocumentationArtifactFiles::class)]
#[CoversClass(DocumentationKnowledgeCommand::class)]
#[CoversClass(DocumentationKnowledgeFederation::class)]
#[CoversClass(DocumentationKnowledgeIntegrity::class)]
#[CoversClass(DocumentationReleaseIdentity::class)]
#[CoversClass(ExportedInventoryProblem::class)]
final class DocumentationKnowledgeTest extends KcodeTestCase
{
    #[Test]
    public function eachCommandDescribesWhatItDoes(): void
    {
        $catalog = json_decode($this->kcode(['--help', '--json'])['stdout'], true, 64, JSON_THROW_ON_ERROR);
        $this->assertIsArray($catalog);
        $this->assertIsArray($catalog['commands']);
        $descriptions = array_column($catalog['commands'], 'description', 'name');

        $this->assertSame('Inspect an exported knowledge artifact without executing source code (host, JSON)', $descriptions['docs:export:verify']);
        $this->assertSame('Build a cross-component index from admitted knowledge artifacts (host, JSON)', $descriptions['docs:federate']);
    }

    #[Test]
    public function verifiesAndFederatesExportsWithoutGuessingOwnership(): void
    {
        $this->writeComposerJson(['name' => 'acme/service', 'require' => ['php' => '^8.4']]);
        file_put_contents($this->projectRoot . '/README.md', "# Demo\n");
        file_put_contents($this->projectRoot . '/LICENSE', 'MIT');
        file_put_contents($this->projectRoot . '/src/Service.php', '<?php namespace Demo; class Service { public \Vendor\Contract $contract; }');
        $first = $this->kcode(['docs:export']);
        $this->assertSame(0, $first['exitCode'], $first['stdout'] . $first['stderr']);
        file_put_contents($this->projectRoot . '/first.json', $first['stdout']);
        $this->assertSame(0, $this->kcode(['docs:export:verify', 'first.json'])['exitCode']);
        $this->assertSame(1, $this->kcode(['docs:export:verify', '--publication', 'first.json'])['exitCode']);

        $this->writeComposerJson(['name' => 'vendor/contract', 'require' => ['php' => '^8.4']]);
        file_put_contents($this->projectRoot . '/src/Service.php', '<?php namespace Vendor; interface Contract {}');
        $second = $this->kcode(['docs:export']);
        $this->assertSame(0, $second['exitCode'], $second['stdout'] . $second['stderr']);
        file_put_contents($this->projectRoot . '/second.json', $second['stdout']);
        $result = $this->kcode(['docs:federate', 'first.json', 'second.json']);
        $this->assertSame(0, $result['exitCode'], $result['stdout'] . $result['stderr']);
        $report = json_decode($result['stdout'], true, 512, JSON_THROW_ON_ERROR);
        $this->assertCount(2, $report['components']);
        $this->assertSame('1.1', $report['schemaVersion']);
        $this->assertSame([['from' => 'acme/service', 'to' => 'vendor/contract', 'references' => 1]], $report['componentGraph']['edges']);
        $this->assertSame([], $report['componentGraph']['cycles']);
        $this->assertSame('cross-component', $report['dependencies'][0]['status']);
        $this->assertSame('vendor/contract', $report['dependencies'][0]['target']['package']);
        $this->assertSame(1, $this->kcode(['docs:federate', 'first.json', 'first.json'])['exitCode']);
        $tampered = json_decode($first['stdout'], true, 512, JSON_THROW_ON_ERROR);
        $tampered['sections']['declarations']['symbols'][0]['name'] = 'Tampered';
        file_put_contents($this->projectRoot . '/first.json', json_encode($tampered, JSON_THROW_ON_ERROR));
        $this->assertSame(1, $this->kcode(['docs:export:verify', 'first.json'])['exitCode']);
    }

    #[Test]
    public function bindsPublicationAdmissionToMatchingLocalReleaseTag(): void
    {
        $executor = new ProcessExecutor($this->projectRoot);
        if (! $executor->execute('git', ['git', '--version'], false)->success) {
            $this->markTestSkipped('Git unavailable.');
        }
        file_put_contents($this->projectRoot . '/README.md', "# Demo\n");
        file_put_contents($this->projectRoot . '/LICENSE', 'MIT');
        foreach ([
            ['init'],
            ['add', 'composer.json', 'README.md', 'LICENSE'],
            ['-c', 'user.name=Test', '-c', 'user.email=test@example.invalid', '-c', 'commit.gpgsign=false', 'commit', '-m', 'Fixture'],
            ['tag', 'v1.2.3'],
        ] as $arguments) {
            $result = $executor->execute('git', ['git', ...$arguments], false);
            $this->assertTrue($result->success, $result->stderr);
        }
        $result = $this->kcode(['docs:export', '--release=v1.2.3']);
        $this->assertSame(0, $result['exitCode'], $result['stdout'] . $result['stderr']);
        file_put_contents($this->projectRoot . '/release.json', $result['stdout']);
        $this->assertSame(0, $this->kcode(['docs:export:verify', '--publication', 'release.json'])['exitCode']);
        $this->assertSame(0, $this->kcode(['docs:federate', '--publication', 'release.json'])['exitCode']);
        $this->assertSame(1, $this->kcode(['docs:export', '--release=v9.9.9'])['exitCode']);
    }

    /**
     * Each {root} stands for the project directory.
     *
     * @param non-empty-list<string> $arguments
     */
    #[Test]
    #[DataProvider('refusedArguments')]
    public function refusesArgumentsThatDoNotNameReadableArtifacts(array $arguments, string $message): void
    {
        file_put_contents($this->projectRoot . '/first.json', '{}');
        file_put_contents($this->projectRoot . '/second.json', '{}');
        $root = $this->projectRoot;

        $result = $this->kcode(array_map(static fn(string $argument): string => str_replace('{root}', $root, $argument), $arguments));

        $this->assertSame([2, '', '✗ ' . str_replace('{root}', $root, $message) . "\n"], [$result['exitCode'], $result['stdout'], $result['stderr']]);
    }

    /** @return iterable<string, array{non-empty-list<string>, string}> */
    public static function refusedArguments(): iterable
    {
        $paths = 'Expected knowledge artifact file paths.';
        $unreadable = 'Cannot read knowledge artifact';

        yield 'nothing to verify' => [['docs:export:verify'], $paths];
        yield 'only --publication to verify' => [['docs:export:verify', '--publication'], $paths];
        yield 'two artifacts to verify' => [['docs:export:verify', 'first.json', 'second.json'], $paths];
        yield 'two missing artifacts to verify' => [['docs:export:verify', '--publication', 'missing.json', 'other.json'], $paths];
        yield 'nothing to federate' => [['docs:federate'], $paths];
        yield 'only --publication to federate' => [['docs:federate', '--publication'], $paths];
        yield 'a missing artifact' => [['docs:export:verify', '{root}/missing.json'], $unreadable . ': {root}/missing.json'];
        yield 'a second --publication' => [['docs:export:verify', '--publication', '--publication'], $unreadable . ': --publication'];
        yield 'a directory' => [['docs:federate', 'first.json', '{root}'], $unreadable . ': {root}'];
        yield 'a missing artifact after a readable one' => [['docs:federate', '--publication', 'first.json', 'missing.json'], $unreadable . ': missing.json'];
    }

    #[Test]
    public function eachCommandPrintsItsUsage(): void
    {
        $helps = [
            'docs:export:verify' => "Usage: kcode docs:export:verify [--publication] FILE\n\nInspect an exported knowledge artifact without executing source code (host, JSON)\n",
            'docs:federate' => "Usage: kcode docs:federate [--publication] FILE [FILE...]\n\nBuild a cross-component index from admitted knowledge artifacts (host, JSON)\n",
        ];

        foreach ($helps as $command => $help) {
            $result = $this->kcode([$command, '--help']);

            $this->assertSame(0, $result['exitCode'], $result['stderr']);
            $this->assertSame($help, $result['stdout'], $command);
        }
    }
}
