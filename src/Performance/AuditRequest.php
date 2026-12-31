<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Performance;

/**
 * Holds what the command line of `kcode perf:audit` asks for.
 *
 * @internal
 */
final readonly class AuditRequest
{
    /**
     * @param list<string> $paths    What to scan; the source directories of the project when empty
     * @param string|null  $baseline The file of accepted findings, in place of the one devkit.php names
     * @param string|null  $sarif    Where to write the findings as SARIF
     */
    public function __construct(
        public array $paths,
        public ?string $baseline,
        public ?string $sarif,
        public bool $json,
    ) {}
}
