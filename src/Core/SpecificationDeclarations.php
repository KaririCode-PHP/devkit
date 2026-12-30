<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

use const JSON_PARTIAL_OUTPUT_ON_ERROR;
use const JSON_UNESCAPED_SLASHES;
use const JSON_UNESCAPED_UNICODE;

use KaririCode\Devkit\ValueObject\PackageName;

/**
 * Checks the declarations a component makes in its composer.json against the specification that kcode bundles (§4 of
 * the KaririCode Specification, gate G4).
 *
 * The manifest says under which key they live and which paths are required or recommended. A required declaration that
 * is missing or invalid fails, a recommended one only warns, and a declaration made beside the key instead of under it
 * fails: nothing reads it there. The ARFA level and version, the ASVS level and the version of the specification are
 * checked against the manifest; any other path the manifest names only has to be present.
 *
 * @internal
 */
final readonly class SpecificationDeclarations
{
    public function __construct(private Specification $specification) {}

    /**
     * @param array<array-key, mixed>  $composer The decoded composer.json of the project
     * @param ComponentRepository|null $expected The component the caller says the project is, when it does
     *
     * @return list<SpecificationResult>
     */
    public function check(array $composer, ?ComponentRepository $expected = null): array
    {
        $key = explode('.', $this->specification->declarationKey);

        $declarations = Decoded::array($this->at($composer, $key));
        $results = $this->results($declarations, $this->at($composer, \array_slice($key, 0, -1)));
        $check = $this->checkName('asvs.level');
        foreach ($results as $index => $result) {
            if ($check === $result->check && SpecificationStatus::Passed === $result->status) {
                $results[$index] = $this->enforceAsvsMinimum($result, Decoded::string($composer['name'] ?? null), $this->at($declarations, ['asvs', 'level']), $expected);
            }
        }

        return $results;
    }

    /**
     * @param mixed $declarations What the manifest holds under the declaration key
     * @param mixed $beside       What it holds under the parent of that key
     *
     * @return list<SpecificationResult>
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

    private function declaration(mixed $declarations, mixed $beside, string $path, bool $required): SpecificationResult
    {
        $check = $this->checkName($path);
        $first = explode('.', $path)[0];

        if (\is_array($beside) && \array_key_exists($first, $beside)) {
            return SpecificationResult::failed($check, \sprintf('%s is declared beside %s, where nothing reads it; declare it under that key only', $first, $this->specification->declarationKey));
        }

        return $this->declared($path, $this->at($declarations, explode('.', $path)), $declarations, $required);
    }

    private function declared(string $path, mixed $value, mixed $declarations, bool $required): SpecificationResult
    {
        $check = $this->checkName($path);
        if (null === $value) {
            return $required
                ? SpecificationResult::failed($check, 'not declared; the specification requires it')
                : SpecificationResult::warning($check, 'not declared; the specification recommends it');
        }

        return match ($path) {
            'arfa.level' => $this->arfa($check, $value, $this->at($declarations, ['arfa', 'version'])),
            'asvs.level' => $this->asvs($check, $value),
            'spec' => $this->version($check, $value),
            default => SpecificationResult::passed($check, 'declared'),
        };
    }

    private function arfa(string $check, mixed $level, mixed $version): SpecificationResult
    {
        $number = Decoded::int($level);
        $name = null === $number ? null : $this->specification->arfaLevel($number);
        $arfa = 'ARFA ' . $this->specification->arfaVersion;

        return match (true) {
            null === $number || null === $name => SpecificationResult::failed($check, \sprintf('%s is not a level of %s: %s', $this->show($level), $arfa, $this->arfaLevels())),
            null === $version => SpecificationResult::warning($check, \sprintf('level %d (%s), read as %s: arfa.version is not declared', $number, $name, $arfa)),
            $version !== $this->specification->arfaVersion => SpecificationResult::failed($check, \sprintf('arfa.version is %s; the specification %s builds on %s', $this->show($version), $this->specification->version, $arfa)),
            default => SpecificationResult::passed($check, \sprintf('%s, level %d (%s)', $arfa, $number, $name)),
        };
    }

    private function asvs(string $check, mixed $level): SpecificationResult
    {
        $levels = $this->specification->asvsLevels;

        return \in_array($level, $levels, true)
            ? SpecificationResult::passed($check, 'ASVS level ' . $this->show($level))
            : SpecificationResult::failed($check, \sprintf('%s is not an ASVS level: %s', $this->show($level), implode(', ', $levels)));
    }

    private function enforceAsvsMinimum(SpecificationResult $result, ?string $name, mixed $level, ?ComponentRepository $expected): SpecificationResult
    {
        $check = $result->check;
        if ($expected instanceof ComponentRepository && (null === $name || ! $expected->publishes($name))) {
            return SpecificationResult::failed($check, 'Composer package does not match the independently supplied repository');
        }

        $policy = $this->specification->asvsMinimums;
        if (! $policy instanceof SpecificationAsvsMinimums) {
            return $expected instanceof ComponentRepository
                ? SpecificationResult::incomplete($check, 'The bundled specification does not express ASVS component minima')
                : $result;
        }

        $package = PackageName::tryFrom($name ?? '');
        if (true !== $package?->isCanonical() || ! \is_int($level)) {
            return SpecificationResult::incomplete($check, 'A valid canonical Composer package and declared ASVS level are required');
        }

        $minimum = $policy->minimumFor($package);

        return $level < $minimum
            ? SpecificationResult::failed($check, \sprintf('ASVS level %d is below the §22 minimum %d for %s', $level, $minimum, $package->name))
            : SpecificationResult::passed($check, \sprintf('ASVS level %d meets the §22 minimum %d for %s', $level, $minimum, $package->name));
    }

    private function version(string $check, mixed $declared): SpecificationResult
    {
        $version = $this->specification->version;

        return match (true) {
            ! \is_string($declared) || 1 !== preg_match('/^\d+\.\d+(?:\.\d+)?$/D', $declared) => SpecificationResult::warning($check, $this->show($declared) . ' is not a version of the specification'),
            $declared === $version => SpecificationResult::passed($check, 'verified against the specification ' . $version),
            default => SpecificationResult::warning($check, \sprintf('verified against the specification %s; kcode checks against %s', $declared, $version)),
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
}
