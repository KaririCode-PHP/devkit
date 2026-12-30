<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Command;

use InvalidArgumentException;
use KaririCode\Devkit\Core\Devkit;
use KaririCode\Devkit\Security\DependencyInventory;
use KaririCode\Devkit\Security\DependencyReview;
use KaririCode\Devkit\Security\DependencyReviewRecord;
use KaririCode\Devkit\Security\DocumentFile;
use KaririCode\Devkit\Security\DocumentWrite;
use KaririCode\Devkit\Security\SecurityEvidence;
use KaririCode\Devkit\ValueObject\Refusal;
use KaririCode\Devkit\ValueObject\Sha256;
use Override;

/**
 * Reviews the packages of an SBOM: their scopes, the licenses they declare and the audit findings recorded for them. It
 * reports; the blocking decision on findings stays with security:scan.
 *
 * @internal
 */
final class SecurityDependenciesCommand extends AbstractCommand
{
    private const array OPTIONS = ['sbom' => true, 'evidence' => false, 'json' => false];

    #[Override]
    public function name(): string
    {
        return 'security:dependencies';
    }

    #[Override]
    public function description(): string
    {
        return 'Review locked dependencies by scope: declared licenses and audit findings, from an SBOM and scan evidence';
    }

    #[Override]
    public function execute(Devkit $devkit, array $arguments): int
    {
        $options = $this->options($arguments);
        if (null === $options) {
            $this->error('Invalid arguments; see kcode security:dependencies --help.');

            return 2;
        }
        if (isset($options['json']) && ! DocumentFile::writable($options['json'])) {
            $this->error('--json must name a file in an existing directory, not a directory or a symbolic link.');

            return 2;
        }
        $review = $this->review($options);
        if ($review instanceof Refusal) {
            $this->error($review->reason);

            return 2;
        }
        $this->line(rtrim($review->summary()));
        if (isset($options['json']) && DocumentWrite::Failed === DocumentFile::write($options['json'], json_encode(DependencyReviewRecord::fields($review), JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES) . "\n")) {
            $this->error('The report file could not be written; the review above is not recorded.');

            return 2;
        }

        return 0 === $review->unmatched ? 0 : 2;
    }

    /**
     * The review of the SBOM the options name, with the findings of the evidence when they name one; otherwise
     * why the SBOM or the evidence is not admitted.
     *
     * @param array<string, string> $options
     */
    private function review(array $options): DependencyReview|Refusal
    {
        $sbom = DocumentFile::read($options['sbom'], DependencyInventory::MAX_BYTES);
        $inventory = null === $sbom ? null : $this->inventory($sbom);
        if (null === $sbom || ! $inventory instanceof DependencyInventory) {
            return new Refusal('The SBOM was not admitted: it must be a CycloneDX 1.5 file written by kcode sbom of this DevKit release, of at most 16 MiB.');
        }
        $evidence = isset($options['evidence']) ? DocumentFile::read($options['evidence'], SecurityEvidence::MAX_BYTES) : null;
        $refusal = new Refusal('The evidence was not admitted: it must be the evidence JSON of kcode security:scan or security:sca, of at most 8 MiB.');

        try {
            return null === $evidence && isset($options['evidence']) ? $refusal : DependencyReview::create($inventory, Sha256::of($sbom), $evidence);
        } catch (InvalidArgumentException) {
            return $refusal;
        }
    }

    /** The packages an SBOM lists; null when it is not one that `kcode sbom` writes. */
    private function inventory(string $sbom): ?DependencyInventory
    {
        try {
            return DependencyInventory::fromCycloneDx($sbom);
        } catch (InvalidArgumentException) {
            return null;
        }
    }

    /**
     * @param list<string> $arguments
     * @return array<string, string>|null Every required option once and any optional one at most once
     */
    private function options(array $arguments): ?array
    {
        $options = [];
        foreach ($arguments as $argument) {
            if (1 !== preg_match('/\A--([a-z0-9-]+)=([^\x00]{1,4095})\z/s', $argument, $match) || ! isset(self::OPTIONS[$match[1]]) || isset($options[$match[1]])) {
                return null;
            }
            $options[$match[1]] = $match[2];
        }

        return isset($options['sbom']) ? $options : null;
    }

    #[Override]
    public function help(): void
    {
        $this->line(<<<'TEXT'
            Usage: kcode security:dependencies --sbom=<file> [--evidence=<file>] [--json=<file>]

            Reviews the locked dependencies of a project by scope (runtime, development, toolchain): the licenses
            each package declares and the dependency-audit findings recorded for it.

              --sbom       CycloneDX 1.5 SBOM written by kcode sbom.
              --evidence   Evidence JSON of kcode security:scan or security:sca for the same locks. Without it
                           no finding is known, and the review says so.
              --json       Write the review as JSON to this file.

            A license is "identified" when every license the package declares is an SPDX identifier,
            "unidentified" when it declares something else, and "missing" when it declares none. The review
            repeats this metadata; it does not decide whether a license is acceptable, and it never treats
            missing license data as compliance. Findings come from the composer-audit provider for the runtime
            and development scopes and from composer-audit-toolchain for the toolchain scope.

            Exit codes: 0 the review was produced; 2 the input is invalid, or the evidence holds findings for
            packages the SBOM does not list, so the two do not describe the same locks. Whether findings block
            is decided by kcode security:scan, not here.
            TEXT);
    }
}
