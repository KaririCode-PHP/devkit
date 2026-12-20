<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

use InvalidArgumentException;

/**
 * Compares a candidate with an independently authenticated classification.
 * The caller must establish the authority of the approved policy externally.
 * This class does not authenticate a policy or grant control exemptions.
 */
final class ScopePolicyVerifier
{
    public static function verify(ScopePolicy $candidate, ScopePolicy $approved): void
    {
        if ($candidate->identity->repository !== $approved->identity->repository
            || $candidate->identity->specificationRevision !== $approved->identity->specificationRevision
        ) {
            throw new InvalidArgumentException('Policy identity mismatch');
        }

        foreach ($candidate->profiles as $path => $profile) {
            if (($approved->profiles[$path] ?? null) !== $profile) {
                throw new InvalidArgumentException('Unapproved scope classification: ' . $path);
            }
        }

        foreach ($approved->profiles as $path => $profile) {
            if (! isset($candidate->profiles[$path])) {
                throw new InvalidArgumentException('Approved scope missing: ' . $path);
            }
        }
    }
}
