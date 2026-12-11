<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Command;

use InvalidArgumentException;
use KaririCode\Devkit\Core\Devkit;
use KaririCode\Devkit\Core\Specification;
use Override;
use RuntimeException;

/**
 * Exposes versioned quality scripts bundled with kcode in the target project.
 * A fixed allowlist prevents CLI input from selecting arbitrary executable files.
 * A script that applies rules of the KaririCode Specification, such as the
 * complexity budgets, gets the bundled specification manifest as its first
 * argument, once the manifest matches its pin.
 */
final class QualityScriptCommand extends AbstractCommand
{
    /**
     * Per command: the script, the description, whether it needs the toolchain, the synopsis of its arguments
     * and whether it reads the specification manifest.
     */
    private const array SCRIPTS = [
        'complexity' => ['complexity.php', 'Check architectural complexity budgets [source-dir [baseline.json]]', true, '[<source-dir> [<baseline.json>]]', true],
        'secret:scan' => ['secret-scan.php', 'Scan project files for credential patterns [--self-test]', false, '[--self-test]', false],
        'sbom' => ['sbom.php', 'Generate CycloneDX 1.5 from Composer locks [output]', false, '[<output>]', false],
        'coverage:evidence' => ['coverage-evidence.php', 'Export trusted PHPUnit line-coverage evidence', true, '<coverage.php> <repository> <revision> <run_id> <output.json>', false],
    ];

    /** @var array{string, string, bool, string, bool} */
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
        // selected resource, and the specification manifest a script reads, in
        // private temporary files, accessible in Docker when the project is
        // mounted at its host path.
        $manifest = $this->definition[4] ? Specification::bundled()->manifest : null;
        $files = [$this->materialize($directory, (string) file_get_contents(\dirname(__DIR__, 2) . '/resources/quality/' . $this->definition[0]))];

        try {
            if (null !== $manifest) {
                $files[] = $this->materialize($directory, $manifest);
            }

            return $executor->passthru(['php', ...$files, ...$arguments]);
        } finally {
            foreach ($files as $file) {
                unlink($file);
            }
        }
    }

    /** Write bytes to a new private file of the directory; nothing is left behind when that fails. */
    private function materialize(string $directory, string $bytes): string
    {
        $file = tempnam($directory, 'kcode-quality-');
        if (false === $file) {
            throw new RuntimeException('Cannot allocate quality-script file.');
        }

        $problem = match (true) {
            realpath(\dirname($file)) !== realpath($directory) => 'Quality-script allocation escaped its requested directory.',
            '' === $bytes || false === file_put_contents($file, $bytes) => 'Cannot materialize bundled quality script.',
            default => null,
        };
        if (null !== $problem) {
            unlink($file);

            throw new RuntimeException($problem);
        }

        return $file;
    }
}
