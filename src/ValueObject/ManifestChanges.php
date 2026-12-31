<?php

declare(strict_types=1);

namespace KaririCode\Devkit\ValueObject;

/**
 * Tells `kcode migrate` what the migration changed in the composer.json of the project.
 *
 * @internal
 */
final readonly class ManifestChanges
{
    /**
     * @param list<string> $packages  The packages removed from require-dev
     * @param list<string> $scripts   The scripts rewritten to kcode
     * @param bool         $relocated Whether devkit.php lists every package that moves to its tools
     */
    public function __construct(
        public array $packages = [],
        public array $scripts = [],
        public bool $relocated = true,
    ) {}
}
