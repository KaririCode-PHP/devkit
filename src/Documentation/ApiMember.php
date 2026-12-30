<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Documentation;

/**
 * A member of a declaration on its page of the portal. The kind is the word of the export; the signature is the
 * type for a member that is no method.
 *
 * @internal
 */
final readonly class ApiMember
{
    public function __construct(
        public string $name,
        public string $kind,
        public int $line,
        public ApiStatus $status,
        public ?string $signature,
        public ?string $phpDoc,
    ) {}
}
