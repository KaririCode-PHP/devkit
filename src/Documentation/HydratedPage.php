<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Documentation;

/**
 * A page of the portal with what it shows; without content it is an index that only leads to other pages.
 *
 * @internal
 */
final readonly class HydratedPage
{
    public function __construct(
        public PortalRoute $route,
        public ApiReference|EvidenceIndex|MarkdownText|SectionReport|null $content,
    ) {}
}
