<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

use KaririCode\Devkit\Exception\InvalidDocumentationReleaseTagException;

/**
 * Bind a local release tag to an already inspected Git revision.
 *
 * @internal
 */
final class DocumentationReleaseIdentity
{
    /** @return array{schemaVersion: string, tag: string, revision: string, issues: list<string>} */
    public function verify(string $root, string $tag, string $revision): array
    {
        if (! self::validTag($tag)) {
            throw InvalidDocumentationReleaseTagException::expectedVersionTag();
        }

        $result = new ProcessExecutor($root)->execute('git', ['git', 'rev-parse', '--verify', 'refs/tags/' . $tag . '^{commit}'], false);
        $issues = [];
        if (! $result->success || trim($result->stdout) !== $revision) {
            $issues[] = 'Local release tag does not resolve to the inspected revision: ' . $tag;
        }

        return ['schemaVersion' => '1.0', 'tag' => $tag, 'revision' => $revision, 'issues' => $issues];
    }

    public static function validTag(string $tag): bool
    {
        return 1 === preg_match('/^[vV]?(0|[1-9][0-9]*)\.(0|[1-9][0-9]*)\.(0|[1-9][0-9]*)(?:-[a-zA-Z0-9]+(?:[.-][a-zA-Z0-9]+)*)?$/D', $tag);
    }
}
