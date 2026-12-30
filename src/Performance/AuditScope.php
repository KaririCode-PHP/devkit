<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Performance;

/**
 * Says which files one run of `kcode perf:audit` judged: those under the paths it scanned, less those that do not
 * parse or cannot be read. Only an entry of the audit baseline for such a file can be stale; a run that did not read a file says nothing
 * about its entries.
 *
 * @internal
 */
final readonly class AuditScope
{
    /**
     * @param list<string> $paths     The scanned paths relative to the project root; '' for the root itself
     * @param list<string> $notJudged The files below them that do not parse or cannot be read
     */
    public function __construct(
        private array $paths,
        private array $notJudged = [],
    ) {}

    /** Whether the run judged the file at this path relative to the project root. */
    public function judges(string $file): bool
    {
        return ! \in_array($file, $this->notJudged, true)
            && array_any($this->paths, static fn(string $path): bool => '' === $path || $file === $path || str_starts_with($file, $path . '/'));
    }
}
