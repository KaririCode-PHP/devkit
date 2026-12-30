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

    /** The name Git gives the blob that holds the bytes. */
    public function blob(string $bytes): string
    {
        return hash($this->value, 'blob ' . \strlen($bytes) . "\0" . $bytes);
    }
}
