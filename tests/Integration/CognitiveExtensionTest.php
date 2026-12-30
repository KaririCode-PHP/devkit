<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Integration;

use KaririCode\Devkit\Configuration\CognitiveExtensionFile;
use KaririCode\Devkit\Configuration\CognitiveExtensionFileGenerator;
use KaririCode\Devkit\Tests\Integration\Support\KcodeTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

#[CoversClass(CognitiveExtensionFileGenerator::class)]
#[CoversClass(CognitiveExtensionFile::class)]
final class CognitiveExtensionTest extends KcodeTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $initial = $this->kcode(['init', '--skip-install']);
        self::assertSame(0, $initial['exitCode'], $initial['stderr']);
        foreach (CognitiveExtensionFile::cases() as $file) {
            $generated = $this->projectRoot . '/.kcode/cognitive/' . $file->value;
            self::assertFileExists($generated);
            if (\in_array($file, [CognitiveExtensionFile::Manifest, CognitiveExtensionFile::Lanes], true)) {
                self::assertJson((string) file_get_contents($generated));

                continue;
            }
            self::assertSame(
                hash_file('sha256', \dirname(__DIR__, 2) . '/resources/quality/cognitive/' . $file->value),
                hash_file('sha256', $generated),
            );
        }

        $phpstan = \dirname(__DIR__, 2) . '/.kcode/vendor/bin/phpstan';
        self::assertFileExists($phpstan, 'The governed PHPStan toolchain is required.');
        mkdir($this->projectRoot . '/.kcode/vendor/bin', 0o755, true);
        $launcher = $this->projectRoot . '/.kcode/vendor/bin/phpstan';
        file_put_contents($launcher, "#!/bin/sh\nexec php " . escapeshellarg($phpstan) . ' "$@"' . "\n");
        chmod($launcher, 0o755);
    }

    #[Test]
    public function checksTheFunctionBoundaryInTheConfiguredTestScope(): void
    {
        $code = "<?php\n";
        foreach ([14, 15, 16] as $score) {
            $code .= 'function fixture' . $score . '(bool $value): int { $count = 0; '
                . str_repeat('if ($value) { ++$count; }', $score) . " return \$count; }\n";
        }

        file_put_contents($this->projectRoot . '/tests/Unit/Fixture.php', $code);
        $this->configure();
        $result = $this->analyse();
        self::assertSame(1, $result['exitCode'], $result['stdout'] . $result['stderr']);
        self::assertStringContainsString('Reference cognitive complexity for fixture16 is 16, limit 15.', $result['stdout']);
        self::assertStringNotContainsString('complexity for fixture14', $result['stdout']);
        self::assertStringNotContainsString('complexity for fixture15', $result['stdout']);
        self::assertStringContainsString('"ignorable":false', $result['stdout']);
    }

    #[Test]
    #[DataProvider('classBoundaries')]
    public function preservesTheClassBoundaryWithoutFailingIndividualMethods(int $score, int $exit): void
    {
        $methods = '';
        for ($remaining = $score, $index = 0; $remaining > 0; ++$index) {
            $points = min(14, $remaining);
            $expression = implode(' && ', array_fill(0, $points + 1, '$value'));
            $methods .= 'function m' . $index . '(bool $value): bool { return ' . $expression . '; }';
            $remaining -= $points;
        }

        file_put_contents($this->projectRoot . '/src/Fixture.php', '<?php class Fixture {' . $methods . '}');
        $this->configure();
        $result = $this->analyse();
        self::assertSame($exit, $result['exitCode'], $result['stdout'] . $result['stderr']);
        self::assertStringNotContainsString('Reference cognitive complexity', $result['stdout']);
        if (1 === $exit) {
            self::assertStringContainsString('Legacy class complexity is 1001, limit 1000.', $result['stdout']);
        }
    }

    /** @return iterable<array{int, int}> */
    public static function classBoundaries(): iterable
    {
        yield [999, 0];
        yield [1000, 0];
        yield [1001, 1];
    }

    #[Test]
    public function refusesAnUnmigratedIndependentDependencyTreeControl(): void
    {
        file_put_contents($this->projectRoot . '/src/Fixture.php', '<?php class Fixture {}');
        $this->configure("        dependency_tree_types: [Fixture]\n");
        $result = $this->analyse();
        self::assertNotSame(0, $result['exitCode']);
        self::assertStringContainsString('unsupported dependency-tree selectors', $result['stdout'] . $result['stderr']);
    }

    #[Test]
    public function refusesAWeakenedMethodCeiling(): void
    {
        file_put_contents($this->projectRoot . '/src/Fixture.php', '<?php class Fixture {}');
        $this->configure(ceiling: 16);
        $result = $this->analyse();
        self::assertNotSame(0, $result['exitCode']);
        self::assertStringContainsString('ceiling must be between 1 and 15', $result['stdout'] . $result['stderr']);
    }

    private function configure(string $additional = '', int $ceiling = 15): void
    {
        file_put_contents($this->projectRoot . '/phpstan.neon', <<<NEON
            includes:
                - .kcode/cognitive/extension.neon
            parameters:
                level: 0
                paths: [src, tests/Unit]
                tmpDir: .kcode/analysis
                cognitive_complexity:
                    function: {$ceiling}
                    class: 1000
            {$additional}
            NEON);
    }

    /** @return array{exitCode: int, stdout: string, stderr: string} */
    private function analyse(): array
    {
        return $this->kcode(
            ['--no-docker', 'run', 'phpstan', 'analyse', '-c', 'phpstan.neon', '--no-progress', '--error-format=json'],
            environment: ['KCODE_NO_PROVISION' => '1'],
        );
    }
}
