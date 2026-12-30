<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

/**
 * What the mode of a file status says about a path: the kind of file it is, who may write it, and whether running
 * it changes the identity of the process. The bits are those of `sys/stat.h`.
 *
 * @internal
 */
final readonly class FileMode
{
    private const int KIND = 0o170000;
    private const int REGULAR = 0o100000;
    private const int DIRECTORY = 0o040000;
    private const int WRITE_BY_GROUP_OR_OTHERS = 0o022;
    private const int SETUID_OR_SETGID = 0o6000;

    public function __construct(private int $bits) {}

    public function isRegularFile(): bool
    {
        return self::REGULAR === ($this->bits & self::KIND);
    }

    public function isDirectory(): bool
    {
        return self::DIRECTORY === ($this->bits & self::KIND);
    }

    /** Whether someone besides the owner may write it. */
    public function isShared(): bool
    {
        return 0 !== ($this->bits & self::WRITE_BY_GROUP_OR_OTHERS);
    }

    /** Whether running the file takes the identity of its owner or its group. */
    public function changesIdentity(): bool
    {
        return 0 !== ($this->bits & self::SETUID_OR_SETGID);
    }
}
