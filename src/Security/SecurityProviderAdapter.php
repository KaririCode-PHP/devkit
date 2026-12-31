<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

/**
 * Connects one scanner to a security run: it gives the arguments the scanner is started with, and reads what the
 * scanner reports into findings. An adapter is code the caller trusts, never code of the project that is scanned.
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
