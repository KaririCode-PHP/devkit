<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Integration;

use const JSON_THROW_ON_ERROR;

use KaririCode\Devkit\Command\SpecificationCheckCommand;
use KaririCode\Devkit\Command\SpecificationCheckRequest;
use KaririCode\Devkit\Core\CheckOutcome;
use KaririCode\Devkit\Core\Specification;
use KaririCode\Devkit\Core\SpecificationAsvsMinimums;
use KaririCode\Devkit\Tests\Integration\Support\KcodeTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;

#[CoversClass(SpecificationCheckCommand::class)]
#[CoversClass(SpecificationCheckRequest::class)]
final class SpecificationCheckCommandTest extends KcodeTestCase
{
    #[Test]
    #[Group('fail-closed')]
    public function refusesRepositoryIdentityMismatch(): void
    {
        $this->writeConformingProject(Specification::bundled()->version);
        $result = $this->kcode(['spec:check', '--repository=KaririCode-PHP/database', '--json']);
        $document = json_decode($result['stdout'], true, 512, JSON_THROW_ON_ERROR);

        $this->assertSame(1, $result['exitCode']);
        $this->assertSame('KaririCode-PHP/database', $document['expected_repository']);
        $checks = array_column($document['checks'], null, 'check');
        $this->assertSame('failed', $checks['extra.kariricode.asvs.level']['status']);
    }

    #[Test]
    public function repositoryBoundCheckRequiresTheBundledMinimum(): void
    {
        $this->writeConformingProject(Specification::bundled()->version);
        $result = $this->kcode(['spec:check', '--json', '--repository=KaririCode-PHP/demo']);
        $document = json_decode($result['stdout'], true, 512, JSON_THROW_ON_ERROR);

        $status = Specification::bundled()->asvsMinimums instanceof SpecificationAsvsMinimums ? 'passed' : 'incomplete';
        $this->assertSame(Specification::bundled()->exitStatus->of(CheckOutcome::from($status)), $result['exitCode']);
        $this->assertSame('KaririCode-PHP/demo', $document['expected_repository']);
        $checks = array_column($document['checks'], null, 'check');
        $this->assertSame($status, $checks['extra.kariricode.asvs.level']['status']);
    }

    #[Test]
    #[Group('fail-closed')]
    public function refusesDuplicateExpectedRepository(): void
    {
        $result = $this->kcode(['spec:check', '--repository=KaririCode-PHP/demo', '--repository=KaririCode-PHP/database']);
        $this->assertSame(2, $result['exitCode']);
        $this->assertStringContainsString('Usage:', $result['stderr']);
    }

    #[Test]
    public function passesAComponentThatMeetsTheBundledSpecification(): void
    {
        $specification = Specification::bundled();
        $this->writeConformingProject($specification->version);
        $before = scandir($this->projectRoot);

        $result = $this->kcode(['spec:check']);

        $this->assertSame(0, $result['exitCode'], $result['stdout'] . $result['stderr']);
        $this->assertStringStartsWith(
            \sprintf("KaririCode Specification %s (%s), ARFA %s, from %s\n\n", $specification->version, $specification->status, $specification->arfaVersion, $specification->source()),
            $result['stdout'],
        );
        $this->assertStringContainsString("✓ extra.kariricode.arfa.level: ARFA {$specification->arfaVersion}, level 1 (", $result['stdout']);
        $this->assertStringEndsWith("\nspec:check: passed (8 passed, 0 warning(s), 0 failed, 0 incomplete)\n", $result['stdout']);
        $this->assertSame('', $result['stderr']);
        // It reads the project and writes nothing, not even the toolchain directory.
        $this->assertSame($before, scandir($this->projectRoot));
        $this->assertSame('', $this->composerCalls());
    }

    #[Test]
    public function printsOneJsonDocumentWithTheVerdictAndEveryCheck(): void
    {
        $specification = Specification::bundled();
        $this->writeConformingProject('0.0.1');

        $result = $this->kcode(['spec:check', '--json']);

        $this->assertSame(0, $result['exitCode'], $result['stdout'] . $result['stderr']);
        $document = json_decode($result['stdout'], true, 16, JSON_THROW_ON_ERROR);
        $this->assertIsArray($document);
        $this->assertSame(['schema_version', 'command', 'specification', 'status', 'exit_code', 'checks'], array_keys($document));
        $this->assertSame(['1.0', 'spec:check', 'passed', 0], [$document['schema_version'], $document['command'], $document['status'], $document['exit_code']]);
        $this->assertSame([
            'repository' => $specification->repository,
            'revision' => $specification->revision->digits,
            'version' => $specification->version,
            'status' => $specification->status,
            'arfa' => $specification->arfaVersion,
        ], $document['specification']);
        $this->assertIsArray($document['checks']);
        $this->assertCount(8, $document['checks']);
        $this->assertContains(
            ['check' => 'extra.kariricode.spec', 'status' => 'warning', 'message' => "verified against the specification 0.0.1; kcode checks against {$specification->version}"],
            $document['checks'],
        );
    }

    #[Test]
    public function failsAProjectWithoutDeclarationsOrCommittedConfiguration(): void
    {
        $result = $this->kcode(['spec:check']);

        $this->assertSame(Specification::bundled()->exitStatus->failed, $result['exitCode'], $result['stdout'] . $result['stderr']);
        $this->assertStringContainsString("✗ extra.kariricode.arfa.level: not declared; the specification requires it\n", $result['stdout']);
        $this->assertStringContainsString("✗ root_configs: kcode runs its generated configuration; set 'root_configs' => true in devkit.php\n", $result['stdout']);
        $this->assertStringEndsWith("\nspec:check: failed (0 passed, 1 warning(s), 7 failed, 0 incomplete)\n", $result['stdout']);
    }

    #[Test]
    public function isIncompleteWhenItCannotReadTheProject(): void
    {
        file_put_contents($this->projectRoot . '/composer.json', '{');

        $result = $this->kcode(['spec:check', '--json']);

        $this->assertSame(Specification::bundled()->exitStatus->incomplete, $result['exitCode'], $result['stdout'] . $result['stderr']);
        $document = json_decode($result['stdout'], true, 16, JSON_THROW_ON_ERROR);
        $this->assertIsArray($document);
        $this->assertSame('incomplete', $document['status']);
        $this->assertIsArray($document['checks']);
        $this->assertCount(1, $document['checks']);
        $this->assertSame(['composer.json', 'incomplete'], [$document['checks'][0]['check'], $document['checks'][0]['status']]);
    }

    #[Test]
    public function refusesAnArgumentItDoesNotTake(): void
    {
        $result = $this->kcode(['spec:check', '--strict']);

        $this->assertSame(2, $result['exitCode']);
        $this->assertSame('', $result['stdout']);
        $this->assertStringContainsString('Usage: kcode spec:check [--json] [--repository=<owner>/<name>]', $result['stderr']);
    }

    #[Test]
    public function printsItsHelpWithoutReadingTheProject(): void
    {
        $result = $this->kcode(['spec:check', '--help']);

        $this->assertSame(0, $result['exitCode'], $result['stdout'] . $result['stderr']);
        $this->assertSame("Usage: kcode spec:check [--json] [--repository=<owner>/<name>]\n\nCheck the declarations and the committed quality gate against the KaririCode Specification\n", $result['stdout']);
    }

    private function writeConformingProject(string $spec): void
    {
        $this->writeComposerJson([
            'name' => 'kariricode/demo',
            'require' => ['php' => '^8.4'],
            'autoload' => ['psr-4' => ['KaririCode\\Demo\\' => 'src/']],
            'extra' => ['kariricode' => ['arfa' => ['version' => Specification::bundled()->arfaVersion, 'level' => 1], 'asvs' => ['version' => '5.0', 'level' => 2], 'spec' => $spec]],
        ]);
        file_put_contents($this->projectRoot . '/devkit.php', "<?php\n\nreturn ['root_configs' => true];\n");
        file_put_contents($this->projectRoot . '/phpstan.neon', "parameters:\n    level: max\n    paths:\n        - src\n");
        file_put_contents($this->projectRoot . '/psalm.xml', "<?xml version=\"1.0\"?>\n<psalm errorLevel=\"1\">\n</psalm>\n");
        file_put_contents($this->projectRoot . '/.php-cs-fixer.dist.php', "<?php\n\nreturn (new PhpCsFixer\\Config())->setRules(['@PER-CS3x0' => true]);\n");
        file_put_contents($this->projectRoot . '/phpunit.xml.dist', "<?xml version=\"1.0\"?>\n<phpunit failOnRisky=\"true\" failOnWarning=\"true\" failOnNotice=\"true\" failOnDeprecation=\"true\">\n</phpunit>\n");
    }
}
