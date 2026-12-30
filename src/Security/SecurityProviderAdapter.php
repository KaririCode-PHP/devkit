<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

/**
 * Independently trusted application code, never loaded from the scan target.
 *
 * @internal
 */
interface SecurityProviderAdapter
{
    public function id(): string;

    /** @return list<string> Arguments only, not the executable. */
    public function arguments(): array;

    /**
     * Interpret a completed process using the provider's documented protocol.
     * Reject incomplete or invalid output by throwing; never silently drop findings.
     *
     * @return list<SecurityFinding>
     */
    public function normalize(BoundedResult $result): array;
}
