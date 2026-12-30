<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

use KaririCode\Devkit\Documentation\ComposedMethod;
use KaririCode\Devkit\Documentation\CompositionProblem;
use KaririCode\Devkit\Documentation\Modifier;
use KaririCode\Devkit\Documentation\NamespaceContext;
use KaririCode\Devkit\Documentation\Origin;
use KaririCode\Devkit\Documentation\TraitAdaptation;
use KaririCode\Devkit\Documentation\TraitAlias;
use KaririCode\Devkit\Documentation\TraitOperator;
use KaririCode\Devkit\Documentation\Visibility;
use PhpToken;

/**
 * Chooses the methods that a PHP type takes from the traits of one `use` statement, by the rules of its adaptation
 * block.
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
        $selected = $this->preferred($rules, $candidates);
        if (null === $selected) {
            return CompositionProblem::TraitPrecedenceUnresolved;
        }
        $groups = $this->adapted($rules, $candidates, $selected);
        if (null === $groups) {
            return CompositionProblem::TraitAliasUnresolved;
        }
        $methods = [];
        foreach ($groups as $group) {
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
     * The methods that the `insteadof` rules leave to each trait; null when one of the rules does not fit the traits.
     *
     * @param list<TraitAdaptation> $rules
     * @param Candidates $original
     * @return Candidates|null
     */
    private function preferred(array $rules, array $original): ?array
    {
        $selected = $original;
        $seen = [];
        foreach ($rules as $rule) {
            if (TraitOperator::InsteadOf !== $rule->operator) {
                continue;
            }
            $winner = $rule->trait;
            $method = $rule->method;
            if (null === $winner || ! isset($original[$winner][$method]) || isset($seen[$method])) {
                return null;
            }
            $seen[$method] = true;
            foreach (explode(' , ', $rule->operand) as $name) {
                $loser = $this->traitKey($name);
                if ($winner === $loser || ! isset($original[$loser][$method])) {
                    return null;
                }
                unset($selected[$loser][$method]);
            }
        }

        return $selected;
    }

    /**
     * The selected methods as the `as` rules change them, one group for each trait, and last the group of those that a
     * rule gives another name; null when one of the rules does not fit the traits.
     *
     * @param list<TraitAdaptation> $rules
     * @param Candidates $original
     * @param Candidates $selected
     * @return list<array<string, ComposedMethod>>|null
     */
    private function adapted(array $rules, array $original, array $selected): ?array
    {
        $aliases = [];
        $changed = [];
        foreach ($rules as $rule) {
            if (TraitOperator::As !== $rule->operator) {
                continue;
            }
            $method = $rule->method;
            $trait = $this->provider($rule, $original);
            if (null === $trait) {
                return null;
            }
            $change = new TraitAlias($rule->operand);
            $adapted = $change->adapt($original[$trait][$method]);
            if ([] === $change->names) {
                if (! isset($selected[$trait][$method]) || isset($changed[$trait][$method])) {
                    return null;
                }
                $changed[$trait][$method] = true;
                $selected[$trait][$method] = $adapted;

                continue;
            }
            $alias = $this->alias($change->names, $method, $aliases);
            if (null === $alias) {
                return null;
            }
            $aliases[$alias] = $adapted->renamed($change->names[0]);
        }

        return [...array_values($selected), $aliases];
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
