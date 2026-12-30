<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

use KaririCode\Devkit\ValueObject\Refusal;

/**
 * Reads the knowledge exports that a command line names, or says which one cannot be read.
 *
 * @internal
 *
 * @since 1.16.1
 */
final class DocumentationArtifactFiles
{
    /**
     * @param non-empty-list<string> $paths
     *
     * @return non-empty-list<string>|Refusal The bytes of each file, in the order of the paths
     */
    public static function read(array $paths): array|Refusal
    {
        $artifacts = [];
        foreach ($paths as $path) {
            $bytes = is_file($path) ? @file_get_contents($path) : false;
            if (false === $bytes) {
                return Refusal::about('Cannot read knowledge artifact.', $path);
            }
            $artifacts[] = $bytes;
        }

        return $artifacts;
    }
}
