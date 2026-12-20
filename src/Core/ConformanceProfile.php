<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

/**
 * Proposed scope categories. Classification alone grants no control exemption.
 */
enum ConformanceProfile: string
{
    case Component = 'component';
    case Application = 'application';
    case Educational = 'educational';
    case Laboratory = 'laboratory';
    case Comparator = 'comparator';
    case LegacyFixture = 'legacy-fixture';
}
