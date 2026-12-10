<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Research\ReferenceFlow;

use KaririCode\Parser\AST\Decl\ClassNode;
use KaririCode\Parser\AST\Decl\EnumNode;
use KaririCode\Parser\AST\Decl\FunctionNode;
use KaririCode\Parser\AST\Decl\InterfaceNode;
use KaririCode\Parser\AST\Decl\MethodNode;
use KaririCode\Parser\AST\Decl\TraitNode;
use KaririCode\Parser\AST\Node;
use KaririCode\Parser\AST\Stmt;
use KaririCode\Parser\AST\Stmt\BlockNode;
use KaririCode\Parser\Parser\PhpParser;
use KaririCode\Parser\Semantic\ControlFlowBuilder;
use KaririCode\Parser\Semantic\DataFlowSolver;

/**
 * The P4.2 experiment: inside one function or method body, follows request data through local variables
 * and local references to `echo` and `print`, with the control-flow graph, the data-flow solver and the
 * alias relations of KaririCode Parser. Research code, not a DevKit feature: see
 * docs/research/PHP-SECURITY-RESEARCH.md for the model, its limits and the decision about it.
 */
final readonly class ReferenceFlow
{
    public const string NOT_APPLICABLE = 'not-applicable';

    public const string UNSUPPORTED = 'unsupported';

    public const string REPORTED = 'reported';

    public const string NONE = 'none';

    /** The status of a body the experiment followed to the end; its sinks hold the verdicts. */
    public const string ANALYSED = 'analysed';

    private PhpParser $parser;

    public function __construct()
    {
        $this->parser = new PhpParser();
    }

    /**
     * Every named function and method body of a PHP source, with the verdict of each of its sinks.
     *
     * @return list<array{name: string, from: int, to: int, status: string, reason: ?string, sinks: array<int, string>}>
     */
    public function analyse(string $source): array
    {
        $result = $this->parser->parse($source);
        if (null === $result->ast) {
            return [];
        }
        $bodies = [];
        $declared = [];
        self::collect($result->ast, '', $bodies, $declared);

        return array_map(fn (array $body): array => $this->body($body[0], $body[1], $body[2], $declared, $result->hasErrors()), $bodies);
    }

    /**
     * @param list<array{string, Node, Stmt\BlockNode}> $bodies
     * @param array<string, true>                       $declared
     */
    private static function collect(Node $node, string $class, array &$bodies, array &$declared): void
    {
        if ($node instanceof ClassNode || $node instanceof TraitNode || $node instanceof EnumNode || $node instanceof InterfaceNode) {
            $class = $node->name() . '::';
        }
        if ($node instanceof FunctionNode) {
            $declared[strtolower($node->name())] = true;
        }
        if (($node instanceof FunctionNode || $node instanceof MethodNode) && $node->body() instanceof BlockNode) {
            $bodies[] = [($node instanceof MethodNode ? $class : '') . $node->name(), $node, $node->body()];
        }
        foreach ($node->children() as $child) {
            if ($child instanceof Node) {
                self::collect($child, $class, $bodies, $declared);
            }
        }
    }

    /**
     * @param array<string, true> $declared
     *
     * @return array{name: string, from: int, to: int, status: string, reason: ?string, sinks: array<int, string>}
     */
    private function body(string $name, Node $declaration, BlockNode $body, array $declared, bool $broken): array
    {
        $scope = BodyScope::of($body);
        $lines = array_keys($scope->sinks);
        $result = ['name' => $name, 'from' => $declaration->span()->start->line, 'to' => $declaration->span()->end->line];
        if (! $scope->binds) {
            return $result + ['status' => self::NOT_APPLICABLE, 'reason' => null, 'sinks' => array_fill_keys($lines, self::NOT_APPLICABLE)];
        }
        $reason = $broken ? 'a syntax error in the file' : $scope->unsupported;
        $observed = [];
        if (null === $reason) {
            // Anything the Parser or this experiment cannot finish is unsupported, never a verdict.
            try {
                $graph = ControlFlowBuilder::build($body);
                $domain = new FlowDomain($scope->loops, $declared);
                $states = null === $graph ? null : DataFlowSolver::solve($graph, $domain, new FlowState());
                if (null === $graph || null === $states) {
                    $reason = null === $graph ? 'control flow the Parser builds no graph for' : 'an exhausted analysis budget';
                } else {
                    $observed = $domain->observe($graph, $states);
                }
            } catch (\Throwable $failure) {
                $reason = 'a failed analysis (' . $failure::class . ')';
            }
        }
        if (null !== $reason) {
            return $result + ['status' => self::UNSUPPORTED, 'reason' => $reason, 'sinks' => array_fill_keys($lines, self::UNSUPPORTED)];
        }
        $sinks = [];
        foreach ($lines as $line) {
            $sinks[$line] = match ($observed[$line] ?? FlowState::CLEAN) {
                FlowState::TAINTED => self::REPORTED,
                FlowState::UNKNOWN => self::UNSUPPORTED,
                default => self::NONE,
            };
        }

        return $result + ['status' => self::ANALYSED, 'reason' => null, 'sinks' => $sinks];
    }
}
