<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Research\ReferenceFlow;

use KaririCode\Parser\Semantic\LocalAliasRelations;

/**
 * What the P4.2 experiment knows about the local variables of one function body at one point: whether
 * each holds request data, which names share a reference, and which arrays a loop by reference walks.
 * Research code: see docs/research/PHP-SECURITY-RESEARCH.md.
 *
 * An array is one cell. While a loop by reference walks an array, its cell holds the elements the loop
 * has left behind, `$pending` the elements it has not reached, and the value variable the element it
 * is on.
 */
final class FlowState
{
    public const int CLEAN = 0;

    /** The value went through something the experiment does not model. */
    public const int UNKNOWN = 1;

    public const int TAINTED = 2;

    /** @var array<string, int> Variables that are not clean, by name. */
    public array $levels = [];

    /** @var array<string, array<string, true>> The arrays an element of which a variable may refer to. */
    public array $bound = [];

    /** @var array<string, int> The elements a loop by reference has not reached, by array. */
    public array $pending = [];

    /** Whether a request value or an unknown value left the local variables. */
    public bool $escaped = false;

    public LocalAliasRelations $aliases;

    public function __construct()
    {
        $this->aliases = LocalAliasRelations::empty();
    }

    /** What reading the variable yields: its cell, the elements a loop has not reached and the elements references hold. */
    public function read(string $name): int
    {
        $level = max($this->levels[$name] ?? self::CLEAN, $this->pending[$name] ?? self::CLEAN);
        foreach ($this->bound as $variable => $arrays) {
            if (isset($arrays[$name])) {
                $level = max($level, $this->levels[$variable] ?? self::CLEAN);
            }
        }

        return $level;
    }

    /** `$name = <value>`: a name that shares the reference for certain takes the value, one that may share it keeps its own as well. */
    public function write(string $name, int $level): void
    {
        $certain = $this->aliases->definiteWriteTargets($name);
        foreach ($this->aliases->affectedByWrite($name) as $target) {
            if (! \in_array($target, $certain, true)) {
                $this->raise($target, $level);

                continue;
            }
            $this->set($target, $level);
            // A new array value: references into the old one no longer belong to this variable.
            foreach (array_keys($this->bound) as $variable) {
                $this->unbind($variable, $target);
            }
            if (isset($this->pending[$target])) {
                $this->pending[$target] = $level;
            }
        }
    }

    /** `$name[...] = <value>`: the value joins what the elements hold, wherever a loop or a reference keeps them. */
    public function writeElement(string $name, int $level): void
    {
        foreach ($this->aliases->affectedByWrite($name) as $target) {
            $this->cloud($target, $level);
        }
    }

    /** A call may have written the variable through a by-reference parameter: its value is not known any more. */
    public function obscure(string $name): void
    {
        $certain = $this->aliases->definiteWriteTargets($name);
        foreach ($this->aliases->affectedByWrite($name) as $target) {
            if (\in_array($target, $certain, true)) {
                $this->levels[$target] = self::UNKNOWN;
            }
            $this->cloud($target, self::UNKNOWN);
        }
    }

    /** `$target = &$source`. */
    public function alias(string $target, string $source): void
    {
        $this->aliases = $this->aliases->bind($target, $source);
        $this->set($target, $this->levels[$source] ?? self::CLEAN);
    }

    /** `unset($name)`: the name is gone; an element it referred to keeps its value. */
    public function drop(string $name): void
    {
        $this->release($name);
        $this->aliases = $this->aliases->detach($name);
        unset($this->levels[$name], $this->pending[$name]);
        foreach (array_keys($this->bound) as $variable) {
            $this->unbind($variable, $name);
        }
    }

    /**
     * A loop by reference is about to start: no element of the array is behind it yet. The entry in
     * `$pending` stays, even when clean, for as long as the loop may be running: a new value given to
     * the array then becomes what the loop has not reached.
     */
    public function enterLoop(string $array): void
    {
        $level = $this->read($array);
        unset($this->levels[$array]);
        $this->pending[$array] = $level;
    }

    /** The loop moves on: the element it leaves keeps its value, and the value variable refers to one not reached before. */
    public function iterate(string $array, string $value, ?string $key): void
    {
        $this->release($value);
        $element = $this->pending[$array] ?? self::CLEAN;
        $this->set($value, $element);
        $this->bound[$value] = [$array => true];
        if (null !== $key) {
            $this->write($key, max($element, $this->levels[$array] ?? self::CLEAN));
        }
    }

    /** The loop ended by itself: it reached every element. The value variable still refers to the last one. */
    public function exhaust(string $array): void
    {
        unset($this->pending[$array]);
    }

    public function join(self $other): self
    {
        $joined = clone $this;
        foreach ($other->levels as $name => $level) {
            $joined->raise($name, $level);
        }
        foreach ($other->pending as $array => $level) {
            $joined->pending[$array] = max($joined->pending[$array] ?? self::CLEAN, $level);
        }
        foreach ($other->bound as $variable => $arrays) {
            $joined->bound[$variable] = ($joined->bound[$variable] ?? []) + $arrays;
        }
        $joined->escaped = $this->escaped || $other->escaped;
        $joined->aliases = $this->aliases->join($other->aliases);

        return $joined;
    }

    public function equals(self $other): bool
    {
        return $this->escaped === $other->escaped
            && $this->sorted($this->levels) === $this->sorted($other->levels)
            && $this->sorted($this->pending) === $this->sorted($other->pending)
            && $this->sorted(array_map($this->sorted(...), $this->bound)) === $this->sorted(array_map($this->sorted(...), $other->bound))
            && $this->aliases->equivalent($other->aliases);
    }

    private function set(string $name, int $level): void
    {
        if (self::CLEAN === $level) {
            unset($this->levels[$name]);
        } else {
            $this->levels[$name] = $level;
        }
    }

    private function raise(string $name, int $level): void
    {
        $this->set($name, max($this->levels[$name] ?? self::CLEAN, $level));
    }

    /** One of the elements of the array may now hold the value: any of the places that keep its elements. */
    private function cloud(string $array, int $level): void
    {
        $this->raise($array, $level);
        if (isset($this->pending[$array])) {
            $this->pending[$array] = max($this->pending[$array], $level);
        }
        foreach ($this->bound as $variable => $arrays) {
            if (isset($arrays[$array])) {
                $this->raise($variable, $level);
            }
        }
    }

    /** The variable gives up the elements it referred to: they keep its value. */
    private function release(string $name): void
    {
        foreach (array_keys($this->bound[$name] ?? []) as $array) {
            $this->raise($array, $this->levels[$name] ?? self::CLEAN);
        }
        unset($this->bound[$name]);
    }

    private function unbind(string $variable, string $array): void
    {
        unset($this->bound[$variable][$array]);
        if ([] === ($this->bound[$variable] ?? null)) {
            unset($this->bound[$variable]);
        }
    }

    /**
     * @template T
     *
     * @param array<string, T> $values
     *
     * @return array<string, T>
     */
    private function sorted(array $values): array
    {
        ksort($values);

        return $values;
    }
}
