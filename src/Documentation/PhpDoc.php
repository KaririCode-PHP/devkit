<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Documentation;

/**
 * The docblock of a declaration: its text, its tags by line, and whether it marks the declaration as
 * internal or as API anywhere in the text.
 *
 * @internal
 */
final readonly class PhpDoc
{
    public bool $internal;
    public bool $api;

    /** @param list<PhpDocTag> $tags */
    public function __construct(
        public string $text,
        public array $tags,
    ) {
        $this->internal = 1 === preg_match('~(?:^|\s|\*)@internal(?:\s|\*|$)~i', $text);
        $this->api = 1 === preg_match('~(?:^|\s|\*)@api(?:\s|\*|$)~i', $text);
    }
}
