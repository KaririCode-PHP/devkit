<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Documentation;

/**
 * The examples of a project held to PHP syntax, whether each had to be complete, and those that fail.
 *
 * @internal
 */
final readonly class ExampleVerification
{
    /**
     * @param list<Example> $examples
     * @param list<string> $issues
     */
    public function __construct(
        public array $examples,
        public bool $requireComplete,
        public array $issues,
    ) {}

    /** How many examples the tokenizer gave the answer. */
    public function count(ExampleSyntax $syntax): int
    {
        return \count(array_filter($this->examples, static fn(Example $example): bool => $syntax === $example->syntax));
    }
}
