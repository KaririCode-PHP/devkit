<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Command;

use InvalidArgumentException;
use KaririCode\Devkit\Core\Devkit;
use Override;
use RuntimeException;

/**
 * Exposes versioned quality scripts bundled with kcode in the target project.
 * A fixed allowlist prevents CLI input from selecting arbitrary executable files.
 */
final class QualityScriptCommand extends AbstractCommand
{
    /** Per command: the script, the description, whether it needs the toolchain, and the synopsis of its arguments. */
    private const array SCRIPTS = [
        'complexity' => ['complexity.php', 'Check architectural complexity budgets [source-dir [baseline.json]]', true, '[<source-dir> [<baseline.json>]]'],
        'secret:scan' => ['secret-scan.php', 'Scan project files for credential patterns [--self-test]', false, '[--self-test]'],
        'sbom' => ['sbom.php', 'Generate CycloneDX 1.5 from Composer locks [output]', false, '[<output>]'],
        'coverage:evidence' => ['coverage-evidence.php', 'Export trusted PHPUnit line-coverage evidence', true, '<coverage.php> <repository> <revision> <run_id> <output.json>'],
    ];

    /** @var array{string, string, bool, string} */
    private readonly array $definition;

    public function __construct(private readonly string $commandName)
    {
        $this->definition = self::SCRIPTS[$commandName] ?? throw new InvalidArgumentException('Unknown bundled quality command.');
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
            throw new RuntimeException('Cannot create quality-script directory.');
        }

        // The CLI cannot execute phar:// files directly. Materialize only the
        // selected resource in a private temporary file, accessible in Docker
        // when the project is mounted at its host path.
        $resource = \dirname(__DIR__, 2) . '/resources/quality/' . $this->definition[0];
        $script = tempnam($directory, 'kcode-quality-');
        if (false === $script) {
            throw new RuntimeException('Cannot allocate quality-script file.');
        }

        try {
            if (realpath(\dirname($script)) !== realpath($directory)) {
                throw new RuntimeException('Quality-script allocation escaped its requested directory.');
            }

            if (! copy($resource, $script)) {
                throw new RuntimeException('Cannot materialize bundled quality script.');
            }

            return $executor->passthru(['php', $script, ...$arguments]);
        } finally {
            unlink($script);
        }
    }
}
