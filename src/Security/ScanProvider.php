<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

/**
 * Connects a scanner that can say, before it runs, why it would give no reliable result for its target.
 *
 * @internal
 */
interface ScanProvider extends SecurityProviderAdapter
{
    /**
     * Fixed, printable reason this provider cannot give a reliable result for its target; null when it can.
     * A refused provider must also throw from arguments(), so a run records it as incomplete.
     */
    public function refusal(): ?string;
}
