<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Documentation;

/**
 * What a source is to the documentation, decided by its place in the project.
 *
 * @internal
 */
enum SourceRole: string
{
    case Package = 'package';
    case Overview = 'overview';
    case Translation = 'translation';
    case License = 'license';
    case Changelog = 'changelog';
    case Security = 'security';
    case Contribution = 'contribution';
    case Implementation = 'implementation';
    case Test = 'test';
    case Example = 'example';
    case Decision = 'decision';
    case Specification = 'specification';
    case Evidence = 'evidence';
    case Asset = 'asset';
    case Document = 'document';
}
