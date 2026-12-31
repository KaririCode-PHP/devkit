<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Integration\Support;

use PHPUnit\Framework\TestCase;
use PHPUnit\Metadata\Api\CodeCoverage as CoverageMetadata;
use PHPUnit\Runner\CodeCoverage;
use PHPUnit\TextUI\Configuration\Registry;
use RuntimeException;
use SebastianBergmann\CodeCoverage\Data\RawCodeCoverageData;
use SebastianBergmann\CodeCoverage\TestIdMissingException;

/**
 * Counts the coverage of a launcher process that a test starts, the way PHPUnit counts that of the
 * processes it isolates a test in: for the test that started it, and only in the code the test declares
 * it covers. Without it, the commands, which the integration tests run through `bin/kcode`, count as
 * untested.
 *
 * PHPUnit marks internal the class that holds the coverage of a run and the one that reads what a test
 * covers, and offers no public way to add coverage to a run. A release that changes them fails the tests
 * that start the launcher here, so the coverage is never lost without notice (ADR-022).
 */
final readonly class ChildCoverage
{
    private function __construct(
        private string $file,
        private bool $branchAndPath,
    ) {}

    /** Null when the run collects no coverage, or the required line driver is not loaded. */
    public static function start(string $directory): ?self
    {
        if (! CodeCoverage::instance()->isActive()) {
            return null;
        }
        $branchAndPath = Registry::get()->pathCoverage();
        if (! $branchAndPath && ! \extension_loaded('pcov')) {
            return null;
        }
        if ($branchAndPath && ! \extension_loaded('xdebug')) {
            throw new RuntimeException('Branch coverage of the launcher requires Xdebug.');
        }
        $file = tempnam($directory, 'kcode_coverage_');
        if (false === $file) {
            throw new RuntimeException('No file can hold the coverage of the launcher.');
        }

        return new self($file, $branchAndPath);
    }

    /** @return list<string> The options of `php` that make the launcher collect its coverage */
    public function options(): array
    {
        if ($this->branchAndPath) {
            return ['-d', 'pcov.enabled=0', '-d', 'xdebug.mode=coverage', '-d', 'auto_prepend_file=' . __DIR__ . '/coverage-prepend.php'];
        }

        return [
            '-d', 'pcov.enabled=1',
            '-d', 'pcov.directory=' . \dirname(__DIR__, 3) . '/src',
            '-d', 'auto_prepend_file=' . __DIR__ . '/coverage-prepend.php',
        ];
    }

    /** @return array<string, string> */
    public function environment(): array
    {
        return $this->branchAndPath
            ? ['KCODE_TEST_COVERAGE' => $this->file, 'KCODE_TEST_BRANCH_COVERAGE' => '1', 'XDEBUG_MODE' => 'coverage']
            : ['KCODE_TEST_COVERAGE' => $this->file, 'KCODE_TEST_BRANCH_COVERAGE' => ''];
    }

    /**
     * Adds what the process covered to the coverage of the running test, filtered by the code the test
     * covers and uses, as PHPUnit filters the coverage of the test itself.
     */
    public function finish(TestCase $test): void
    {
        $bytes = (string) file_get_contents($this->file);
        unlink($this->file);
        // A process that ends before PHP shuts down, or is killed, leaves no coverage.
        if ('' === $bytes) {
            return;
        }
        $raw = json_decode($bytes, true, 512, JSON_THROW_ON_ERROR);
        $coverage = $this->branchAndPath
            ? RawCodeCoverageData::fromXdebugWithPathCoverage($raw)
            : RawCodeCoverageData::fromXdebugWithoutPathCoverage($raw);
        $metadata = new CoverageMetadata();

        try {
            CodeCoverage::instance()->codeCoverage()->append(
                $coverage,
                null,
                true,
                null,
                $metadata->coversTargets($test::class, $test->name()),
                $metadata->usesTargets($test::class, $test->name()),
            );
        } catch (TestIdMissingException) {
            // PHPUnit collects no coverage for this test, as for one marked #[CoversNothing].
        }
    }
}
