<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Documentation;

/**
 * Why a knowledge export does not say what it was built from, in the words of the issue that ends its inspection.
 *
 * @internal
 */
enum ExportedInventoryProblem: string
{
    case UnreadableSources = 'Invalid inventory section.';
    case UnreadablePackage = 'Invalid package metadata.';
    case UnidentifiedPackage = 'Invalid package identity.';
}
