<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Documentation;

/**
 * The text of a document, which a page of the portal shows as it is in the source tree.
 *
 * @internal
 */
final readonly class MarkdownText
{
    public function __construct(public string $text) {}
}
