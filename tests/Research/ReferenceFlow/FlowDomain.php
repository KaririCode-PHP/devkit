<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Research\ReferenceFlow;

use KaririCode\Parser\AST\Expr;
use KaririCode\Parser\AST\Node;
use KaririCode\Parser\AST\Stmt;
use KaririCode\Parser\Contract\DataFlowDomain;
use KaririCode\Parser\Enum\FlowEdgeKind;
use KaririCode\Parser\Enum\InterpolationKind;
use KaririCode\Parser\Enum\TokenKind;
use KaririCode\Parser\Semantic\ControlFlowGraph;

/**
 * The domain the P4.2 experiment gives to the data-flow solver of KaririCode Parser: how each statement
 * and expression of the model changes a FlowState. Research code: see
 * docs/research/PHP-SECURITY-RESEARCH.md. BodyScope has accepted the body before this class reads it.
 *
 * @implements DataFlowDomain<FlowState>
 */
final class FlowDomain implements DataFlowDomain
{
    /** Built-in functions whose result holds no request data. */
    private const array ESCAPING = ['htmlspecialchars' => true, 'htmlentities' => true];

    /** Built-in functions whose result holds what their arguments hold. */
    private const array PASSING = [
        'trim' => true, 'ltrim' => true, 'rtrim' => true, 'strtolower' => true, 'strtoupper' => true, 'ucfirst' => true,
        'nl2br' => true, 'sprintf' => true, 'implode' => true, 'substr' => true, 'str_repeat' => true, 'strval' => true,
    ];

    /** Operators whose result is a number or a boolean, whatever the operands hold. */
    private const array PLAIN_RESULT = [
        'Minus' => true, 'Asterisk' => true, 'Slash' => true, 'Percent' => true, 'Power' => true, 'ShiftLeft' => true,
        'ShiftRight' => true, 'BoolNot' => true, 'Plus:unary' => true, 'Spaceship' => true, 'Equal' => true,
        'Identical' => true, 'NotEqual' => true, 'NotIdentical' => true, 'Less' => true, 'LessEqual' => true,
        'Greater' => true, 'GreaterEqual' => true, 'KwInstanceof' => true, 'KwXor' => true, 'KwThrow' => true,
    ];

    /** Operators that run their right operand only for some values of the left one. */
    private const array SHORT_CIRCUIT = ['BoolAnd' => true, 'BoolOr' => true, 'KwAnd' => true, 'KwOr' => true];

    /** Casts whose result is a number, a boolean or null. */
    private const array PLAIN_CAST = ['CastInt' => true, 'CastFloat' => true, 'CastBool' => true, 'CastUnset' => true, 'CastVoid' => true];

    private FlowState $state;

    /** @var array<int, int>|null What reached each sink, by line, while observing; null while solving. */
    private ?array $observed = null;

    /**
     * @param array<int, string>  $loops    the array of each loop by reference, by the object id of the node that names it
     * @param array<string, true> $declared the functions the file declares, by lowercase name
     */
    public function __construct(private readonly array $loops, private readonly array $declared)
    {
        $this->state = new FlowState();
    }

    #[\Override]
    public function transfer(?Node $node, object $input, FlowEdgeKind $edge): FlowState
    {
        if (null === $node) {
            return $input;
        }
        $this->state = clone $input;
        $this->apply($node, $edge);

        // A statement that throws may have run in part.
        return FlowEdgeKind::Exception === $edge ? $input->join($this->state) : $this->state;
    }

    #[\Override]
    public function join(object $left, object $right): FlowState
    {
        return $left->join($right);
    }

    #[\Override]
    public function equivalent(object $left, object $right): bool
    {
        return $left->equals($right);
    }

    /**
     * What reaches each sink once the solver has ended: every statement runs once more on its final state.
     *
     * @param array<int, FlowState> $states
     *
     * @return array<int, int> the highest level at each sink line
     */
    public function observe(ControlFlowGraph $graph, array $states): array
    {
        $this->observed = [];
        foreach ($states as $vertex => $state) {
            foreach ($graph->successors($vertex) as $edge) {
                $this->transfer($graph->vertices[$vertex] ?? null, $state, $edge['kind']);
            }
        }
        $observed = $this->observed;
        $this->observed = null;

        return $observed;
    }

    private function apply(Node $node, FlowEdgeKind $edge): void
    {
        if (isset($this->loops[spl_object_id($node)])) {
            $this->state->enterLoop($this->loops[spl_object_id($node)]);
        } elseif ($node instanceof Stmt\ForEachNode) {
            $this->advance($node, $edge);
        } elseif ($node instanceof Stmt\ExpressionStmtNode) {
            $this->level($node->expression());
        } elseif ($node instanceof Stmt\EchoNode) {
            foreach ($node->expressions() as $expression) {
                $this->sink($node, $this->level($expression));
            }
        } elseif ($node instanceof Stmt\UnsetNode) {
            foreach ($node->variables() as $variable) {
                $name = BodyScope::local($variable);
                null === $name ? $this->level($variable) : $this->state->drop($name);
            }
        } elseif ($node instanceof Stmt\ReturnNode && null !== $node->value()) {
            $this->level($node->value());
        } elseif ($node instanceof Stmt\ThrowNode && null !== $node->expression()) {
            $this->level($node->expression());
        } elseif ($node instanceof Stmt\CatchNode) {
            if (FlowEdgeKind::CatchMatch === $edge && null !== $node->variable()) {
                $this->state->write($node->variable(), $this->outside());
            }
        } elseif (str_starts_with($node::class, 'KaririCode\Parser\AST\Expr\\')) {
            $this->level($node);
        }
    }

    private function advance(Stmt\ForEachNode $loop, FlowEdgeKind $edge): void
    {
        $value = $loop->valueVariable();
        $key = BodyScope::local($loop->keyVariable());
        if ($value instanceof Expr\UnaryNode) {
            $array = self::name($loop->iterable());
            match ($edge) {
                FlowEdgeKind::Iterate => $this->state->iterate($array, self::name($value->operand()), $key),
                FlowEdgeKind::Exhausted => $this->state->exhaust($array),
                default => null,
            };

            return;
        }
        if (FlowEdgeKind::Iterate !== $edge) {
            return;
        }
        $level = $this->level($loop->iterable());
        $this->state->write(self::name($value), $level);
        if (null !== $key) {
            $this->state->write($key, $level);
        }
    }

    /** The level of the value of an expression; the state takes the effects of evaluating it. */
    private function level(Node $node): int
    {
        return match (true) {
            $node instanceof Expr\LiteralNode, $node instanceof Expr\NameNode => FlowState::CLEAN,
            $node instanceof Expr\VariableNode => $this->variable($node->name()),
            $node instanceof Expr\ArrayAccessNode => $this->element($node),
            $node instanceof Expr\ArrayLiteralNode => $this->highest($node->items()),
            $node instanceof Expr\ArrayItemNode => max(null === $node->key() ? FlowState::CLEAN : $this->level($node->key()), $this->level($node->value())),
            $node instanceof Expr\AssignNode => $this->assign($node),
            $node instanceof Expr\BinaryNode => $this->binary($node),
            $node instanceof Expr\UnaryNode => $this->plain($this->level($node->operand()), $node->operator()->name . (TokenKind::Plus === $node->operator() ? ':unary' : '')),
            $node instanceof Expr\CastNode => isset(self::PLAIN_CAST[$node->castKind()->name]) ? $this->discard($node->operand()) : $this->level($node->operand()),
            $node instanceof Expr\CoalesceNode => $this->alternatives([$node->right()], true, $this->level($node->left())),
            $node instanceof Expr\TernaryNode => $this->ternary($node),
            $node instanceof Expr\InterpolatedStringNode => $this->interpolation($node),
            $node instanceof Expr\IssetNode => $this->discard(...$node->variables()),
            $node instanceof Expr\EmptyNode => $this->discard($node->expression()),
            $node instanceof Expr\PrintNode => $this->sink($node, $this->level($node->operand())),
            $node instanceof Expr\FunctionCallNode => $this->call($node),
            $node instanceof Expr\MethodCallNode => $this->opaque([$node->object(), $node->nameExpression()], $node->arguments()),
            $node instanceof Expr\StaticCallNode => $this->opaque([$node->class_(), $node->nameExpression()], $node->arguments()),
            $node instanceof Expr\NewNode => $this->opaque([$node->class_()], $node->arguments()),
            $node instanceof Expr\PropertyAccessNode => $this->opaque([$node->object(), $node->nameExpression()], []),
            $node instanceof Expr\ClassConstAccessNode => $this->classMember($node),
            $node instanceof Expr\NamedArgumentNode => $this->level($node->value()),
            $node instanceof Expr\SpreadNode => $this->level($node->operand()),
            default => throw new \LogicException('A node outside the model reached the analysis: ' . $node::class),
        };
    }

    private function variable(string $name): int
    {
        return match (true) {
            isset(BodyScope::SOURCES[$name]) => FlowState::TAINTED,
            isset(BodyScope::UNKNOWN[$name]) => FlowState::UNKNOWN,
            '$this' === $name => FlowState::CLEAN,
            default => $this->state->read($name),
        };
    }

    private function element(Expr\ArrayAccessNode $node): int
    {
        $level = $this->level($node->array());
        if (null !== $node->index()) {
            $this->level($node->index());
        }

        return $level;
    }

    private function assign(Expr\AssignNode $node): int
    {
        $target = $node->target();
        $value = $node->value();
        if ($value instanceof Expr\UnaryNode && BodyScope::isReference($value)) {
            $this->state->alias(self::name($target), self::name($value->operand()));

            return $this->state->read(self::name($target));
        }
        $level = match ($node->operator()) {
            TokenKind::Assign => $this->level($value),
            TokenKind::CoalesceAssign => $this->alternatives([$value], true, $this->level($target)),
            default => max($this->level($target), $this->level($value)),
        };
        $this->store($target, $level);

        return $level;
    }

    /** Writes a value to a variable, to an element of it, or to something outside the local variables. */
    private function store(Node $target, int $level): void
    {
        $base = $target;
        while ($base instanceof Expr\ArrayAccessNode) {
            if (null !== $base->index()) {
                $this->level($base->index());
            }
            $base = $base->array();
        }
        $name = BodyScope::local($base);
        if (null !== $name) {
            $base === $target ? $this->state->write($name, $level) : $this->state->writeElement($name, $level);

            return;
        }
        if ($base instanceof Expr\VariableNode && isset(BodyScope::SOURCES[$base->name()])) {
            return;
        }
        // A property, a static property, a superglobal that is not a source or the result of a call.
        $this->level($base);
        $this->state->escaped = $this->state->escaped || FlowState::CLEAN !== $level;
    }

    private function binary(Expr\BinaryNode $node): int
    {
        $operator = $node->operator()->name;
        if (isset(self::SHORT_CIRCUIT[$operator])) {
            $this->level($node->left());
            $this->alternatives([$node->right()], true, FlowState::CLEAN);

            return FlowState::CLEAN;
        }

        return $this->plain(max($this->level($node->left()), $this->level($node->right())), $operator);
    }

    private function ternary(Expr\TernaryNode $node): int
    {
        $condition = $this->level($node->condition());

        return null === $node->thenBranch()
            ? $this->alternatives([$node->elseBranch()], true, $condition)
            : $this->alternatives([$node->thenBranch(), $node->elseBranch()], false, FlowState::CLEAN);
    }

    private function interpolation(Expr\InterpolatedStringNode $node): int
    {
        $level = $this->highest($node->parts());
        if (InterpolationKind::ShellExec !== $node->interpolationKind()) {
            return $level;
        }
        $this->state->escaped = $this->state->escaped || FlowState::CLEAN !== $level;

        return $this->outside();
    }

    private function call(Expr\FunctionCallNode $node): int
    {
        $callee = $node->callee();
        $name = $callee instanceof Expr\NameNode ? strtolower(ltrim($callee->name(), '\\')) : null;
        if (null === $name || str_contains($name, '\\') || isset($this->declared[$name]) || ! \function_exists($name)) {
            return $this->opaque([$callee instanceof Expr\NameNode ? null : $callee], $node->arguments());
        }
        $function = new \ReflectionFunction($name);
        if (! $function->isInternal()) {
            return $this->opaque([], $node->arguments());
        }
        if (isset(self::ESCAPING[$name])) {
            return $this->discard(...$node->arguments());
        }

        return isset(self::PASSING[$name]) ? $this->highest($node->arguments()) : $this->opaque([], $node->arguments(), $function);
    }

    /**
     * Something the experiment does not follow: a call, an object creation, a property. A local variable
     * that may be taken by reference becomes unknown, and what is given away may come back from anywhere.
     *
     * @param list<Node|null> $parts     the expressions evaluated before the arguments
     * @param list<Node>      $arguments
     */
    private function opaque(array $parts, array $arguments, ?\ReflectionFunction $function = null): int
    {
        foreach ($parts as $part) {
            if (null !== $part && ! $part instanceof Expr\NameNode) {
                $this->level($part);
            }
        }
        $given = FlowState::CLEAN;
        foreach ($arguments as $position => $argument) {
            $given = max($given, $this->level($argument));
            if (! self::mayBind($function, $argument, $position)) {
                continue;
            }
            $base = $argument instanceof Expr\NamedArgumentNode ? $argument->value() : ($argument instanceof Expr\SpreadNode ? $argument->operand() : $argument);
            $whole = true;
            while ($base instanceof Expr\ArrayAccessNode) {
                $base = $base->array();
                $whole = false;
            }
            $name = BodyScope::local($base);
            if (null !== $name) {
                $whole ? $this->state->obscure($name) : $this->state->writeElement($name, FlowState::UNKNOWN);
            }
        }
        $this->state->escaped = $this->state->escaped || FlowState::CLEAN !== $given;

        return $this->outside();
    }

    /** Whether the callee may take this argument by reference: PHP tells for a built-in function, anything else may. */
    private static function mayBind(?\ReflectionFunction $function, Node $argument, int $position): bool
    {
        if (null === $function) {
            return true;
        }
        $parameters = $function->getParameters();
        if ($argument instanceof Expr\SpreadNode) {
            return [] !== array_filter($parameters, static fn (\ReflectionParameter $parameter): bool => $parameter->isPassedByReference());
        }
        foreach ($parameters as $index => $parameter) {
            $named = $argument instanceof Expr\NamedArgumentNode;
            if ($named ? $parameter->getName() === $argument->name() : ($index === $position || ($parameter->isVariadic() && $index < $position))) {
                return $parameter->isPassedByReference();
            }
        }

        return $argument instanceof Expr\NamedArgumentNode;
    }

    /** The value of something the experiment does not follow. */
    private function outside(): int
    {
        return $this->state->escaped ? FlowState::UNKNOWN : FlowState::CLEAN;
    }

    /**
     * Expressions of which at most one runs, or none of them when $skippable: the state is what any of
     * those runs leaves, and the level the highest of them and of $level.
     *
     * @param list<Node> $nodes
     */
    private function alternatives(array $nodes, bool $skippable, int $level): int
    {
        $start = $this->state;
        $joined = $skippable ? $start : null;
        foreach ($nodes as $node) {
            $this->state = clone $start;
            $level = max($level, $this->level($node));
            $joined = null === $joined ? $this->state : $joined->join($this->state);
        }
        $this->state = $joined ?? $start;

        return $level;
    }

    /** @param list<Node> $nodes */
    private function highest(array $nodes): int
    {
        $level = FlowState::CLEAN;
        foreach ($nodes as $node) {
            $level = max($level, $this->level($node));
        }

        return $level;
    }

    /** Evaluates expressions for their effects: the result holds no request data whatever they hold. */
    private function discard(?Node ...$nodes): int
    {
        foreach ($nodes as $node) {
            if (null !== $node) {
                $this->level($node);
            }
        }

        return FlowState::CLEAN;
    }

    private function plain(int $level, string $operator): int
    {
        return isset(self::PLAIN_RESULT[$operator]) ? FlowState::CLEAN : $level;
    }

    /** Records what an `echo` or a `print` receives; the result of `print` itself is a number. */
    private function sink(Node $at, int $level): int
    {
        if (null !== $this->observed) {
            $line = $at->span()->start->line;
            $this->observed[$line] = max($this->observed[$line] ?? FlowState::CLEAN, $level);
        }

        return FlowState::CLEAN;
    }

    /** A class constant holds no request data; a static property is outside the local variables. */
    private function classMember(Expr\ClassConstAccessNode $node): int
    {
        $name = $node->nameExpression();
        $level = $this->opaque([$node->class_(), $name instanceof Expr\VariableNode ? null : $name], []);

        return null === $name && ! str_starts_with($node->member(), '$') ? FlowState::CLEAN : $level;
    }

    private static function name(Node $node): string
    {
        return BodyScope::local($node) ?? throw new \LogicException('A local variable was expected.');
    }
}
