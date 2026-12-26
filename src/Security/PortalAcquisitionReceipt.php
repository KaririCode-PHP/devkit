<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

/** Materialization supplied by an independent authenticated publication host. */
final readonly class PortalAcquisitionReceipt
{
    public function __construct(
        public string $output,
        public string $receipt,
        public string $expectedDigest,
    ) {}
}
