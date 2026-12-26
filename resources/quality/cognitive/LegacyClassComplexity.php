<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Quality;

use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\BinaryOp\BooleanAnd;
use PhpParser\Node\Expr\Closure;
use PhpParser\Node\Expr\Ternary;
use PhpParser\Node\Stmt\Break_;
use PhpParser\Node\Stmt\Catch_;
use PhpParser\Node\Stmt\Class_;
use PhpParser\Node\Stmt\Continue_;
use PhpParser\Node\Stmt\Do_;
use PhpParser\Node\Stmt\Else_;
use PhpParser\Node\Stmt\ElseIf_;
use PhpParser\Node\Stmt\For_;
use PhpParser\Node\Stmt\Foreach_;
use PhpParser\Node\Stmt\Goto_;
use PhpParser\Node\Stmt\If_;
use PhpParser\Node\Stmt\Switch_;
use PhpParser\Node\Stmt\While_;

/**
 * Conservative preservation of the optional legacy 1.2.0 class budget.
 *
 * Unlike the normative 1.3.0 method metric, 1.2.0 adds nesting only when
 * an incrementing node is deeper than the previous incrementing node.
 * Its visitor retains the previous depth between methods. Resetting that
 * depth to zero for each method makes the class sum deterministic and
 * cannot reduce any legacy method contribution: only its first increment
 * can differ, and a lower initial depth can only add nesting.
 *
 * @internal
 */
final class LegacyClassComplexity
{
    private const array NESTING = [
        If_::class, For_::class, While_::class, Catch_::class,
        Closure::class, Foreach_::class, Do_::class, Ternary::class,
    ];

    private const array INCREMENTING = [
        If_::class, Else_::class, ElseIf_::class, Switch_::class,
        For_::class, Foreach_::class, While_::class, Do_::class,
        Catch_::class, BooleanAnd::class, Ternary::class,
    ];

    public function score(Class_ $class): int
    {
        $sum = 0;
        foreach ($class->getMethods() as $method) {
            $previous = 0;
            $sum += $this->visit($method, 1, $previous);
        }

        return $sum;
    }

    private function visit(Node $node, int $level, int &$previous): int
    {
        $level += $this->matches($node, self::NESTING) ? 1 : 0;
        $score = $this->increment($node, $level, $previous);

        foreach ($node->getSubNodeNames() as $name) {
            $score += $this->visitValue($node->{$name}, $level, $previous);
        }

        return $score;
    }

    private function increment(Node $node, int $level, int &$previous): int
    {
        $jump = $this->isJump($node);
        if (! $jump && ! $this->matches($node, self::INCREMENTING)) {
            return 0;
        }

        $score = 1;
        if (! $jump && $level > 1 && $previous < $level) {
            $score += $level - 2;
        }

        $previous = $level;

        return $score;
    }

    /** @param list<class-string<Node>> $types */
    private function matches(Node $node, array $types): bool
    {
        foreach ($types as $type) {
            if ($node instanceof $type) {
                return true;
            }
        }

        return false;
    }

    private function isJump(Node $node): bool
    {
        return $node instanceof Goto_
            || (($node instanceof Break_ || $node instanceof Continue_) && $node->num instanceof Expr);
    }

    private function visitValue(mixed $value, int $level, int &$previous): int
    {
        if ($value instanceof Node) {
            return $this->visit($value, $level, $previous);
        }

        $score = 0;
        if (\is_array($value)) {
            foreach ($value as $child) {
                if ($child instanceof Node) {
                    $score += $this->visit($child, $level, $previous);
                }
            }
        }

        return $score;
    }
}
