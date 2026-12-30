<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

use Closure;
use KaririCode\Devkit\Exception\QualityScriptWorkspaceException;
use KaririCode\Devkit\Security\Workspace;

/**
 * Gives a PHP process the quality scripts kcode bundles. The CLI cannot execute phar:// files directly, so
 * each content goes to a private temporary file, in `.kcode/` when the tools run in Docker, where the project
 * is mounted at its host path, and is removed when the work ends.
 *
 * @internal
 *
 * @since 1.12.0
 */
final readonly class BundledFiles
{
    public function __construct(private ProcessExecutor $executor, private ProjectContext $context) {}

    public static function script(string $name): string
    {
        $contents = @file_get_contents(\dirname(__DIR__, 2) . '/resources/quality/' . $name);

        return false === $contents ? throw QualityScriptWorkspaceException::materializationFailed() : $contents;
    }

    /**
     * @template T
     *
     * @param list<string>             $contents
     * @param Closure(list<string>): T $work     receives the paths, in the order of the contents
     *
     * @return T
     */
    public function with(array $contents, Closure $work): mixed
    {
        $directory = $this->executor->isContainerized() ? $this->context->devkitDir : sys_get_temp_dir();
        if (! is_dir($directory) && ! @mkdir($directory, Workspace::OWNER_ONLY, true) && ! is_dir($directory)) {
            throw QualityScriptWorkspaceException::directoryUnavailable();
        }
        $files = [];

        try {
            foreach ($contents as $bytes) {
                $files[] = $this->materialize($directory, $bytes);
            }

            return $work($files);
        } finally {
            foreach ($files as $file) {
                @unlink($file);
            }
        }
    }

    /** Write bytes to a new private file of the directory; nothing is left behind when that fails. */
    private function materialize(string $directory, string $bytes): string
    {
        $file = @tempnam($directory, 'kcode-quality-');
        if (false === $file) {
            throw QualityScriptWorkspaceException::fileAllocationFailed();
        }

        if (realpath(\dirname($file)) !== realpath($directory)) {
            @unlink($file);

            throw QualityScriptWorkspaceException::fileOutsideDirectory();
        }
        if ('' === $bytes || false === @file_put_contents($file, $bytes)) {
            @unlink($file);

            throw QualityScriptWorkspaceException::materializationFailed();
        }

        return $file;
    }
}
