<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Documentation;

/**
 * An API declaration without a docblock, and the type whose surface shows it.
 *
 * @internal
 */
final readonly class MissingPhpDoc
{
    public function __construct(
        public string $owner,
        public ApiItem $item,
    ) {}
}
