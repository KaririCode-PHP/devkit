<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Runner;

use FilesystemIterator;
use KaririCode\Devkit\Contract\ToolRunner;
use KaririCode\Devkit\Core\BundledFiles;
use KaririCode\Devkit\Core\ProcessExecutor;
use KaririCode\Devkit\Core\ProjectContext;
use KaririCode\Devkit\ValueObject\QualityTool;
use KaririCode\Devkit\ValueObject\ToolResult;
use Override;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

/**
 * Runs the check of `kcode config:providers` as a step of `kcode quality`: whether what each ConfigProvider of the
 * project declares agrees with itself (KaririCode Specification §31.1).
 *
 * The step applies to a project with a source file that implements the contract. Reading the files decides
 * that, without running them; the check itself then runs project code in its own process, as PHPUnit does.
 * Exit code 1 is a disagreement and 2 a provider that could not be asked: neither is a pass.
 *
 * @internal
 *
 * @since 1.12.0
 */
final readonly class ConfigProvidersRunner implements ToolRunner
{
    /** `implements … ConfigProvider`, or an import of the contract under another name. */
    private const string DECLARATION = '/\bimplements\b[^{;]*\bConfigProvider\b|\bConfigProvider\s+as\s/';

    public function __construct(private ProcessExecutor $executor, private ProjectContext $context) {}

    #[Override]
    public function tool(): QualityTool
    {
        return QualityTool::ConfigProviders;
    }

    /** Whether the project declares a provider. The script needs no binary: kcode bundles it. */
    #[Override]
    public function isAvailable(): bool
    {
        return [] !== $this->directories();
    }

    /** @param list<string> $arguments */
    #[Override]
    public function run(array $arguments = []): ToolResult
    {
        $results = array_map(
            fn(string $directory): ToolResult => new BundledFiles($this->executor, $this->context)->with(
                [BundledFiles::script('config-providers.php')],
                fn(array $files): ToolResult => $this->executor->execute($this->tool()->value, ['php', ...$files, $directory, ...$arguments]),
            ),
            $this->directories(),
        );

        return new ToolResult(
            toolName: $this->tool()->value,
            exitCode: max([0, ...array_column($results, 'exitCode')]),
            stdout: implode('', array_column($results, 'stdout')),
            stderr: implode('', array_column($results, 'stderr')),
            elapsedSeconds: array_sum(array_column($results, 'elapsedSeconds')),
            timedOut: array_any($results, static fn(ToolResult $result): bool => $result->timedOut),
        );
    }

    /** @return list<string> the source directories with a provider, relative to the project */
    private function directories(): array
    {
        return array_values(array_filter($this->context->relativeSourceDirs(), fn(string $directory): bool => $this->declares($this->context->rootPath($directory))));
    }

    private function declares(string $directory): bool
    {
        if (! is_dir($directory)) {
            return false;
        }

        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS));

        for ($files->rewind(); $files->valid(); $files->next()) {
            if ($this->declaresFile($files->current())) {
                return true;
            }
        }

        return false;
    }

    /** A file that cannot be read may declare one, so the check runs and says that it could not complete. */
    private function declaresFile(mixed $file): bool
    {
        if (! $file instanceof SplFileInfo || ! $file->isFile() || 'php' !== $file->getExtension()) {
            return false;
        }
        $source = @file_get_contents($file->getPathname());

        return false === $source || 1 === preg_match(self::DECLARATION, $source);
    }
}
