<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

/**
 * One control that keeps an assurance run from passing.
 *
 * @internal
 */
final readonly class DecisionReason
{
    public function __construct(
        public DecisionReasonKind $kind,
        public AssuranceControl $control,
    ) {}

    /** The reason as a summary records it. */
    public function text(): string
    {
        return $this->kind->value . ':' . $this->control->value;
    }
}
