<?php

declare(strict_types=1);

/*
 * The complexity budgets of the KaririCode Specification (§13) for src/,
 * measured on the AST (nikic/php-parser, installed by kcode with the
 * toolchain) and counted as §13.1 says. The budgets are not written here:
 * they come from rules.complexity of the specification manifest that kcode
 * bundles, which `kcode complexity` hands to this script as its first
 * argument. Cognitive complexity is also checked here with the bundled
 * first-party scorer; the existing PHPStan rule remains in place during
 * the reference migration. This script checks:
 *
 *   cyclomatic complexity per method  (McCabe; a match counts once)
 *   cognitive complexity per method or named function (hard, no new baseline)
 *   nesting depth per method
 *   parameters per method             (exempt: the constructor of a readonly
 *                                      class whose parameters are all
 *                                      promoted, because that object is the
 *                                      Parameter Object)
 *   public methods per class          (soft: reported, not failing)
 *
 * The script refuses a manifest that counts in another way than this.
 *
 * tools/complexity-baseline.json lists the accepted breaches, each with its
 * reason, per metric. It can only shrink: a breach that is not listed fails,
 * and so does an entry that no longer breaches. An entry kept for a hot path
 * (§13.5) gives the reason hot-path:<lane>, and it lives as long as the lane:
 * it fails when the lane is not one that devkit.php declares, which kcode
 * hands to this script after the manifest.
 *
 * Usage: kcode complexity [source-directory [baseline.json]]. Exit 1 on a hard
 * violation, 2 on an option, an extra argument or a missing source directory,
 * 2 when the script runs without the manifest and the lanes, 2 when a
 * hot-path entry needs the lanes of a performance entry kcode could not read,
 * and 2 when the parser is not installed, a source file does not parse or a
 * file cannot be read.
 */

namespace KaririCode\Devkit\Quality;

use FilesystemIterator;
use PhpParser\Error as ParserError;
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
use PhpParser\Node\Stmt\Function_;
use PhpParser\Node\Stmt\If_;
use PhpParser\Node\Stmt\Switch_;
use PhpParser\Node\Stmt\TryCatch;
use PhpParser\Node\Stmt\While_;
use PhpParser\NodeFinder;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitor\NameResolver;
use PhpParser\ParserFactory;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use SplFileInfo;
use Throwable;

// A failure is one line that says what to do, however PHP is set to show errors, and never a pass.
set_exception_handler(static function (Throwable $failure): never {
    fwrite(STDERR, 'complexity: ' . addcslashes($failure->getMessage(), "\x00..\x1f\x7f") . "\n");
    exit(2);
});

$workingDirectory = getcwd();
if ($workingDirectory === false) {
    throw new RuntimeException('Project directory unavailable.');
}
$autoloader = $workingDirectory . '/.kcode/vendor/autoload.php';
if (! is_file($autoloader)) {
    throw new RuntimeException('nikic/php-parser is not installed in .kcode/vendor; run kcode init first.');
}
require $autoloader;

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

/** The deepest nesting that is decoded of the manifest, and of the lanes. */
const MANIFEST_DEPTH = 64;
const LANES_DEPTH = 8;

/** How the notice of fwrite() names a pipe whose reader is gone (EPIPE). */
const BROKEN_PIPE = 'errno=32 ';

const LANES_INVALID = 'The lanes kcode hands to the complexity script are not valid.';

/** The budgets of a manifest: what one method may hold, by metric, and the two that are counted on their own. */
final readonly class Budgets
{
    /** @param array<string, int> $methods */
    public function __construct(
        public string $version,
        public array $methods,
        public int $publicMethods,
        public int $cognitive,
    ) {}
}

/** The lanes of the instruction gate that devkit.php declares, and the problem that kept kcode from reading them. */
final readonly class DeclaredLanes
{
    /** @param list<string> $names */
    public function __construct(public array $names, public ?string $problem) {}
}

/**
 * The arguments of the command line, without the name of the script.
 *
 * @param list<string> $argv
 *
 * @return list<string>
 */
function arguments(array $argv): array
{
    return \array_slice($argv, 1);
}

/** @return array<array-key, mixed> The entries of a decoded object or list; none for any other value */
function entries(mixed $value): array
{
    return \is_array($value) ? $value : [];
}

function text(mixed $value): ?string
{
    return \is_string($value) ? $value : null;
}

/** The value when it is a budget, a whole number of at least 1. */
function limit(mixed $value): ?int
{
    return \is_int($value) && $value >= 1 ? $value : null;
}

function cyclomatic(ClassMethod $method): int
{
    $nodes = new NodeFinder()->find($method->stmts ?? [], static fn(Node $node): bool => \in_array($node::class, DECISIONS, true));

    return 1 + \count($nodes);
}

/**
 * @param array<mixed> $nodes
 */
function nesting(array $nodes, int $depth = 0): int
{
    $deepest = $depth;

    foreach ($nodes as $node) {
        if (\is_array($node)) {
            $deepest = max($deepest, nesting($node, $depth));

            continue;
        }

        if (! $node instanceof Node) {
            continue;
        }

        $inner = \in_array($node::class, NESTERS, true) ? $depth + 1 : $depth;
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
        && array_all($method->params, static fn(Param $param): bool => $param->flags !== 0);
}

/**
 * The version of the specification and its budgets, from the manifest kcode
 * hands over. Only the counting of §13.1 that this script implements is
 * accepted: a match counts once, the Parameter Object constructor is exempt
 * and the public methods are a soft budget.
 */
function budgets(string $manifest): Budgets
{
    $raw = file_get_contents($manifest);
    $data = entries(json_decode($raw === false ? '' : $raw, true, MANIFEST_DEPTH, JSON_THROW_ON_ERROR));
    $rules = entries(entries($data['rules'] ?? null)['complexity'] ?? null);
    $budgets = [];

    foreach (['cyclomatic', 'nesting', 'parameters', 'publicMethods', 'cognitive'] as $metric) {
        $budgets[$metric] = limit($rules[$metric] ?? null) ?? throw new RuntimeException('The specification manifest has no complexity budget for ' . $metric . '.');
    }

    $counting = ['matchCountsOnce' => true, 'promotedReadonlyConstructorExempt' => true, 'publicMethodsBlocking' => false, 'cognitiveReference' => CognitiveComplexity::REFERENCE_VERSION];
    foreach ($counting as $rule => $expected) {
        if (($rules[$rule] ?? null) !== $expected) {
            throw new RuntimeException('The specification manifest counts complexity in a way this script does not: ' . $rule . '.');
        }
    }

    $version = text(entries(entries($data['specifications'] ?? null)['kariricode'] ?? null)['version'] ?? null);
    if ($version === null) {
        throw new RuntimeException('The specification manifest has no version.');
    }

    return new Budgets($version, ['cyclomatic' => $budgets['cyclomatic'], 'nesting' => $budgets['nesting'], 'parameters' => $budgets['parameters']], $budgets['publicMethods'], $budgets['cognitive']);
}

/** @return array<array-key, mixed> What a baseline file holds, by metric */
function sections(string $file): array
{
    $raw = @file_get_contents($file);
    if ($raw === false) {
        throw new RuntimeException('Cannot read complexity baseline: ' . $file);
    }
    // A text that is no JSON decodes to null.
    $data = json_decode($raw, true);
    if (! \is_array($data)) {
        throw new RuntimeException('Complexity baseline must be a JSON object: ' . $file);
    }

    return $data;
}

/**
 * @param array<string, int> $budgets
 *
 * @return array<string, array<string, string>>
 */
function baseline(string $file, array $budgets): array
{
    $baseline = [];

    foreach (sections($file) as $metric => $entries) {
        if ('cognitive' === $metric && realpath($file) === realpath(LegacyCognitiveTransport::BASELINE)) {
            continue; // Already verified by the closed E-100 transport.
        }
        if (! \is_string($metric) || ! isset($budgets[$metric]) || ! \is_array($entries)) {
            throw new RuntimeException("Invalid complexity baseline metric '{$metric}' in {$file}: a baseline accepts " . implode(', ', array_keys($budgets)) . ', each as an object.');
        }
        foreach (array_keys($entries) as $where) {
            $reason = text($entries[$where]);
            if (! \is_string($where) || $reason === null || trim($reason) === '') {
                throw new RuntimeException("Invalid complexity baseline entry '{$where}' of {$metric} in {$file}: give the breach its reason.");
            }
            $baseline[$metric][$where] = $reason;
        }
    }

    return $baseline;
}

/** The lanes that devkit.php declares, as kcode hands them over. */
function lanes(string $file): DeclaredLanes
{
    $raw = file_get_contents($file);
    $data = entries(json_decode($raw === false ? '' : $raw, true, LANES_DEPTH, JSON_THROW_ON_ERROR));
    $lanes = entries($data['lanes'] ?? null);
    $problem = text($data['problem'] ?? null);
    if (! \is_array($data['lanes'] ?? null) || ($problem === null && isset($data['problem']))) {
        throw new RuntimeException(LANES_INVALID);
    }
    $names = [];
    foreach (array_keys($lanes) as $position) {
        $names[] = text($lanes[$position]) ?? throw new RuntimeException(LANES_INVALID);
    }

    return new DeclaredLanes($names, $problem);
}

/**
 * The problem of a baseline entry kept for a hot path (§13.5), whose reason is hot-path:<lane>, optionally followed
 * by a space and a note; null when devkit.php declares the lane.
 *
 * @param list<string> $lanes
 */
function hotPathProblem(string $where, string $metric, string $reason, array $lanes): ?string
{
    $lane = 1 === preg_match('/\Ahot-path:(\S+)/', $reason, $match) ? $match[1] : '';

    return match (true) {
        '' === $lane => \sprintf('%s: the baseline keeps a %s breach for a hot path without naming its lane; give the reason hot-path:<benchmark>/<mode> (§13.5)', $where, $metric),
        \in_array($lane, $lanes, true) => null,
        default => \sprintf('%s: the baseline keeps a %s breach for the hot path of the lane %s, which devkit.php does not declare; declare the lane under performance.benchmarks or remove the entry (§13.5)', $where, $metric, $lane),
    };
}

$arguments = arguments($argv);
$manifest = array_shift($arguments);
$lanesFile = array_shift($arguments);
$scorerFile = array_shift($arguments);
$transportFile = array_shift($arguments);
if ($manifest === null || ! is_file($manifest) || $lanesFile === null || ! is_file($lanesFile)) {
    fwrite(STDERR, "complexity: run it as kcode complexity, which hands it the specification manifest and the lanes of devkit.php.\n");
    exit(2);
}
if ($scorerFile === null || ! is_file($scorerFile)) {
    fwrite(STDERR, "complexity: the bundled cognitive scorer is unavailable.\n");
    exit(2);
}
require $scorerFile;
if ($transportFile === null || ! is_file($transportFile)) {
    fwrite(STDERR, "complexity: the bundled E-100 verifier is unavailable.\n");
    exit(2);
}
require $transportFile;
if (\count($arguments) > 2 || array_any($arguments, static fn(string $argument): bool => str_starts_with($argument, '-'))) {
    fwrite(STDERR, "Usage: kcode complexity [<source-dir> [<baseline.json>]]\n");
    exit(2);
}
$budgets = budgets($manifest);
$lanes = lanes($lanesFile);

$directory = $arguments[0] ?? 'src';
if (! is_dir($directory)) {
    fwrite(STDERR, \sprintf("complexity: the source directory %s does not exist.\n", $directory));
    exit(2);
}
// A reader that closed the pipe, as `head` does, has what it wants: the lines after that are not an error.
set_error_handler(static fn(int $level, string $message): bool => str_contains($message, BROKEN_PIPE), E_NOTICE);

$parser = new ParserFactory()->createForHostVersion();
$transport = LegacyCognitiveTransport::load($workingDirectory, $manifest, $lanesFile);
$accepted = isset($arguments[1]) ? baseline($arguments[1], $budgets->methods) : [];
$transported = [];
$breaches = [];
$violations = [];
$warnings = [];
$methods = 0;
$functions = 0;
$cognitive = new CognitiveComplexity();
$files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS));

foreach ($files as $file) {
    if (! $file instanceof SplFileInfo || $file->getExtension() !== 'php') {
        continue;
    }

    $source = @file_get_contents($file->getPathname());
    if ($source === false) {
        throw new RuntimeException(\sprintf('cannot read source file %s.', $file->getPathname()));
    }

    try {
        $ast = $parser->parse($source) ?? [];
    } catch (ParserError $failure) {
        throw new RuntimeException($file->getPathname() . ' does not parse: ' . $failure->getMessage(), $failure->getCode(), $failure);
    }
    $ast = new NodeTraverser(new NameResolver())->traverse($ast);

    foreach (new NodeFinder()->findInstanceOf($ast, Function_::class) as $function) {
        ++$functions;
        $score = $cognitive->score($function);
        if ($score > $budgets->cognitive) {
            $violations[] = \sprintf('%s:%d function %s cognitive %d > %d', $file->getPathname(), $function->getStartLine(), $function->name, $score, $budgets->cognitive);
        }
    }

    foreach (new NodeFinder()->findInstanceOf($ast, ClassLike::class) as $type) {
        $name = $type->name?->toString() ?? '(anonymous)';
        $public = 0;

        foreach ($type->getMethods() as $method) {
            ++$methods;
            $where = \sprintf('%s::%s', $name, $method->name->toString());
            $public += $method->isPublic() ? 1 : 0;
            $score = $cognitive->score($method);
            if ($score > $budgets->cognitive) {
                $identity = isset($type->namespacedName) ? $type->namespacedName->toString() . '::' . $method->name->toString() : '';
                if ($transport->accepts($file->getPathname(), $identity, $score) && ! isset($transported[$identity])) {
                    $transported[$identity] = true;
                    fwrite(STDOUT, \sprintf("E-100: %s cognitive %d (transported historical exception)\n", $identity, $score));
                } else {
                    $violations[] = \sprintf('%s cognitive %d > %d', $where, $score, $budgets->cognitive);
                }
            }

            $measured = [
                'cyclomatic' => cyclomatic($method),
                'nesting' => nesting($method->stmts ?? []),
                'parameters' => isParameterObjectConstructor($type, $method) ? 0 : \count($method->params),
            ];

            foreach ($measured as $metric => $value) {
                if ($value <= $budgets->methods[$metric]) {
                    continue;
                }

                $breaches[$metric][$where] = true;

                if (! isset($accepted[$metric][$where])) {
                    $violations[] = \sprintf('%s %s %d > %d', $where, $metric, $value, $budgets->methods[$metric]);
                }
            }
        }

        if ($public > $budgets->publicMethods) {
            $warnings[] = \sprintf('%s has %d public methods (soft budget %d)', $name, $public, $budgets->publicMethods);
        }
    }
}

foreach ($transport->methods() as $identity) {
    if (! isset($transported[$identity])) {
        $violations[] = 'E-100: activated method not measured: ' . $identity;
    }
}

$hotPaths = 0;
foreach ($accepted as $metric => $entries) {
    foreach ($entries as $where => $reason) {
        if (! isset($breaches[$metric][$where])) {
            $violations[] = \sprintf('%s: the baseline accepts a %s breach that no longer exists; remove the entry', $where, $metric);
        }
        if (! str_starts_with($reason, 'hot-path:')) {
            continue;
        }
        if (null !== $lanes->problem) {
            fwrite(STDERR, \sprintf("complexity: %s is kept for a hot path, and the lanes of devkit.php cannot be read: %s\n", $where, $lanes->problem));
            exit(2);
        }
        $problem = hotPathProblem($where, $metric, $reason, $lanes->names);
        if (null === $problem) {
            ++$hotPaths;
        } else {
            $violations[] = $problem;
        }
    }
}

if ($methods === 0 && $functions === 0) {
    $violations[] = 'No methods or named functions were measured; verify the source directory.';
}

foreach ($warnings as $warning) {
    fwrite(STDERR, "warning: {$warning}\n");
}

foreach ($violations as $violation) {
    fwrite(STDERR, "violation: {$violation}\n");
}

if ($functions > 0) {
    fwrite(STDOUT, \sprintf("complexity: %d named functions checked for cognitive complexity\n", $functions));
}
$acceptedCount = array_sum(array_map(count(...), $accepted)) + \count($transported);
fwrite(STDOUT, $violations === []
    ? \sprintf(
        "complexity: %d methods within the §13 budgets of the Specification %s; %d accepted breaches%s\n",
        $methods,
        $budgets->version,
        $acceptedCount,
        $hotPaths > 0 ? \sprintf(', %d of them on a hot path', $hotPaths) : '',
    )
    : \sprintf("complexity: %d violation(s)\n", \count($violations)));

exit($violations === [] ? 0 : 1);
