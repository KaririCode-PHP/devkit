<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

/**
 * Projects a policy decision into the record that evidence holds.
 *
 * @internal
 */
final class PolicyDecisionRecord
{
    /** @return array<string, mixed> */
    public static function fields(PolicyDecision $decision): array
    {
        return [
            'passed' => $decision->passed,
            'reasons' => array_map(static fn(PolicyReason $reason): string => $reason->text(), $decision->reasons),
        ];
    }
}
