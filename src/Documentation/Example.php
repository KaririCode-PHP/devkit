<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Documentation;

use KaririCode\Devkit\ValueObject\Sha256;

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
        public Sha256 $sha256,
        public ExampleSyntax $syntax,
    ) {}
}
