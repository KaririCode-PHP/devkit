<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Documentation;

/**
 * The anchor a link names, and the document it is looked up in: null when the link is outside the bounded
 * profile that can be checked.
 *
 * @internal
 */
final readonly class LinkFragment
{
    public function __construct(
        public ?string $document,
        public string $anchor,
    ) {}
}
