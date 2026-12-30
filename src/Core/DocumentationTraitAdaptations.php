<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

use KaririCode\Devkit\Documentation\ComposedMethod;
use KaririCode\Devkit\Documentation\CompositionProblem;
use KaririCode\Devkit\Documentation\Modifier;
use KaririCode\Devkit\Documentation\NamespaceContext;
use KaririCode\Devkit\Documentation\Origin;
use KaririCode\Devkit\Documentation\TraitAdaptation;
use KaririCode\Devkit\Documentation\TraitOperator;
use KaririCode\Devkit\Documentation\Visibility;
use PhpToken;

/**
 * Select methods from one trait-use group using explicit adaptations.
 *
 * @internal
 *
 * @phpstan-type Candidates array<string, array<string, ComposedMethod>>
 */
final readonly class DocumentationTraitAdaptations
{
    public function __construct(private NamespaceContext $context) {}

    /**
     * The methods the group gives by lower-case name, or why the adaptations do not settle them. The
     * candidates are the methods of each trait, both by lower-case name.
     *
     * @param Candidates $candidates
     * @param array<string, ComposedMethod> $own
     * @return array<string, ComposedMethod>|CompositionProblem
     */
    public function select(array $candidates, ?string $block, array $own): array|CompositionProblem
    {
        $rules = $this->rules($block);
        if (null === $rules) {
            return CompositionProblem::TraitAdaptationUnsupported;
        }
        $selected = $candidates;
        if (! $this->precedence($rules, $candidates, $selected)) {
            return CompositionProblem::TraitPrecedenceUnresolved;
        }
        $aliases = [];
        if (! $this->aliases($rules, $candidates, $selected, $aliases)) {
            return CompositionProblem::TraitAliasUnresolved;
        }
        $methods = [];
        foreach ([...array_values($selected), $aliases] as $group) {
            foreach ($group as $key => $candidate) {
                if (isset($own[$key])) {
                    continue;
                }
                $method = $candidate->from(Origin::Trait);
                if (isset($methods[$key]) && ! $methods[$key]->equals($method)) {
                    return CompositionProblem::TraitMethodCollision;
                }
                $methods[$key] = $method;
            }
        }

        return $methods;
    }

    /** @return list<TraitAdaptation>|null Null when a statement of the block is none that this class knows */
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
            $rules[] = new TraitAdaptation(
                trait: '' === $parts[1] ? null : $this->traitKey($parts[1]),
                method: strtolower($parts[2]),
                operator: TraitOperator::from(strtolower($parts[3])),
                operand: $parts[4],
            );
        }

        return $rules;
    }

    private function traitKey(string $name): string
    {
        return strtolower(new DocumentationNamespaceResolver([])->resolve($name, $this->context));
    }

    /**
     * @param list<TraitAdaptation> $rules
     * @param Candidates $original
     * @param Candidates $selected
     */
    private function precedence(array $rules, array $original, array &$selected): bool
    {
        $seen = [];
        foreach ($rules as $rule) {
            if (TraitOperator::InsteadOf !== $rule->operator) {
                continue;
            }
            $winner = $rule->trait;
            $method = $rule->method;
            if (null === $winner || ! isset($original[$winner][$method]) || isset($seen[$method])) {
                return false;
            }
            $seen[$method] = true;
            foreach (explode(' , ', $rule->operand) as $name) {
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
     * @param list<TraitAdaptation> $rules
     * @param Candidates $original
     * @param Candidates $selected
     * @param array<string, ComposedMethod> $aliases
     */
    private function aliases(array $rules, array $original, array &$selected, array &$aliases): bool
    {
        $changed = [];
        foreach ($rules as $rule) {
            if (TraitOperator::As !== $rule->operator) {
                continue;
            }
            $method = $rule->method;
            $trait = $this->provider($rule, $original);
            if (null === $trait) {
                return false;
            }
            [$adapted, $words] = $this->modifiers($original[$trait][$method], explode(' ', $rule->operand));
            if ([] === $words) {
                if (! isset($selected[$trait][$method]) || isset($changed[$trait][$method])) {
                    return false;
                }
                $changed[$trait][$method] = true;
                $selected[$trait][$method] = $adapted;

                continue;
            }
            $alias = $this->alias($words, $method, $aliases);
            if (null === $alias) {
                return false;
            }
            $aliases[$alias] = $adapted->renamed($words[0]);
        }

        return true;
    }

    /**
     * The trait whose method an alias rule adapts: the trait it names, or else the only trait that
     * provides the method; null when that trait does not provide it.
     *
     * @param Candidates $original
     */
    private function provider(TraitAdaptation $rule, array $original): ?string
    {
        $trait = $rule->trait ?? $this->uniqueProvider($original, $rule->method);

        return null !== $trait && isset($original[$trait][$rule->method]) ? $trait : null;
    }

    /**
     * Apply the leading visibility and final modifiers of an alias rule to the method, each at most
     * once, and keep the words that follow them.
     *
     * @param list<string> $words
     * @return array{ComposedMethod, list<string>}
     */
    private function modifiers(ComposedMethod $method, array $words): array
    {
        $visibility = null;
        $final = false;
        $consumed = 0;
        foreach ($words as $word) {
            $modifier = strtolower($word);
            $named = Visibility::tryFrom($modifier);
            if ($named instanceof Visibility && ! $visibility instanceof Visibility) {
                $visibility = $named;
            } elseif (Modifier::Final->value === $modifier && ! $final) {
                $final = true;
            } else {
                break;
            }
            ++$consumed;
        }

        return [$method->adapted($visibility ?? $method->visibility, $final || $method->final), \array_slice($words, $consumed)];
    }

    /**
     * The lower-case alias that the rest of an alias rule names: a single word that is not a
     * modifier, differs from the method and is not taken yet; null for anything else.
     *
     * @param non-empty-list<string> $words
     * @param array<string, ComposedMethod> $aliases
     */
    private function alias(array $words, string $method, array $aliases): ?string
    {
        $alias = strtolower($words[0]);
        if (1 !== \count($words) || Modifier::Final->value === $alias || Visibility::tryFrom($alias) instanceof Visibility) {
            return null;
        }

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
