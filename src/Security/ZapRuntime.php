<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

/**
 * Where ZAP runs: the launcher of its installation, the private directory of the run, the loopback port of the
 * proxy ZAP always starts and the Java installation it runs with. The ZAP adapter checks them.
 *
 * @internal
 */
final readonly class ZapRuntime
{
    /**
     * @param string $launcher Canonical path of the zap.sh of an extracted ZAP release
     * @param string $workspace Private directory of this run that holds `home`, `tmp` and `zap`; ZAP reads its plan from it and writes its report to it
     * @param int $port Free loopback port for the proxy ZAP always starts
     * @param string|null $javaHome Java installation to run ZAP with; null takes `java` from /usr/bin or /bin
     */
    public function __construct(
        public string $launcher,
        public string $workspace,
        public int $port,
        public ?string $javaHome = null,
    ) {}
}
