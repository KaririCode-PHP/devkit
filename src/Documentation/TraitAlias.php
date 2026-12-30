<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Documentation;

/**
 * What an `as` statement of a trait adaptation block gives a method: a visibility and finality, each written at most
 * once, and the words after them, which are its new name when there is one.
 *
 * @internal
 */
final readonly class TraitAlias
{
    public ?Visibility $visibility;
    public bool $final;

    /** @var list<string> */
    public array $names;

    /** @param string $operand What follows `as`, with one space between its words */
    public function __construct(string $operand)
    {
        $words = explode(' ', $operand);
        $visibility = null;
        $final = false;
        foreach ($words as $position => $word) {
            $modifier = strtolower($word);
            $named = Visibility::tryFrom($modifier);
            if ($named instanceof Visibility && ! $visibility instanceof Visibility) {
                $visibility = $named;
            } elseif (Modifier::Final->value === $modifier && ! $final) {
                $final = true;
            } else {
                break;
            }
            unset($words[$position]);
        }
        $this->visibility = $visibility;
        $this->final = $final;
        $this->names = array_values($words);
    }

    /** The method with that visibility and finality, under the name it has. */
    public function adapt(ComposedMethod $method): ComposedMethod
    {
        return $method->adapted($this->visibility ?? $method->visibility, $this->final || $method->final);
    }
}
