<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

/**
 * What a locked package is there for. The cases stand in the order reports list them.
 *
 * @internal
 */
enum DependencyScope: string
{
    /** The package ships with the project. */
    case Runtime = 'runtime';
    /** The package develops the project. */
    case Development = 'development';
    /** The DevKit toolchain installs the package. */
    case Toolchain = 'toolchain';

    /** The provider that audits the lock of this scope: the project has one lock, and the toolchain has its own. */
    public function audit(): string
    {
        return self::Toolchain === $this ? ComposerAuditAdapter::TOOLCHAIN : ComposerAuditAdapter::PROJECT;
    }
}
