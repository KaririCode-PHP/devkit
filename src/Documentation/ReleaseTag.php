<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Documentation;

use KaririCode\Devkit\Exception\InvalidDocumentationReleaseTagException;

/**
 * Names a release by its Git tag: a version of three numbers, with or without a leading `v` and a pre-release suffix.
 * A value always holds such a tag, so whoever receives one does not check it again.
 *
 * @internal
 */
final readonly class ReleaseTag
{
    private const string PATTERN = '/\A[vV]?(?:0|[1-9][0-9]*)\.(?:0|[1-9][0-9]*)\.(?:0|[1-9][0-9]*)(?:-[a-zA-Z0-9]+(?:[.-][a-zA-Z0-9]+)*)?\z/';

    private function __construct(public string $name) {}

    /** The tag a text writes; an exception when the text is not one. */
    public static function from(string $name): self
    {
        return self::tryFrom($name) ?? throw InvalidDocumentationReleaseTagException::expectedVersionTag();
    }

    /** The tag a text writes; null when the text is not one. */
    public static function tryFrom(string $name): ?self
    {
        return 1 === preg_match(self::PATTERN, $name) ? new self($name) : null;
    }
}
