<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

/**
 * What the controls of a release admission come to.
 *
 * @internal
 */
enum ReleaseVerdict: string
{
    case Admitted = 'admitted';
    case Rejected = 'rejected';
    case Incomplete = 'incomplete';

    /** @param list<ReleaseControl> $controls */
    public static function of(array $controls): self
    {
        $ended = static fn(ControlStatus $status): bool => array_any($controls, static fn(ReleaseControl $control): bool => $status === $control->reason->status());

        return match (true) {
            $ended(ControlStatus::Incomplete) => self::Incomplete,
            $ended(ControlStatus::Failed) => self::Rejected,
            default => self::Admitted,
        };
    }

    /** The verdict in words, as the summary closes with it. */
    public function sentence(): string
    {
        return match ($this) {
            self::Admitted => 'Result: admitted. Every control passed for this artifact and the expected source.',
            self::Rejected => 'Result: rejected. Every control was evaluated and at least one failed. Do not publish this artifact.',
            self::Incomplete => 'Result: incomplete. At least one control could not be evaluated. That is not an admission.',
        };
    }
}
