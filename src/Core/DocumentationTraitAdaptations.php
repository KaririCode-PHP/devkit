<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

use PhpToken;

/**
 * Select methods from one trait-use group using explicit adaptations.
 *
 * @internal
 *
 * @phpstan-type Entry array{name: string, declaredName: string, owner: string, path: string, sha256: string, line: int, visibility: string, abstract: bool, final: bool, static: bool, origin: string}
 * @phpstan-import-type Context from DocumentationNamespaceResolver
 * @phpstan-type Candidates array<string, array<string, Entry>>
 * @phpstan-type Rule array{trait: ?string, method: string, operation: string, tail: string}
 */
final readonly class DocumentationTraitAdaptations
{
    /** @param Context $context */
    public function __construct(private array $context) {}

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
            $trait = $this->provider($rule, $original);
            if (null === $trait) {
                return false;
            }
            [$entry, $parts] = $this->modifiers($original[$trait][$method], explode(' ', $rule['tail']));
            if ([] === $parts) {
                if (! isset($selected[$trait][$method]) || isset($changed[$trait][$method])) {
                    return false;
                }
                $changed[$trait][$method] = true;
                $selected[$trait][$method] = $entry;

                continue;
            }
            $alias = $this->alias($parts, $method, $aliases);
            if (null === $alias) {
                return false;
            }
            $entry['name'] = $parts[0];
            $aliases[$alias] = $entry;
        }

        return true;
    }

    /**
     * The trait whose method an alias rule adapts: the trait it names, or else the only trait that
     * provides the method; null when that trait does not provide it.
     *
     * @param Rule $rule
     * @param Candidates $original
     */
    private function provider(array $rule, array $original): ?string
    {
        $trait = $rule['trait'] ?? $this->uniqueProvider($original, $rule['method']);

        return null !== $trait && isset($original[$trait][$rule['method']]) ? $trait : null;
    }

    /**
     * Apply the leading visibility and final modifiers of an alias rule to the method, each at most
     * once, and keep the words that follow them.
     *
     * @param Entry $entry
     * @param list<string> $parts
     * @return array{Entry, list<string>}
     */
    private function modifiers(array $entry, array $parts): array
    {
        $visibilityChanged = false;
        $finalChanged = false;
        $consumed = 0;
        foreach ($parts as $part) {
            $modifier = strtolower($part);
            if (\in_array($modifier, ['public', 'protected', 'private'], true) && ! $visibilityChanged) {
                $entry['visibility'] = $modifier;
                $visibilityChanged = true;
            } elseif ('final' === $modifier && ! $finalChanged) {
                $entry['final'] = true;
                $finalChanged = true;
            } else {
                break;
            }
            ++$consumed;
        }

        return [$entry, \array_slice($parts, $consumed)];
    }

    /**
     * The lower-case alias that the rest of an alias rule names: a single word that is not a
     * modifier, differs from the method and is not taken yet; null for anything else.
     *
     * @param non-empty-list<string> $parts
     * @param array<string, Entry> $aliases
     */
    private function alias(array $parts, string $method, array $aliases): ?string
    {
        if (1 !== \count($parts) || \in_array(strtolower($parts[0]), ['final', 'public', 'protected', 'private'], true)) {
            return null;
        }
        $alias = strtolower($parts[0]);

        return $alias === $method || isset($aliases[$alias]) ? null : $alias;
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
