<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Documentation;

/**
 * A section of a knowledge export, in the order an export has them.
 *
 * @internal
 */
enum KnowledgeSection: string
{
    case Inventory = 'inventory';
    case Declarations = 'declarations';
    case Architecture = 'architecture';
    case Traceability = 'traceability';
    case Examples = 'examples';
    case Lint = 'lint';
    case References = 'references';
    case Provenance = 'provenance';
    case Release = 'release';

    /** The version of the section that a consumer of the export can read. */
    public function version(): string
    {
        return match ($this) {
            self::Declarations => '1.11',
            self::Architecture => '1.1',
            default => '1.0',
        };
    }

    /** Whether only an export that is bound to a commit, or to a release, has the section. */
    public function isOptional(): bool
    {
        return \in_array($this, [self::Provenance, self::Release], true);
    }

    /** Whether the section is a check, whose issues fail the export. */
    public function isGate(): bool
    {
        return ! \in_array($this, [self::Declarations, self::Architecture], true);
    }
}
