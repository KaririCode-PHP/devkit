<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

use KaririCode\Devkit\Documentation\ReleaseReport;
use KaririCode\Devkit\Documentation\ReleaseTag;
use KaririCode\Devkit\ValueObject\GitRevision;

/**
 * Checks that a release tag of the local repository names the commit that a knowledge export is built from.
 *
 * @internal
 */
final class DocumentationReleaseIdentity
{
    public function verify(string $root, ReleaseTag $tag, GitRevision $revision): ReleaseReport
    {
        $result = new ProcessExecutor($root)->execute('git', ['git', 'rev-parse', '--verify', 'refs/tags/' . $tag->name . '^{commit}'], false);
        $issues = [];
        if (! $result->success || trim($result->stdout) !== $revision->digits) {
            $issues[] = 'Local release tag does not resolve to the inspected revision: ' . $tag->name;
        }

        return new ReleaseReport($tag, $revision, $issues);
    }
}
