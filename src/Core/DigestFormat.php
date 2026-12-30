<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

/**
 * The digests that name content in the documents and the options of Devkit, as patterns of the whole text. Each is
 * written in lowercase hexadecimal digits.
 *
 * @internal
 */
final readonly class DigestFormat
{
    /** The SHA-256 of some bytes. */
    public const string SHA256 = '/\A[0-9a-f]{64}\z/';

    /** A commit of a Git repository, whichever of its two digests the repository uses. */
    public const string REVISION = '/\A(?:[0-9a-f]{40}|[0-9a-f]{64})\z/';

    /** A commit of a Git repository that uses SHA-1. */
    public const string SHA1_REVISION = '/\A[0-9a-f]{40}\z/';
}
