<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Documentation;

/**
 * A PHP example of the documentation: where its code is, the digest of the code and whether it parses.
 *
 * @internal
 */
final readonly class Example
{
    public function __construct(
        public string $path,
        public int $startLine,
        public int $endLine,
        public string $sha256,
        public ExampleSyntax $syntax,
    ) {}
}
