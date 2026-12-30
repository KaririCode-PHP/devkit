<?php

declare(strict_types=1);

namespace KaririCode\Devkit\ValueObject;

/**
 * Names each tool that kcode runs for its quality commands, as its messages and reports write it.
 *
 * @internal
 */
enum QualityTool: string
{
    case CsFixer = 'cs-fixer';
    case PhpStan = 'phpstan';
    case Psalm = 'psalm';
    case ConfigProviders = 'config-providers';
    case PhpUnit = 'phpunit';

    /** Rector as a preview, which changes no file. */
    case Rector = 'rector';

    /** Rector, writing its changes. */
    case RectorApply = 'rector-apply';
    case ComposerAudit = 'composer-audit';
}
