<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

use const JSON_PARTIAL_OUTPUT_ON_ERROR;
use const JSON_UNESCAPED_SLASHES;
use const JSON_UNESCAPED_UNICODE;

/**
 * The declarations a component makes in its composer.json, checked against the specification that kcode
 * bundles (§4 of the KaririCode Specification, gate G4). The manifest says under which key they live and
 * which paths are required or recommended. A required declaration that is missing or invalid fails, a
 * recommended one only warns, and a declaration made beside the key instead of under it fails: nothing
 * reads it there. The ARFA level and version, the ASVS level and the version of the specification are
 * checked against the manifest; any other path the manifest names only has to be present.
 *
 * @internal
 *
 * @phpstan-type Result array{check: string, status: 'passed'|'warning'|'failed'|'incomplete', message: string}
 */
final readonly class SpecificationDeclarations
{
    public function __construct(private Specification $specification) {}

    /**
     * @param array<array-key, mixed> $composer The decoded composer.json of the project
     *
     * @return list<Result>
     */
    public function check(array $composer, ?string $expectedRepository = null): array
    {
        $key = explode('.', $this->specification->declarationKey);

        $declarations = Decoded::array($this->at($composer, $key));
        $results = $this->results($declarations, $this->at($composer, \array_slice($key, 0, -1)));
        $check = $this->checkName('asvs.level');
        foreach ($results as $index => $result) {
            if ($check === $result['check'] && 'passed' === $result['status']) {
                $results[$index] = $this->enforceAsvsMinimum($result, $composer['name'] ?? null, $this->at($declarations, ['asvs', 'level']), $expectedRepository);
            }
        }

        return $results;
    }

    /**
     * @param mixed $declarations What the manifest holds under the declaration key
     * @param mixed $beside       What it holds under the parent of that key
     *
     * @return list<Result>
     */
    private function results(mixed $declarations, mixed $beside): array
    {
        $results = [];

        foreach ($this->paths() as $path => $required) {
            $results[] = $this->declaration($declarations, $beside, $path, $required);
        }

        return $results;
    }

    /** @return array<string, bool> Each path the manifest names, and whether it is required */
    private function paths(): array
    {
        return [
            ...array_fill_keys($this->specification->requiredDeclarations, true),
            ...array_fill_keys($this->specification->recommendedDeclarations, false),
        ];
    }

    /** @return Result */
    private function declaration(mixed $declarations, mixed $beside, string $path, bool $required): array
    {
        $check = $this->checkName($path);
        $first = explode('.', $path)[0];

        if (\is_array($beside) && \array_key_exists($first, $beside)) {
            return $this->result($check, 'failed', \sprintf('%s is declared beside %s, where nothing reads it; declare it under that key only', $first, $this->specification->declarationKey));
        }

        return $this->declared($path, $this->at($declarations, explode('.', $path)), $declarations, $required);
    }

    /** @return Result */
    private function declared(string $path, mixed $value, mixed $declarations, bool $required): array
    {
        $check = $this->checkName($path);
        if (null === $value) {
            return $required
                ? $this->result($check, 'failed', 'not declared; the specification requires it')
                : $this->result($check, 'warning', 'not declared; the specification recommends it');
        }

        return match ($path) {
            'arfa.level' => $this->arfa($check, $value, $this->at($declarations, ['arfa', 'version'])),
            'asvs.level' => $this->asvs($check, $value),
            'spec' => $this->version($check, $value),
            default => $this->result($check, 'passed', 'declared'),
        };
    }

    /** @return Result */
    private function arfa(string $check, mixed $level, mixed $version): array
    {
        $number = Decoded::int($level);
        $name = null === $number ? null : $this->specification->arfaLevel($number);
        $arfa = 'ARFA ' . $this->specification->arfaVersion;

        return match (true) {
            null === $number || null === $name => $this->result($check, 'failed', \sprintf('%s is not a level of %s: %s', $this->show($level), $arfa, $this->arfaLevels())),
            null === $version => $this->result($check, 'warning', \sprintf('level %d (%s), read as %s: arfa.version is not declared', $number, $name, $arfa)),
            $version !== $this->specification->arfaVersion => $this->result($check, 'failed', \sprintf('arfa.version is %s; the specification %s builds on %s', $this->show($version), $this->specification->version, $arfa)),
            default => $this->result($check, 'passed', \sprintf('%s, level %d (%s)', $arfa, $number, $name)),
        };
    }

    /** @return Result */
    private function asvs(string $check, mixed $level): array
    {
        $levels = $this->specification->asvsLevels;

        return \in_array($level, $levels, true)
            ? $this->result($check, 'passed', 'ASVS level ' . $this->show($level))
            : $this->result($check, 'failed', \sprintf('%s is not an ASVS level: %s', $this->show($level), implode(', ', $levels)));
    }

    /** @param Result $result
     * @return Result
     */
    private function enforceAsvsMinimum(array $result, mixed $package, mixed $level, ?string $expectedRepository): array
    {
        $check = $result['check'];
        if (null !== $expectedRepository && (! \is_string($package) || ! SpecificationAsvsMinimums::matchesRepository($package, $expectedRepository))) {
            return $this->result($check, 'failed', 'Composer package does not match the independently supplied repository');
        }

        $policy = $this->specification->asvsMinimums;
        if (! $policy instanceof SpecificationAsvsMinimums) {
            return null === $expectedRepository
                ? $result
                : $this->result($check, 'incomplete', 'The bundled specification does not express ASVS component minima');
        }

        if (! \is_string($package) || ! \is_int($level)) {
            return $this->result($check, 'incomplete', 'A valid canonical Composer package and declared ASVS level are required');
        }
        $minimum = $policy->minimumFor($package);
        if (null === $minimum) {
            return $this->result($check, 'incomplete', 'A valid canonical Composer package and declared ASVS level are required');
        }

        return $level < $minimum
            ? $this->result($check, 'failed', \sprintf('ASVS level %d is below the §22 minimum %d for %s', $level, $minimum, $package))
            : $this->result($check, 'passed', \sprintf('ASVS level %d meets the §22 minimum %d for %s', $level, $minimum, $package));
    }

    /** @return Result */
    private function version(string $check, mixed $declared): array
    {
        $version = $this->specification->version;

        return match (true) {
            ! \is_string($declared) || 1 !== preg_match('/^\d+\.\d+(?:\.\d+)?$/D', $declared) => $this->result($check, 'warning', $this->show($declared) . ' is not a version of the specification'),
            $declared === $version => $this->result($check, 'passed', 'verified against the specification ' . $version),
            default => $this->result($check, 'warning', \sprintf('verified against the specification %s; kcode checks against %s', $declared, $version)),
        };
    }

    /** `1 (Core), 2 (Reactive), 3 (Full)` */
    private function arfaLevels(): string
    {
        $levels = $this->specification->arfaLevels;

        return implode(', ', array_map(static fn(int $level, string $name): string => \sprintf('%d (%s)', $level, $name), array_keys($levels), $levels));
    }

    /**
     * The value at a path of nested objects, or null when a step is missing or not an object.
     *
     * @param list<string> $path
     */
    private function at(mixed $value, array $path): mixed
    {
        if ([] === $path) {
            return $value;
        }

        return \is_array($value) && ! array_is_list($value) && \array_key_exists($path[0], $value) ? $this->at($value[$path[0]], \array_slice($path, 1)) : null;
    }

    /** A declared value as JSON, so that `"1"` and `1` read apart. */
    private function show(mixed $value): string
    {
        $json = json_encode($value, JSON_PARTIAL_OUTPUT_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        return match (true) {
            \is_float($value) && ! is_finite($value) => 'a number out of range',
            false === $json => 'a value that cannot be shown',
            default => $json,
        };
    }

    /** The name of the check of a declaration path. */
    private function checkName(string $path): string
    {
        return $this->specification->declarationKey . '.' . $path;
    }

    /**
     * @param 'passed'|'warning'|'failed'|'incomplete' $status
     *
     * @return Result
     */
    private function result(string $check, string $status, string $message): array
    {
        return ['check' => $check, 'status' => $status, 'message' => $message];
    }
}
