<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Documentation;

/**
 * A specification or a contract, and whether a link gives it an implementation and a test.
 *
 * @internal
 */
final readonly class TraceTarget
{
    public function __construct(
        public Endpoint $endpoint,
        public bool $implemented,
        public bool $verified,
    ) {}

    public function isLinked(): bool
    {
        return $this->implemented && $this->verified;
    }
}
