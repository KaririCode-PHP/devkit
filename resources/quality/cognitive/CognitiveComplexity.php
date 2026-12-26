<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Quality;

use PhpParser\Node;
use PhpParser\Node\Expr\ArrowFunction;
use PhpParser\Node\Expr\BinaryOp\BooleanAnd;
use PhpParser\Node\Expr\BinaryOp\BooleanOr;
use PhpParser\Node\Expr\BinaryOp\LogicalAnd;
use PhpParser\Node\Expr\BinaryOp\LogicalOr;
use PhpParser\Node\Expr\Closure;
use PhpParser\Node\Expr\Match_;
use PhpParser\Node\Expr\Ternary;
use PhpParser\Node\Stmt\Break_;
use PhpParser\Node\Stmt\Catch_;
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
 * Candidate cognitive-complexity scorer for Specification §13 and §25.
 *
 * The AST is read without mutation. A homogeneous Boolean-operator run
 * contributes once; nesting adds the current depth to a flow decision.
 * This is a research candidate until the exact differential and gates pass.
 *
 * @internal
 */
final class CognitiveComplexity
{
    private const array NESTED_DECISIONS = [
        If_::class, For_::class, Foreach_::class, While_::class, Do_::class,
        Switch_::class, Match_::class, Catch_::class, Ternary::class,
    ];

    private const array BOOLEAN_OPERATORS = [
        BooleanAnd::class, BooleanOr::class, LogicalAnd::class, LogicalOr::class,
    ];

    public function score(Node $function): int
    {
        return $this->measure($function, 0, null);
    }

    private function measure(Node $node, int $depth, ?Node $parent): int
    {
        $nested = \in_array($node::class, self::NESTED_DECISIONS, true);
        $score = $nested ? 1 + $depth : $this->flatContribution($node, $parent);
        $inner = $depth + ($nested || $node instanceof Closure || $node instanceof ArrowFunction ? 1 : 0);

        foreach ($this->children($node) as $child) {
            $score += $this->measure($child, $inner, $node);
        }

        return $score;
    }

    private function flatContribution(Node $node, ?Node $parent): int
    {
        if (\in_array($node::class, self::BOOLEAN_OPERATORS, true)) {
            return $parent !== null && $node::class === $parent::class ? 0 : 1;
        }

        if ($node instanceof Break_ || $node instanceof Continue_) {
            return $node->num === null ? 0 : 1;
        }

        return $node instanceof Else_ || $node instanceof ElseIf_ || $node instanceof Goto_ ? 1 : 0;
    }

    /** @return iterable<Node> */
    private function children(Node $node): iterable
    {
        foreach ($node->getSubNodeNames() as $name) {
            $value = $node->{$name};
            if ($value instanceof Node) {
                yield $value;
            } elseif (\is_array($value)) {
                yield from $this->nodeItems($value);
            }
        }
    }

    /** @param array<mixed> $values
     *  @return iterable<Node>
     */
    private function nodeItems(array $values): iterable
    {
        foreach ($values as $value) {
            if ($value instanceof Node) {
                yield $value;
            }
        }
    }
}
