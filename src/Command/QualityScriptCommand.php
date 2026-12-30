<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Command;

use KaririCode\Devkit\Core\BundledFiles;
use KaririCode\Devkit\Core\Devkit;
use KaririCode\Devkit\Core\ProcessExecutor;
use KaririCode\Devkit\Core\Specification;
use KaririCode\Devkit\Exception\UnknownQualityScriptException;
use KaririCode\Devkit\Performance\ComplexityLaneContext;
use Override;

/**
 * Exposes versioned quality scripts bundled with kcode in the target project.
 * A fixed allowlist prevents CLI input from selecting arbitrary executable files.
 * A script that applies rules of the KaririCode Specification, such as the
 * complexity budgets, gets the bundled specification manifest as its first
 * argument, once the manifest matches its pin. The complexity script also gets
 * the lanes of the instruction gate that devkit.php declares, against which it
 * checks a baseline entry kept for a hot path (§13.5).
 *
 * @internal
 */
final class QualityScriptCommand extends AbstractCommand
{
    /**
     * Per command: the script, the description, whether it needs the toolchain, the synopsis of its arguments,
     * whether it reads the specification manifest and whether it reads the lanes of the instruction gate.
     */
    private const array SCRIPTS = [
        'complexity' => ['complexity.php', 'Check architectural complexity budgets [source-dir [baseline.json]]', true, '[<source-dir> [<baseline.json>]] [--json]', true, true],
        'secret:scan' => ['secret-scan.php', 'Scan project files for credential patterns [--self-test]', false, '[--self-test]', false, false],
        'sbom' => ['sbom.php', 'Generate CycloneDX 1.5 from Composer locks [output]', false, '[<output>]', false, false],
        'config:providers' => ['config-providers.php', 'Check that the configuration each ConfigProvider declares agrees with itself [source-dir]', false, '[<source-dir>] [--json]', false, false],
        'coverage:evidence' => ['coverage-evidence.php', 'Export trusted PHPUnit line-coverage evidence', true, '<coverage.php> <repository> <revision> <run_id> <output.json>', false, false],
    ];

    /** @var array{string, string, bool, string, bool, bool} */
    private readonly array $definition;

    public function __construct(private readonly string $commandName)
    {
        $this->definition = self::SCRIPTS[$commandName] ?? throw UnknownQualityScriptException::commandNotBundled();
    }

    #[Override]
    public function name(): string
    {
        return $this->commandName;
    }

    #[Override]
    public function description(): string
    {
        return $this->definition[1];
    }

    #[Override]
    protected function usage(): string
    {
        return 'kcode ' . $this->commandName . ' ' . $this->definition[3];
    }

    #[Override]
    public function requiresToolchain(): bool
    {
        return $this->definition[2];
    }

    #[Override]
    public function requiresContainer(): bool
    {
        return true;
    }

    #[Override]
    public function supportsJson(): bool
    {
        return \in_array($this->commandName, ['complexity', 'config:providers'], true);
    }

    /** @param list<string> $arguments */
    public function incomplete(array $arguments): int
    {
        return \in_array('--json', $arguments, true)
            ? $this->printToolReport($this->commandName, 2, [], [$this->commandName => 'Check could not complete. See standard error.'])
            : 2;
    }

    #[Override]
    public function execute(Devkit $devkit, array $arguments): int
    {
        $executor = $devkit->executor();
        $context = $devkit->context();
        // The specification manifest and the lanes, for the scripts that read them.
        $contents = [BundledFiles::script($this->definition[0])];
        if ($this->definition[4]) {
            $contents[] = Specification::bundled()->manifest;
        }
        if ($this->definition[5]) {
            $contents[] = ComplexityLaneContext::document($context);
        }

        if ('complexity' === $this->commandName) {
            $contents[] = BundledFiles::script('cognitive/CognitiveComplexity.php');
            $contents[] = BundledFiles::script('cognitive/LegacyCognitiveTransport.php');
        }

        return new BundledFiles($executor, $context)->with($contents, fn(array $files): int => $this->runScript($executor, [...$files, ...$arguments]));
    }

    /** @param list<string> $arguments */
    private function runScript(ProcessExecutor $executor, array $arguments): int
    {
        $json = $this->supportsJson() ? array_search('--json', $arguments, true) : false;
        if (false === $json) {
            $status = $executor->passthru(['php', ...$arguments]);

            return $this->supportsJson() ? self::checkStatus($status) : $status;
        }

        unset($arguments[$json]);
        $result = $executor->execute($this->commandName, ['php', ...array_values($arguments)]);

        return $this->printToolReport($this->commandName, self::checkStatus($result->exitCode), [$result]);
    }

    private static function checkStatus(int $status): int
    {
        return \in_array($status, [0, 1], true) ? $status : 2;
    }
}
