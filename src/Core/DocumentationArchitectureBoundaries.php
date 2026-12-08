<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

use InvalidArgumentException;

/**
 * Explicit forbidden namespace-prefix pairs over internal declaration edges.
 *
 * @phpstan-import-type Edge from DocumentationArchitecture
 * @phpstan-type Rule array{from: string, to: string}
 * @phpstan-type Violation array{rule: Rule, edge: Edge}
 */
final class DocumentationArchitectureBoundaries
{
    /**
     * @param list<string> $arguments
     * @return list<Rule>
     */
    public function parse(array $arguments): array
    {
        $rules = [];
        foreach ($arguments as $argument) {
            if (! str_starts_with($argument, '--forbid=')) {
                throw new InvalidArgumentException('Expected --forbid=SourceNamespace:TargetNamespace.');
            }
            $parts = explode(':', substr($argument, 9));
            if (2 !== \count($parts) || ! $this->valid($parts[0]) || ! $this->valid($parts[1])) {
                throw new InvalidArgumentException('Invalid namespace boundary: ' . $argument);
            }
            $rules[] = ['from' => strtolower($parts[0]), 'to' => strtolower($parts[1])];
        }

        return $rules;
    }

    /**
     * @param list<Edge> $edges
     * @param list<Rule> $rules
     * @return list<Violation>
     */
    public function check(array $edges, array $rules): array
    {
        $violations = [];
        foreach ($edges as $edge) {
            if ('internal' !== $edge['status']) {
                continue;
            }
            foreach ($rules as $rule) {
                if (str_starts_with(strtolower($edge['from']), $rule['from'] . '\\') && str_starts_with(strtolower($edge['to']), $rule['to'] . '\\')) {
                    $violations[] = ['rule' => $rule, 'edge' => $edge];
                }
            }
        }

        return $violations;
    }

    private function valid(string $prefix): bool
    {
        foreach (explode('\\', $prefix) as $segment) {
            if (1 !== preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*$/D', $segment)) {
                return false;
            }
        }

        return true;
    }
}
