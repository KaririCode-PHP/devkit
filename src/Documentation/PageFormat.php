<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Documentation;

/**
 * How the content of a portal page is written, so that the portal knows how to show it. A page that shows a section
 * of the export has the name of the section instead.
 *
 * @internal
 */
enum PageFormat: string
{
    case Navigation = 'navigation';
    case Markdown = 'markdown';
    case ApiReference = 'api-reference';
    case EvidenceIndex = 'evidence-index';
}
