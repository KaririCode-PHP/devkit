<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

use PhpToken;

/**
 * Select methods from one trait-use group using explicit adaptations.
 *
 * @phpstan-type Entry array{name: string, declaredName: string, owner: string, path: string, sha256: string, line: int, visibility: string, abstract: bool, final: bool, static: bool, origin: string}
 * @phpstan-import-type Context from DocumentationNamespaceResolver
 * @phpstan-type Candidates array<string, array<string, Entry>>
 * @phpstan-type Rule array{trait: ?string, method: string, operation: string, tail: string}
 */
final readonly class DocumentationTraitAdaptations
{
    /** @param Context $context */
    public function __construct(private array $context)
    {
    }

    /**
     * @param Candidates $candidates
     * @param array<string, Entry> $own
     * @return array{methods: array<string, Entry>, reason: ?string}
     */
    public function select(array $candidates, ?string $block, array $own): array
    {
        $rules = $this->rules($block);
        if (null === $rules) {
            return ['methods' => [], 'reason' => 'trait-adaptation-unsupported'];
        }
        $selected = $candidates;
        if (! $this->precedence($rules, $candidates, $selected)) {
            return ['methods' => [], 'reason' => 'trait-precedence-unresolved'];
        }
        $aliases = [];
        if (! $this->aliases($rules, $candidates, $selected, $aliases)) {
            return ['methods' => [], 'reason' => 'trait-alias-unresolved'];
        }
        $methods = [];
        foreach ([...array_values($selected), $aliases] as $group) {
            foreach ($group as $key => $entry) {
                if (isset($own[$key])) {
                    continue;
                }
                $entry['origin'] = 'trait';
                if (isset($methods[$key]) && $methods[$key] !== $entry) {
                    return ['methods' => [], 'reason' => 'trait-method-collision'];
                }
                $methods[$key] = $entry;
            }
        }

        return ['methods' => $methods, 'reason' => null];
    }

    /** @return list<Rule>|null */
    private function rules(?string $block): ?array
    {
        if (null === $block) {
            return [];
        }

        $tokens = [];
        foreach (PhpToken::tokenize('<?php ' . substr($block, 1, -1)) as $token) {
            if (! $token->isIgnorable()) {
                $tokens[] = $token->text;
            }
        }
        $rules = [];
        foreach (explode(';', implode(' ', $tokens)) as $statement) {
            $statement = trim($statement);
            if ('' === $statement) {
                continue;
            }
            if (1 !== preg_match('~^(?:(\S+) :: )?(\S+) (insteadof|as) (.+)$~iD', $statement, $parts)) {
                return null;
            }
            $rules[] = [
                'trait' => '' === $parts[1] ? null : $this->traitKey($parts[1]),
                'method' => strtolower($parts[2]),
                'operation' => strtolower($parts[3]),
                'tail' => $parts[4],
            ];
        }

        return $rules;
    }

    private function traitKey(string $name): string
    {
        return strtolower(new DocumentationNamespaceResolver([])->resolve($name, $this->context));
    }

    /**
     * @param list<Rule> $rules
     * @param Candidates $original
     * @param Candidates $selected
     */
    private function precedence(array $rules, array $original, array &$selected): bool
    {
        $seen = [];
        foreach ($rules as $rule) {
            if ('insteadof' !== $rule['operation']) {
                continue;
            }
            $winner = $rule['trait'];
            $method = $rule['method'];
            if (null === $winner || ! isset($original[$winner][$method]) || isset($seen[$method])) {
                return false;
            }
            $seen[$method] = true;
            foreach (explode(' , ', $rule['tail']) as $name) {
                $loser = $this->traitKey($name);
                if ($winner === $loser || ! isset($original[$loser][$method])) {
                    return false;
                }
                unset($selected[$loser][$method]);
            }
        }

        return true;
    }

    /**
     * @param list<Rule> $rules
     * @param Candidates $original
     * @param Candidates $selected
     * @param array<string, Entry> $aliases
     */
    private function aliases(array $rules, array $original, array &$selected, array &$aliases): bool
    {
        $changed = [];
        foreach ($rules as $rule) {
            if ('as' !== $rule['operation']) {
                continue;
            }
            $method = $rule['method'];
            $trait = $rule['trait'] ?? $this->uniqueProvider($original, $method);
            if (null === $trait || ! isset($original[$trait][$method])) {
                return false;
            }
            $entry = $original[$trait][$method];
            $parts = explode(' ', $rule['tail']);
            $visibilityChanged = false;
            $finalChanged = false;
            while ([] !== $parts) {
                $modifier = strtolower($parts[0]);
                if (\in_array($modifier, ['public', 'protected', 'private'], true) && ! $visibilityChanged) {
                    $entry['visibility'] = $modifier;
                    $visibilityChanged = true;
                } elseif ('final' === $modifier && ! $finalChanged) {
                    $entry['final'] = true;
                    $finalChanged = true;
                } else {
                    break;
                }
                array_shift($parts);
            }
            if ([] === $parts) {
                if (! isset($selected[$trait][$method]) || isset($changed[$trait][$method])) {
                    return false;
                }
                $changed[$trait][$method] = true;
                $selected[$trait][$method] = $entry;

                continue;
            }
            if (1 !== \count($parts) || \in_array(strtolower($parts[0]), ['final', 'public', 'protected', 'private'], true)) {
                return false;
            }
            $alias = strtolower($parts[0]);
            if ($alias === $method || isset($aliases[$alias])) {
                return false;
            }
            $entry['name'] = $parts[0];
            $aliases[$alias] = $entry;
        }

        return true;
    }

    /** @param Candidates $candidates */
    private function uniqueProvider(array $candidates, string $method): ?string
    {
        $provider = null;
        foreach ($candidates as $trait => $methods) {
            if (! isset($methods[$method])) {
                continue;
            }
            if (null !== $provider) {
                return null;
            }
            $provider = $trait;
        }

        return $provider;
    }
}
