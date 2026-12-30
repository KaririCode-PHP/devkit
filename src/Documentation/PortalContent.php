<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Documentation;

/**
 * The pages of a portal with what they show, and its images. With an issue there are none, because a portal is
 * published whole or not at all.
 *
 * @internal
 */
final readonly class PortalContent
{
    public bool $passed;

    /** @var list<HydratedPage> */
    public array $pages;

    /** @var list<PortalAsset> */
    public array $assets;

    /**
     * @param list<string> $issues Those of the catalog included
     * @param list<HydratedPage> $pages
     * @param list<PortalAsset> $assets
     */
    public function __construct(
        public PortalCatalog $catalog,
        public array $issues,
        array $pages = [],
        array $assets = [],
    ) {
        $this->passed = $catalog->passed && [] === $issues;
        $this->pages = [] === $issues ? $pages : [];
        $this->assets = [] === $issues ? $assets : [];
    }
}
