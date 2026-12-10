<?php

declare(strict_types=1);

/*
 * KaririCode Spec V4.3.3 §13 complexity budgets for src/, measured on the
 * AST (nikic/php-parser, installed by kcode with the toolchain). Cognitive
 * complexity (<= 15) is a PHPStan rule (tomasvotruba/cognitive-complexity,
 * phpstan.neon); this script checks the other budgets:
 *
 *   cyclomatic complexity per method <= 10  (McCabe; a match counts once)
 *   nesting depth per method         <= 3
 *   parameters per method            <= 4   (exempt: the constructor of a
 *                                             readonly class whose parameters
 *                                             are all promoted, because that
 *                                             object is the Parameter Object)
 *   public methods per class         <= 10  (soft: reported, not failing)
 *
 * tools/complexity-baseline.json lists the accepted breaches, each with its
 * reason, per metric. It can only shrink: a breach that is not listed fails,
 * and so does an entry that no longer breaches.
 *
 * Usage: kcode complexity [source-directory [baseline.json]]. Exit 1 on a hard
 * violation, 2 on an option, an extra argument or a missing source directory.
 */
use PhpParser\Node;
use PhpParser\Node\Expr\BinaryOp\BooleanAnd;
use PhpParser\Node\Expr\BinaryOp\BooleanOr;
use PhpParser\Node\Expr\BinaryOp\Coalesce;
use PhpParser\Node\Expr\BinaryOp\LogicalAnd;
use PhpParser\Node\Expr\BinaryOp\LogicalOr;
use PhpParser\Node\Expr\BinaryOp\LogicalXor;
use PhpParser\Node\Expr\Match_;
use PhpParser\Node\Expr\Ternary;
use PhpParser\Node\Param;
use PhpParser\Node\Stmt\Case_;
use PhpParser\Node\Stmt\Catch_;
use PhpParser\Node\Stmt\Class_;
use PhpParser\Node\Stmt\ClassLike;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Do_;
use PhpParser\Node\Stmt\ElseIf_;
use PhpParser\Node\Stmt\For_;
use PhpParser\Node\Stmt\Foreach_;
use PhpParser\Node\Stmt\If_;
use PhpParser\Node\Stmt\Switch_;
use PhpParser\Node\Stmt\TryCatch;
use PhpParser\Node\Stmt\While_;
use PhpParser\NodeFinder;
use PhpParser\ParserFactory;

$workingDirectory = getcwd();
if ($workingDirectory === false) {
    throw new RuntimeException('Project directory unavailable.');
}
require $workingDirectory . '/.kcode/vendor/autoload.php';

const BUDGETS = ['cyclomatic' => 10, 'nesting' => 3, 'parameters' => 4];
const MAX_PUBLIC = 10;

const DECISIONS = [
    If_::class, ElseIf_::class, For_::class, Foreach_::class,
    While_::class, Do_::class, Catch_::class, Case_::class,
    Ternary::class, Match_::class, Coalesce::class,
    BooleanAnd::class, BooleanOr::class,
    LogicalAnd::class, LogicalOr::class, LogicalXor::class,
];

const NESTERS = [
    If_::class, For_::class, Foreach_::class, While_::class,
    Do_::class, Switch_::class, TryCatch::class, Match_::class,
];

function cyclomatic(ClassMethod $method): int
{
    $nodes = new NodeFinder()->find($method->stmts ?? [], static fn (Node $node): bool => in_array($node::class, DECISIONS, true));

    return 1 + count($nodes);
}

/**
 * @param array<mixed> $nodes
 */
function nesting(array $nodes, int $depth = 0): int
{
    $deepest = $depth;

    foreach ($nodes as $node) {
        if (is_array($node)) {
            $deepest = max($deepest, nesting($node, $depth));

            continue;
        }

        if (! $node instanceof Node) {
            continue;
        }

        $inner = in_array($node::class, NESTERS, true) ? $depth + 1 : $depth;
        $deepest = max($deepest, $inner);

        foreach ($node->getSubNodeNames() as $name) {
            $deepest = max($deepest, nesting([$node->{$name}], $inner));
        }
    }

    return $deepest;
}

function isParameterObjectConstructor(ClassLike $type, ClassMethod $method): bool
{
    return $method->name->toString() === '__construct'
        && $type instanceof Class_
        && $type->isReadonly()
        && array_all($method->params, static fn (Param $param): bool => $param->flags !== 0);
}

/**
 * @return array<string, array<string, string>>
 */
function baseline(string $file): array
{
    $raw = file_get_contents($file);
    if ($raw === false) {
        throw new RuntimeException('Cannot read complexity baseline: ' . $file);
    }
    $data = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
    if (! is_array($data)) {
        throw new RuntimeException('Complexity baseline must be a JSON object.');
    }
    $baseline = [];

    foreach ($data as $metric => $entries) {
        if (! is_string($metric) || ! isset(BUDGETS[$metric]) || ! is_array($entries)) {
            throw new RuntimeException('Invalid complexity baseline metric.');
        }
        foreach ($entries as $where => $reason) {
            if (! is_string($where) || ! is_string($reason) || trim($reason) === '') {
                throw new RuntimeException('Invalid complexity baseline entry.');
            }
            $baseline[$metric][$where] = $reason;
        }
    }

    return $baseline;
}

$arguments = array_slice($argv, 1);
if (count($arguments) > 2 || array_any($arguments, static fn (string $argument): bool => str_starts_with($argument, '-'))) {
    fwrite(STDERR, "Usage: kcode complexity [<source-dir> [<baseline.json>]]\n");
    exit(2);
}

$directory = $arguments[0] ?? 'src';
if (! is_dir($directory)) {
    fwrite(STDERR, sprintf("complexity: the source directory %s does not exist.\n", $directory));
    exit(2);
}
$parser = new ParserFactory()->createForHostVersion();
$accepted = isset($arguments[1]) ? baseline($arguments[1]) : [];
$breaches = [];
$violations = [];
$warnings = [];
$methods = 0;
$files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS));

foreach ($files as $file) {
    if (! $file instanceof SplFileInfo || $file->getExtension() !== 'php') {
        continue;
    }

    $ast = $parser->parse((string) file_get_contents($file->getPathname())) ?? [];

    foreach (new NodeFinder()->findInstanceOf($ast, ClassLike::class) as $type) {
        $name = $type->name?->toString() ?? '(anonymous)';
        $public = 0;

        foreach ($type->getMethods() as $method) {
            ++$methods;
            $where = sprintf('%s::%s', $name, $method->name->toString());
            $public += $method->isPublic() ? 1 : 0;

            $measured = [
                'cyclomatic' => cyclomatic($method),
                'nesting' => nesting($method->stmts ?? []),
                'parameters' => isParameterObjectConstructor($type, $method) ? 0 : count($method->params),
            ];

            foreach ($measured as $metric => $value) {
                if ($value <= BUDGETS[$metric]) {
                    continue;
                }

                $breaches[$metric][$where] = true;

                if (! isset($accepted[$metric][$where])) {
                    $violations[] = sprintf('%s %s %d > %d', $where, $metric, $value, BUDGETS[$metric]);
                }
            }
        }

        if ($public > MAX_PUBLIC) {
            $warnings[] = sprintf('%s has %d public methods (soft budget %d)', $name, $public, MAX_PUBLIC);
        }
    }
}

foreach ($accepted as $metric => $entries) {
    foreach (array_keys($entries) as $where) {
        if (! isset($breaches[$metric][$where])) {
            $violations[] = sprintf('%s: the baseline accepts a %s breach that no longer exists; remove the entry', $where, $metric);
        }
    }
}

if ($methods === 0) {
    $violations[] = 'No methods were measured; verify the source directory.';
}

foreach ($warnings as $warning) {
    fwrite(STDERR, "warning: {$warning}\n");
}

foreach ($violations as $violation) {
    fwrite(STDERR, "violation: {$violation}\n");
}

$acceptedCount = array_sum(array_map(count(...), $accepted));
echo $violations === []
    ? sprintf("complexity: %d methods within the §13 budgets; %d accepted breaches\n", $methods, $acceptedCount)
    : sprintf("complexity: %d violation(s)\n", count($violations));

exit($violations === [] ? 0 : 1);
