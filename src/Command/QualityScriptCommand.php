<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Command;

use InvalidArgumentException;

use const JSON_THROW_ON_ERROR;
use const JSON_UNESCAPED_SLASHES;

use KaririCode\Devkit\Core\Devkit;
use KaririCode\Devkit\Core\ProjectContext;
use KaririCode\Devkit\Core\Specification;
use KaririCode\Devkit\Exception\QualityScriptWorkspaceException;
use KaririCode\Devkit\Exception\UnknownQualityScriptException;
use KaririCode\Devkit\Performance\BenchmarkPlan;
use KaririCode\Devkit\Performance\InstructionGate;
use Override;

/**
 * Exposes versioned quality scripts bundled with kcode in the target project.
 * A fixed allowlist prevents CLI input from selecting arbitrary executable files.
 * A script that applies rules of the KaririCode Specification, such as the
 * complexity budgets, gets the bundled specification manifest as its first
 * argument, once the manifest matches its pin. The complexity script also gets
 * the lanes of the instruction gate that devkit.php declares, against which it
 * checks a baseline entry kept for a hot path (§13.5).
 */
final class QualityScriptCommand extends AbstractCommand
{
    /**
     * Per command: the script, the description, whether it needs the toolchain, the synopsis of its arguments,
     * whether it reads the specification manifest and whether it reads the lanes of the instruction gate.
     */
    private const array SCRIPTS = [
        'complexity' => ['complexity.php', 'Check architectural complexity budgets [source-dir [baseline.json]]', true, '[<source-dir> [<baseline.json>]]', true, true],
        'secret:scan' => ['secret-scan.php', 'Scan project files for credential patterns [--self-test]', false, '[--self-test]', false, false],
        'sbom' => ['sbom.php', 'Generate CycloneDX 1.5 from Composer locks [output]', false, '[<output>]', false, false],
        'config:providers' => ['config-providers.php', 'Check that the configuration each ConfigProvider declares agrees with itself [source-dir]', false, '[<source-dir>]', false, false],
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
    public function execute(Devkit $devkit, array $arguments): int
    {
        $executor = $devkit->executor();
        $context = $devkit->context();
        $directory = $executor->isContainerized() ? $context->devkitDir : sys_get_temp_dir();
        if (! is_dir($directory) && ! mkdir($directory, 0o700, true) && ! is_dir($directory)) {
            throw QualityScriptWorkspaceException::directoryUnavailable();
        }

        // The CLI cannot execute phar:// files directly. Materialize only the
        // selected resource, and the specification manifest and the lanes a
        // script reads, in private temporary files, accessible in Docker when
        // the project is mounted at its host path.
        $manifest = $this->definition[4] ? Specification::bundled()->manifest : null;
        $lanes = $this->definition[5] ? $this->lanes($context) : null;
        $files = [$this->materialize($directory, (string) file_get_contents(\dirname(__DIR__, 2) . '/resources/quality/' . $this->definition[0]))];

        try {
            foreach ([$manifest, $lanes] as $input) {
                if (null !== $input) {
                    $files[] = $this->materialize($directory, $input);
                }
            }

            return $executor->passthru(['php', ...$files, ...$arguments]);
        } finally {
            foreach ($files as $file) {
                unlink($file);
            }
        }
    }

    /**
     * The lanes of the instruction gate that devkit.php declares, each named as `kcode perf:cachegrind` names it
     * (`<benchmark>/<mode>`), as JSON: `{"lanes": [...], "problem": null}`. When the `performance` entry cannot
     * be read, the lanes are empty and `problem` says why; the script reports it only for an entry that needs a lane.
     */
    private function lanes(ProjectContext $context): string
    {
        try {
            $plan = BenchmarkPlan::fromArray($context->performance, $context->projectRoot, Specification::bundled()->performance);
            $lanes = [];
            foreach ($plan->benchmarks as $benchmark) {
                foreach ($plan->modes as $mode) {
                    $lanes[] = InstructionGate::lane($benchmark, $mode);
                }
            }
            $document = ['lanes' => $lanes, 'problem' => null];
        } catch (InvalidArgumentException $exception) {
            $document = ['lanes' => [], 'problem' => $exception->getMessage()];
        }

        return json_encode($document, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
    }

    /** Write bytes to a new private file of the directory; nothing is left behind when that fails. */
    private function materialize(string $directory, string $bytes): string
    {
        $file = tempnam($directory, 'kcode-quality-');
        if (false === $file) {
            throw QualityScriptWorkspaceException::fileAllocationFailed();
        }

        if (realpath(\dirname($file)) !== realpath($directory)) {
            unlink($file);

            throw QualityScriptWorkspaceException::fileOutsideDirectory();
        }
        if ('' === $bytes || false === file_put_contents($file, $bytes)) {
            unlink($file);

            throw QualityScriptWorkspaceException::materializationFailed();
        }

        return $file;
    }
}
