<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Quality;

use PhpParser\Node;
use PhpParser\Node\Expr;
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
 * Reference: tomasvotruba/cognitive-complexity 1.3.0. An elseif or else
 * contributes one point without adding a level of its own; its children
 * inherit the enclosing If_ level. Explicit break/continue operands,
 * including 1, contribute one. Anonymous-class method bodies are traversed
 * in the enclosing function and recursive calls have no special increment.
 * These are reference-compatibility choices, not claims of equivalence to
 * every variant of the SonarSource metric or the separate nesting budget.
 * This is a research candidate until the exact differential and gates pass.
 *
 * @internal
 */
final class CognitiveComplexity
{
    public const string REFERENCE_VERSION = '1.3.0';

    /** The highest score that the Specification allows a method; a project may only ask for less. */
    public const int LIMIT = 15;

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
            return $parent instanceof Node && $node::class === $parent::class ? 0 : 1;
        }

        if ($node instanceof Break_ || $node instanceof Continue_) {
            return $node->num instanceof Expr ? 1 : 0;
        }

        return $node instanceof Else_ || $node instanceof ElseIf_ || $node instanceof Goto_ ? 1 : 0;
    }

    /** @return iterable<Node> */
    private function children(Node $node): iterable
    {
        foreach ($node->getSubNodeNames() as $name) {
            yield from $this->nodes($node->{$name});
        }
    }

    /** @return iterable<Node> The nodes that a member of a node holds: the member itself, or the entries of a list */
    private function nodes(mixed $member): iterable
    {
        if ($member instanceof Node) {
            yield $member;
        }
        foreach (\is_array($member) ? $member : [] as $item) {
            if (! $item instanceof Node) {
                continue;
            }
            yield $item;
        }
    }
}
