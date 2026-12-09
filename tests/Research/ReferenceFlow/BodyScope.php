<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Research\ReferenceFlow;

use KaririCode\Parser\AST\Decl;
use KaririCode\Parser\AST\Expr;
use KaririCode\Parser\AST\Node;
use KaririCode\Parser\AST\Stmt;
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
        Stmt\BlockNode::class => true, Stmt\ExpressionStmtNode::class => true, Stmt\EchoNode::class => true,
        Stmt\IfNode::class => true, Stmt\WhileNode::class => true, Stmt\DoWhileNode::class => true,
        Stmt\ForStmtNode::class => true, Stmt\SwitchNode::class => true, Stmt\SwitchCaseNode::class => true,
        Stmt\BreakNode::class => true, Stmt\ContinueNode::class => true, Stmt\ReturnNode::class => true,
        Stmt\ThrowNode::class => true, Stmt\TryCatchNode::class => true, Stmt\CatchNode::class => true,
        Stmt\FinallyNode::class => true, Stmt\UnsetNode::class => true, Stmt\NopNode::class => true,
        Expr\ArrayAccessNode::class => true, Expr\ArrayLiteralNode::class => true, Expr\ArrayItemNode::class => true,
        Expr\BinaryNode::class => true, Expr\UnaryNode::class => true, Expr\CastNode::class => true,
        Expr\CoalesceNode::class => true, Expr\TernaryNode::class => true, Expr\LiteralNode::class => true,
        Expr\NameNode::class => true, Expr\InterpolatedStringNode::class => true, Expr\IssetNode::class => true,
        Expr\EmptyNode::class => true, Expr\PrintNode::class => true, Expr\FunctionCallNode::class => true,
        Expr\MethodCallNode::class => true, Expr\StaticCallNode::class => true, Expr\NewNode::class => true,
        Expr\PropertyAccessNode::class => true, Expr\NamedArgumentNode::class => true, Expr\SpreadNode::class => true,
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
        if (! $node instanceof Expr\VariableNode || null !== $node->nameExpression()) {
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
        return $node instanceof Expr\UnaryNode && TokenKind::Ampersand === $node->operator();
    }

    private function refuse(string $construct): void
    {
        $this->unsupported ??= $construct;
    }

    private function visit(Node $node): void
    {
        if ($node instanceof Expr\ClosureNode) {
            foreach ($node->uses() as $use) {
                $this->binds = $this->binds || self::isReference($use);
            }
            $this->refuse('a closure');

            return;
        }
        if ($node instanceof Expr\ArrowFunctionNode || $node instanceof Decl\FunctionNode || $node instanceof Decl\ClassNode) {
            $this->refuse($node instanceof Expr\ArrowFunctionNode ? 'an arrow function' : ($node instanceof Decl\ClassNode ? 'an anonymous class' : 'a nested function'));

            return;
        }
        if ($node instanceof Expr\AssignNode) {
            $this->assignment($node);

            return;
        }
        if ($node instanceof Stmt\ForEachNode) {
            $this->loop($node);

            return;
        }
        if ($node instanceof Expr\VariableNode) {
            if (null === self::local($node) && ! isset(self::SOURCES[$node->name()]) && ! isset(self::UNKNOWN[$node->name()]) && '$this' !== $node->name()) {
                $this->refuse('$GLOBALS' === $node->name() ? '$GLOBALS' : 'a variable variable');
            }

            return;
        }
        if ($node instanceof Expr\ClassConstAccessNode) {
            // The member of a static property is a name, not a local variable.
            foreach ([$node->class_(), $node->nameExpression()] as $part) {
                if (null !== $part && ! $part instanceof Expr\NameNode && ! ($part === $node->nameExpression() && $part instanceof Expr\VariableNode)) {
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
        if ($node instanceof Stmt\EchoNode || $node instanceof Expr\PrintNode) {
            $this->sinks[$node->span()->start->line] = true;
        }
        if ($node instanceof Expr\ArrayItemNode && self::isReference($node->value())) {
            $this->binds = true;
            $this->refuse('a reference in an array');

            return;
        }
        if ($node instanceof Expr\FunctionCallNode) {
            $callee = $node->callee();
            if ($callee instanceof Expr\NameNode && isset(self::SCOPE_FUNCTIONS[strtolower(ltrim($callee->name(), '\\'))])) {
                $this->refuse(strtolower(ltrim($callee->name(), '\\')) . '()');
            }
        }
        if ($node instanceof Expr\BinaryNode && TokenKind::PipeForward === $node->operator()) {
            $this->refuse('the pipe operator');
        }
        if (! isset(self::MODELLED[$node::class])) {
            $this->refuse(self::construct($node));

            return;
        }
        foreach ($node->children() as $child) {
            if ($child instanceof Node) {
                $this->visit($child);
            }
        }
    }

    private function assignment(Expr\AssignNode $node): void
    {
        $target = $node->target();
        $value = $node->value();
        if ($value instanceof Expr\UnaryNode && self::isReference($value)) {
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
        if ($target instanceof Expr\ArrayLiteralNode || $target instanceof Expr\ListNode) {
            $this->refuse('array destructuring');
            foreach ($target->children() as $item) {
                $this->binds = $this->binds || ($item instanceof Expr\ArrayItemNode && self::isReference($item->value()));
            }
        } elseif (! $target instanceof Expr\VariableNode && ! $target instanceof Expr\ArrayAccessNode && ! $target instanceof Expr\PropertyAccessNode && ! $target instanceof Expr\ClassConstAccessNode) {
            $this->refuse('an assignment to ' . self::construct($target));
        } else {
            $this->visit($target);
        }
        $this->visit($value);
    }

    private function loop(Stmt\ForEachNode $node): void
    {
        $value = $node->valueVariable();
        $key = $node->keyVariable();
        $array = null;
        if ($value instanceof Expr\UnaryNode && self::isReference($value)) {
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
                $this->binds = $this->binds || ($item instanceof Expr\ArrayItemNode && self::isReference($item->value()));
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

    private static function construct(Node $node): string
    {
        $class = $node::class;
        $short = substr($class, (int) strrpos($class, '\\') + 1);

        return str_ends_with($short, 'Node') ? substr($short, 0, -4) : $short;
    }
}
