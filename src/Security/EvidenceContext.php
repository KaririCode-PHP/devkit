<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

/**
 * Holds what evidence is bound to: the owner configuration and policy, the source that was scanned and the run that
 * scanned it.
 *
 * @internal
 */
final readonly class EvidenceContext
{
    public function __construct(
        public SecurityConfiguration $configuration,
        public SecurityPolicy $policy,
        public ScannedSource $source,
        public RunId $runId,
    ) {}
}
