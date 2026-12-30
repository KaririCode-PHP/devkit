<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Documentation;

/**
 * The PHP program that runs an example, and how many of its lines come before the code of the example.
 *
 * @internal
 */
final readonly class ExampleProgram
{
    public function __construct(
        public string $code,
        public int $offset,
    ) {}
}
