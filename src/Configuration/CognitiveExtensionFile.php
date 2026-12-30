<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Configuration;

/**
 * Names the files of the first-party PHPStan extension for cognitive complexity (ADR-040), as they stand in
 * `.kcode/cognitive/`.
 *
 * @internal
 */
enum CognitiveExtensionFile: string
{
    case CognitiveComplexity = 'CognitiveComplexity.php';
    case LegacyCognitiveTransport = 'LegacyCognitiveTransport.php';

    /** The manifest of the bundled specification, with the budgets. */
    case Manifest = 'legacy-manifest.json';

    /** The lanes of the instruction gate that devkit.php declares. */
    case Lanes = 'legacy-lanes.json';
    case LegacyClassComplexity = 'LegacyClassComplexity.php';
    case MethodComplexityRule = 'MethodComplexityRule.php';
    case LegacyClassComplexityRule = 'LegacyClassComplexityRule.php';
    case Bootstrap = 'bootstrap.php';

    /** The file a `phpstan.neon` includes to load the others. */
    case Extension = 'extension.neon';
}
