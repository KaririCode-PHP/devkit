<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

/**
 * The source and the run an evidence document says it was produced for. Whoever reads it still has to verify the
 * document: only then is the declaration true.
 *
 * @internal
 */
final readonly class DeclaredContext
{
    public function __construct(
        public ScannedSource $source,
        public string $runId,
    ) {}
}
