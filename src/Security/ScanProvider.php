<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

/**
 * A scanner integration that states, before it runs, why a target cannot be scanned reliably.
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
