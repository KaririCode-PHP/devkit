<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Documentation;

/**
 * The Composer package a project publishes: its name and the PHP versions it requires, empty when
 * composer.json does not state them.
 *
 * @internal
 */
final readonly class Package
{
    public function __construct(
        public string $name,
        public string $php,
    ) {}
}
