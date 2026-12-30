<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Documentation;

/**
 * A link of the traceability manifest between two sources or declarations of the project.
 *
 * @internal
 */
final readonly class TraceLink
{
    public function __construct(
        public TraceRelation $relation,
        public Endpoint $from,
        public Endpoint $to,
    ) {}

    /** What tells the link apart from every other one. */
    public function key(): string
    {
        return $this->from->kind->value . ':' . $this->from->id . "\0" . $this->relation->value . "\0" . $this->to->kind->value . ':' . $this->to->id;
    }
}
