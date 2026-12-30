<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Documentation;

/**
 * What came of an example: its status, and the exit code, the time and the output of its process when it
 * had one.
 *
 * @internal
 */
final readonly class ExampleOutcome
{
    public function __construct(
        public CodeExample $example,
        public ExampleStatus $status,
        public ?int $exitCode = null,
        public float $elapsedSeconds = 0.0,
        public string $output = '',
    ) {}
}
