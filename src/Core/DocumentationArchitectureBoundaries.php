<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

use KaririCode\Devkit\Documentation\Boundary;
use KaririCode\Devkit\Documentation\BoundaryReport;
use KaririCode\Devkit\Documentation\BoundaryViolation;
use KaririCode\Devkit\Documentation\Dependency;
use KaririCode\Devkit\ValueObject\Refusal;

/**
 * Checks the dependencies of a project against the directions between namespaces that `docs:architecture --forbid`
 * forbids. A boundary covers everything below its two namespaces, and only the dependencies between declarations of the
 * project.
 *
 * @internal
 */
final class DocumentationArchitectureBoundaries
{
    private const string OPTION = '--forbid=';

    /**
     * @param list<string> $arguments
     * @return list<Boundary>|Refusal Why there are no boundaries, when an argument is none
     */
    public function parse(array $arguments): array|Refusal
    {
        $rules = [];
        foreach ($arguments as $argument) {
            if (! str_starts_with($argument, self::OPTION)) {
                return new Refusal('Expected --forbid=SourceNamespace:TargetNamespace.');
            }
            $parts = explode(':', substr($argument, \strlen(self::OPTION)));
            if (2 !== \count($parts) || ! $this->valid($parts[0]) || ! $this->valid($parts[1])) {
                return new Refusal('Invalid namespace boundary.');
            }
            $rules[] = new Boundary(strtolower($parts[0]), strtolower($parts[1]));
        }

        return $rules;
    }

    /**
     * @param list<Dependency> $edges
     * @param list<Boundary> $rules
     */
    public function check(array $edges, array $rules): BoundaryReport
    {
        $violations = [];
        foreach ($edges as $edge) {
            foreach ($rules as $rule) {
                if ($rule->forbids($edge)) {
                    $violations[] = new BoundaryViolation($rule, $edge);
                }
            }
        }

        return new BoundaryReport($rules, $violations);
    }

    private function valid(string $prefix): bool
    {
        return array_all(explode('\\', $prefix), fn($segment): bool => 1 === preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*$/D', $segment));
    }
}
