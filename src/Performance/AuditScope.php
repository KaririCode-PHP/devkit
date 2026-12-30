<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Performance;

/**
 * The files one run of `kcode perf:audit` judged: those under the paths it scanned, less those that do
 * not parse. Only an entry of the audit baseline for such a file can be stale; a run that did not read a
 * file says nothing about its entries.
 *
 * @internal
 */
final readonly class AuditScope
{
    /**
     * @param list<string> $paths    The scanned paths relative to the project root; '' for the root itself
     * @param list<string> $unparsed The files that do not parse
     */
    public function __construct(
        private array $paths,
        private array $unparsed = [],
    ) {}

    /** Whether the run judged the file a baseline key names. A key that names no file is judged: it can match nothing. */
    public function judges(string $key): bool
    {
        if (1 !== preg_match(PerformancePolicyEngine::KEY, $key, $match)) {
            return true;
        }
        if (\in_array($match[1], $this->unparsed, true)) {
            return false;
        }

        return array_any($this->paths, fn(string $path): bool => '' === $path || $match[1] === $path || str_starts_with($match[1], $path . '/'));
    }
}
