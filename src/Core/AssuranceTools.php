<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

use KaririCode\Devkit\Security\PackageVersion;
use KaririCode\Devkit\ValueObject\Sha256;

/**
 * Names the tools an assurance run was made with. It describes the run; no decision rests on it.
 *
 * @internal
 */
final readonly class AssuranceTools
{
    /**
     * @param string               $kcode               Version of the launcher that ran the controls
     * @param string               $php                 Version of the PHP that ran the launcher
     * @param Sha256|null          $toolchainLockSha256 Null when the toolchain has no lock
     * @param list<PackageVersion> $packages            The tools the toolchain manifest requires, as its lock resolves them
     */
    public function __construct(
        public string $kcode,
        public string $php,
        public AssuranceExecution $execution,
        public ?Sha256 $toolchainLockSha256,
        public array $packages,
    ) {}
}
