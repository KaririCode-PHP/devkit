<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Research\ReferenceFlow;

use KaririCode\Parser\AST\Decl\ClassNode;
use KaririCode\Parser\AST\Decl\FunctionNode;
use KaririCode\Parser\AST\Expr\ArrayAccessNode;
use KaririCode\Parser\AST\Expr\ArrayItemNode;
use KaririCode\Parser\AST\Expr\ArrayLiteralNode;
use KaririCode\Parser\AST\Expr\ArrowFunctionNode;
use KaririCode\Parser\AST\Expr\AssignNode;
use KaririCode\Parser\AST\Expr\BinaryNode;
use KaririCode\Parser\AST\Expr\CastNode;
use KaririCode\Parser\AST\Expr\ClassConstAccessNode;
use KaririCode\Parser\AST\Expr\ClosureNode;
use KaririCode\Parser\AST\Expr\CoalesceNode;
use KaririCode\Parser\AST\Expr\EmptyNode;
use KaririCode\Parser\AST\Expr\FunctionCallNode;
use KaririCode\Parser\AST\Expr\InterpolatedStringNode;
use KaririCode\Parser\AST\Expr\IssetNode;
use KaririCode\Parser\AST\Expr\ListNode;
use KaririCode\Parser\AST\Expr\LiteralNode;
use KaririCode\Parser\AST\Expr\MethodCallNode;
use KaririCode\Parser\AST\Expr\NamedArgumentNode;
use KaririCode\Parser\AST\Expr\NameNode;
use KaririCode\Parser\AST\Expr\NewNode;
use KaririCode\Parser\AST\Expr\PrintNode;
use KaririCode\Parser\AST\Expr\PropertyAccessNode;
use KaririCode\Parser\AST\Expr\SpreadNode;
use KaririCode\Parser\AST\Expr\StaticCallNode;
use KaririCode\Parser\AST\Expr\TernaryNode;
use KaririCode\Parser\AST\Expr\UnaryNode;
use KaririCode\Parser\AST\Expr\VariableNode;
use KaririCode\Parser\AST\Node;
use KaririCode\Parser\AST\Stmt\BlockNode;
use KaririCode\Parser\AST\Stmt\BreakNode;
use KaririCode\Parser\AST\Stmt\CatchNode;
use KaririCode\Parser\AST\Stmt\ContinueNode;
use KaririCode\Parser\AST\Stmt\DoWhileNode;
use KaririCode\Parser\AST\Stmt\EchoNode;
use KaririCode\Parser\AST\Stmt\ExpressionStmtNode;
use KaririCode\Parser\AST\Stmt\FinallyNode;
use KaririCode\Parser\AST\Stmt\ForEachNode;
use KaririCode\Parser\AST\Stmt\ForStmtNode;
use KaririCode\Parser\AST\Stmt\IfNode;
use KaririCode\Parser\AST\Stmt\NopNode;
use KaririCode\Parser\AST\Stmt\ReturnNode;
use KaririCode\Parser\AST\Stmt\SwitchCaseNode;
use KaririCode\Parser\AST\Stmt\SwitchNode;
use KaririCode\Parser\AST\Stmt\ThrowNode;
use KaririCode\Parser\AST\Stmt\TryCatchNode;
use KaririCode\Parser\AST\Stmt\UnsetNode;
use KaririCode\Parser\AST\Stmt\WhileNode;
use KaririCode\Parser\Enum\TokenKind;

/**
 * What one function body holds, read from its syntax before any flow is followed: whether it binds a
 * reference, the first construct outside the model of the P4.2 experiment, its sinks and its loops by
 * reference. Research code: see docs/research/PHP-SECURITY-RESEARCH.md.
 *
 * Only listed node classes are accepted: syntax this class does not know makes the body unsupported.
 */
final class BodyScope
{
    public const array SOURCES = ['$_GET' => true, '$_POST' => true, '$_COOKIE' => true, '$_REQUEST' => true];

    public const array UNKNOWN = ['$_SERVER' => true, '$_FILES' => true, '$_ENV' => true, '$_SESSION' => true];

    /** Node classes followed without a rule of their own. */
    private const array MODELLED = [
        BlockNode::class => true, ExpressionStmtNode::class => true, EchoNode::class => true,
        IfNode::class => true, WhileNode::class => true, DoWhileNode::class => true,
        ForStmtNode::class => true, SwitchNode::class => true, SwitchCaseNode::class => true,
        BreakNode::class => true, ContinueNode::class => true, ReturnNode::class => true,
        ThrowNode::class => true, TryCatchNode::class => true, CatchNode::class => true,
        FinallyNode::class => true, UnsetNode::class => true, NopNode::class => true,
        ArrayAccessNode::class => true, ArrayLiteralNode::class => true, ArrayItemNode::class => true,
        BinaryNode::class => true, UnaryNode::class => true, CastNode::class => true,
        CoalesceNode::class => true, TernaryNode::class => true, LiteralNode::class => true,
        NameNode::class => true, InterpolatedStringNode::class => true, IssetNode::class => true,
        EmptyNode::class => true, PrintNode::class => true, FunctionCallNode::class => true,
        MethodCallNode::class => true, StaticCallNode::class => true, NewNode::class => true,
        PropertyAccessNode::class => true, NamedArgumentNode::class => true, SpreadNode::class => true,
    ];

    /** Functions that read or write local variables by name. */
    private const array SCOPE_FUNCTIONS = ['compact' => true, 'extract' => true, 'get_defined_vars' => true, 'func_get_arg' => true, 'func_get_args' => true];

    /** Whether the body binds a reference. */
    public private(set) bool $binds = false;

    /** The first construct outside the model, or null when the body is modelled completely. */
    public private(set) ?string $unsupported = null;

    /** @var array<int, true> The lines of the `echo` and `print` of the body. */
    public private(set) array $sinks = [];

    /** @var array<int, string> The array of each loop by reference, by the object id of the node that names it. */
    public private(set) array $loops = [];

    /** @var array<string, true> */
    private array $aliased = [];

    /** @var array<string, true> */
    private array $values = [];

    /** @var array<string, true> */
    private array $arrays = [];

    /** @var array<string, true> The arrays of the loops by reference around the node being read. */
    private array $open = [];

    private function __construct()
    {
    }

    public static function of(Node $body): self
    {
        $scope = new self();
        $scope->visit($body);
        if ([] !== array_intersect_key($scope->aliased, $scope->values + $scope->arrays)) {
            $scope->refuse('a name used by a reference assignment and by a loop by reference');
        }
        if ([] !== array_intersect_key($scope->values, $scope->arrays)) {
            $scope->refuse('a loop by reference over the value variable of another one');
        }

        return $scope;
    }

    /** The name of a plain local variable, or null for anything else. */
    public static function local(?Node $node): ?string
    {
        if (! $node instanceof VariableNode || null !== $node->nameExpression()) {
            return null;
        }
        $name = $node->name();
        if (isset(self::SOURCES[$name]) || isset(self::UNKNOWN[$name]) || '$this' === $name || '$GLOBALS' === $name) {
            return null;
        }

        return 1 === preg_match('/\A\$[A-Za-z_\x80-\xff][A-Za-z0-9_\x80-\xff]*\z/', $name) ? $name : null;
    }

    public static function isReference(?Node $node): bool
    {
        return $node instanceof UnaryNode && TokenKind::Ampersand === $node->operator();
    }

    private function refuse(string $construct): void
    {
        $this->unsupported ??= $construct;
    }

    private function visit(Node $node): void
    {
        if ($node instanceof ClosureNode) {
            foreach ($node->uses() as $use) {
                $this->binds = $this->binds || self::isReference($use);
            }
            $this->refuse('a closure');

            return;
        }
        if ($node instanceof ArrowFunctionNode || $node instanceof FunctionNode || $node instanceof ClassNode) {
            $this->refuse($node instanceof ArrowFunctionNode ? 'an arrow function' : ($node instanceof ClassNode ? 'an anonymous class' : 'a nested function'));

            return;
        }
        if ($node instanceof AssignNode) {
            $this->assignment($node);

            return;
        }
        if ($node instanceof ForEachNode) {
            $this->loop($node);

            return;
        }
        if ($node instanceof VariableNode) {
            if (null === self::local($node) && ! isset(self::SOURCES[$node->name()]) && ! isset(self::UNKNOWN[$node->name()]) && '$this' !== $node->name()) {
                $this->refuse('$GLOBALS' === $node->name() ? '$GLOBALS' : 'a variable variable');
            }

            return;
        }
        if ($node instanceof ClassConstAccessNode) {
            // The member of a static property is a name, not a local variable.
            foreach ([$node->class_(), $node->nameExpression()] as $part) {
                if (null !== $part && ! $part instanceof NameNode && ($part !== $node->nameExpression() || ! $part instanceof VariableNode)) {
                    $this->visit($part);
                }
            }

            return;
        }
        if (self::isReference($node)) {
            $this->binds = true;
            $this->refuse('a reference outside an assignment and a loop');

            return;
        }
        if ($node instanceof EchoNode || $node instanceof PrintNode) {
            $this->sinks[$node->span()->start->line] = true;
        }
        if ($node instanceof ArrayItemNode && self::isReference($node->value())) {
            $this->binds = true;
            $this->refuse('a reference in an array');

            return;
        }
        if ($node instanceof FunctionCallNode) {
            $callee = $node->callee();
            if ($callee instanceof NameNode && isset(self::SCOPE_FUNCTIONS[strtolower(ltrim($callee->name(), '\\'))])) {
                $this->refuse(strtolower(ltrim($callee->name(), '\\')) . '()');
            }
        }
        if ($node instanceof BinaryNode && TokenKind::PipeForward === $node->operator()) {
            $this->refuse('the pipe operator');
        }
        if (! isset(self::MODELLED[$node::class])) {
            $this->refuse($this->construct($node));

            return;
        }
        foreach ($node->children() as $child) {
            if ($child instanceof Node) {
                $this->visit($child);
            }
        }
    }

    private function assignment(AssignNode $node): void
    {
        $target = $node->target();
        $value = $node->value();
        if ($value instanceof UnaryNode && self::isReference($value)) {
            $this->binds = true;
            $to = self::local($target);
            $from = self::local($value->operand());
            if (TokenKind::Assign !== $node->operator() || null === $to || null === $from) {
                $this->refuse('a reference to something other than a local variable');

                return;
            }
            $this->aliased[$to] = true;
            $this->aliased[$from] = true;

            return;
        }
        if ($target instanceof ArrayLiteralNode || $target instanceof ListNode) {
            $this->refuse('array destructuring');
            foreach ($target->children() as $item) {
                $this->binds = $this->binds || ($item instanceof ArrayItemNode && self::isReference($item->value()));
            }
        } elseif (! $target instanceof VariableNode && ! $target instanceof ArrayAccessNode && ! $target instanceof PropertyAccessNode && ! $target instanceof ClassConstAccessNode) {
            $this->refuse('an assignment to ' . $this->construct($target));
        } else {
            $this->visit($target);
        }
        $this->visit($value);
    }

    private function loop(ForEachNode $node): void
    {
        $value = $node->valueVariable();
        $key = $node->keyVariable();
        $array = null;
        if ($value instanceof UnaryNode && self::isReference($value)) {
            $this->binds = true;
            $name = self::local($value->operand());
            $array = self::local($node->iterable());
            if (null === $name || null === $array) {
                $this->refuse('a loop by reference over something other than a local variable');
                $array = null;
            } elseif (isset($this->open[$array])) {
                $this->refuse('a loop by reference inside another one over the same array');
                $array = null;
            } else {
                $this->values[$name] = true;
                $this->arrays[$array] = true;
                $this->loops[spl_object_id($node->iterable())] = $array;
            }
        } elseif (null === self::local($value)) {
            $this->refuse('a loop that does not assign its value to a local variable');
            foreach ($value->children() as $item) {
                $this->binds = $this->binds || ($item instanceof ArrayItemNode && self::isReference($item->value()));
            }
        }
        if (null !== $key && null === self::local($key)) {
            $this->refuse('a loop that does not assign its key to a local variable');
        }
        $this->visit($node->iterable());
        if (null !== $array) {
            $this->open[$array] = true;
        }
        $this->visit($node->body());
        if (null !== $array) {
            unset($this->open[$array]);
        }
    }

    private function construct(Node $node): string
    {
        $class = $node::class;
        $short = substr($class, (int) strrpos($class, '\\') + 1);

        return str_ends_with($short, 'Node') ? substr($short, 0, -4) : $short;
    }
}
