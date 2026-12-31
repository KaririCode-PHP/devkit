<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Documentation;

/**
 * The hash function a Git repository names its objects with.
 *
 * @internal
 */
enum ObjectFormat: string
{
    case Sha1 = 'sha1';
    case Sha256 = 'sha256';
}
