<?php

declare(strict_types=1);

/*
 * KaririCode Devkit static performance audit (ADR-027, SPEC-015).
 *
 * Reports the loops whose cost grows with the square of the data they handle. Each rule has a
 * proof: a pair of workloads under tests/Fixtures/performance/ that tests/performance-proof.php
 * measures with Valgrind at three sizes, the form the rule flags growing quadratically and the
 * form it recommends linearly, without OPcache, with OPcache and with the tracing JIT. A pattern
 * without such a proof is not a rule.
 *
 * Usage: php perf-audit.php --root=<project> [--provider-sha256=<hex>] [--provider-version=<v>] <path>...
 *
 * Reads nikic/php-parser from the project's .kcode/vendor/ toolchain and prints one JSON document:
 * the paths scanned and the number of files, the files that were not judged and which of them cannot
 * be read, and the findings (rule, file, line, occurrence), never an excerpt of the source. A path
 * outside the project root is refused. A file whose path is not UTF-8 or holds a control character
 * counts as a file that does not parse, its path escaped. Exit 0 when every file was judged, 2
 * otherwise.
 */
use PhpParser\Error as PhpParserError;
use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\ArrayItem;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\ArrowFunction;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\BinaryOp\Plus;
use PhpParser\Node\Expr\Closure;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Scalar\Int_;
use PhpParser\Node\Stmt;
use PhpParser\Node\Stmt\ClassLike;
use PhpParser\Node\Stmt\Do_;
use PhpParser\Node\Stmt\Expression;
use PhpParser\Node\Stmt\For_;
use PhpParser\Node\Stmt\Foreach_;
use PhpParser\Node\Stmt\Function_;
use PhpParser\Node\Stmt\While_;
use PhpParser\NodeFinder;
use PhpParser\ParserFactory;

/**
 * What one run audits, and the provider that its findings name.
 *
 * @internal
 */
final readonly class PerfAuditRequest
{
    /** @param list<string> $targets */
    public function __construct(
        public string $root,
        public string $providerSha256,
        public string $providerVersion,
        public array $targets,
    ) {}
}

/**
 * The targets of a run and the PHP files under them, relative to the project root and sorted.
 *
 * @internal
 */
final readonly class PerfAuditSelection
{
    /**
     * @param list<string> $scope
     * @param list<string> $files
     */
    public function __construct(public array $scope, public array $files) {}
}

/**
 * A place in one file that breaks a rule.
 *
 * @internal
 */
final readonly class PerfAuditHit
{
    public function __construct(public string $rule, public int $line) {}
}

/** @param list<string> $argv */
function perfAuditOptions(array $argv): PerfAuditRequest
{
    $values = [];
    $targets = [];

    foreach (array_slice($argv, 1) as $argument) {
        if (1 === preg_match('/\A--(root|provider-sha256|provider-version)=(.+)\z/s', $argument, $match)) {
            $values[$match[1]] = $match[2];
        } elseif (! str_starts_with($argument, '--')) {
            $targets[] = $argument;
        } else {
            perfAuditFail('unknown option ' . $argument);
        }
    }

    $root = realpath($values['root'] ?? '.');
    $sha256 = $values['provider-sha256'] ?? hash_file('sha256', __FILE__);
    if (false === $root || [] === $targets || false === $sha256) {
        perfAuditFail('usage: perf-audit.php --root=<project> <path>...');
    }

    return new PerfAuditRequest($root, $sha256, $values['provider-version'] ?? 'dev', $targets);
}

function perfAuditFail(string $message): never
{
    fwrite(STDERR, 'perf-audit: ' . $message . "\n");

    exit(2);
}

/**
 * The targets and the PHP files under them, both relative to the project root and sorted; links and the
 * .git, .kcode, vendor, build and node_modules directories are left out. A target outside the root is refused.
 *
 * @param list<string> $targets
 */
function perfAuditFiles(string $root, array $targets): PerfAuditSelection
{
    $scope = [];
    $files = [];
    foreach ($targets as $target) {
        $path = realpath(str_starts_with($target, '/') ? $target : $root . '/' . $target);
        if (false === $path) {
            perfAuditFail('no such path: ' . $target);
        }
        $relative = perfAuditRelative($root, $path) ?? perfAuditFail('outside the project root: ' . $target);
        $scope[] = $relative;
        array_push($files, ...(is_file($path) ? [$relative] : perfAuditTree($root, $path)));
    }
    $scope = array_values(array_unique($scope));
    $files = array_values(array_unique($files));
    sort($scope, SORT_STRING);
    sort($files, SORT_STRING);

    return new PerfAuditSelection($scope, $files);
}

/**
 * The PHP files under a directory of the project, relative to its root.
 *
 * @return list<string>
 */
function perfAuditTree(string $root, string $directory): array
{
    $tree = new RecursiveIteratorIterator(new RecursiveCallbackFilterIterator(
        new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS),
        static fn(mixed $entry): bool => $entry instanceof SplFileInfo && ! $entry->isLink() && ($entry->isDir()
            ? ! in_array($entry->getFilename(), ['.git', '.kcode', 'vendor', 'build', 'node_modules'], true)
            : 'php' === strtolower($entry->getExtension())),
    ));
    $files = [];
    foreach ($tree as $entry) {
        if (! $entry instanceof SplFileInfo) {
            continue;
        }
        $files[] = perfAuditRelative($root, $entry->getPathname()) ?? $entry->getPathname();
    }

    return $files;
}

/** The path relative to the project root, '' for the root itself; null for a path outside it. */
function perfAuditRelative(string $root, string $path): ?string
{
    $prefix = rtrim($root, '/') . '/';

    return match (true) {
        $path === $root => '',
        str_starts_with($path, $prefix) => substr($path, strlen($prefix)),
        default => null,
    };
}

/** Whether a path can name a finding: UTF-8 without a control character. */
function perfAuditNameable(string $path): bool
{
    return 1 === preg_match('/\A\P{Cc}+\z/u', $path);
}

/** The path as JSON escapes it, in printable ASCII: control characters escaped, bytes that are not UTF-8 replaced. */
function perfAuditPrintable(string $path): string
{
    return str_replace("\x7F", '\u007f', substr(json_encode($path, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_SLASHES), 1, -1));
}

/**
 * Finds the loop forms of the rules in one parsed file.
 *
 * A rule names the array a loop works on by its access path: a variable ($queue) or a property of
 * $this ($this->queue). An array reached any other way is not followed, so a finding never rests
 * on a guess about aliasing. An array that a statement of the loop body sets to a value that does
 * not read it starts again on each iteration, so KC-PERF-001, KC-PERF-004 and KC-PERF-006 to
 * KC-PERF-008 do not follow it.
 *
 * @internal
 */
final class PerfAuditScanner
{
    private const array LOOPS = [For_::class, Foreach_::class, While_::class, Do_::class];

    private readonly NodeFinder $finder;

    /** @var array<string, true> The rule and position of each call already reported, so that nested loops report it once. */
    private array $reported = [];

    /** @var list<PerfAuditHit> */
    private array $hits = [];

    public function __construct()
    {
        $this->finder = new NodeFinder();
    }

    /**
     * @param array<Stmt> $ast
     *
     * @return list<PerfAuditHit>
     */
    public function scan(array $ast): array
    {
        $this->reported = [];
        $this->hits = [];

        foreach ($this->finder->find($ast, static fn(Node $node): bool => in_array($node::class, self::LOOPS, true)) as $loop) {
            if ($loop instanceof For_ || $loop instanceof Foreach_ || $loop instanceof While_ || $loop instanceof Do_) {
                $this->loop($loop);
            }
        }
        usort($this->hits, static fn(PerfAuditHit $a, PerfAuditHit $b): int => [$a->line, $a->rule] <=> [$b->line, $b->rule]);

        return $this->hits;
    }

    private function loop(For_|Foreach_|While_|Do_ $loop): void
    {
        $condition = match (true) {
            $loop instanceof While_, $loop instanceof Do_ => [$loop->cond],
            default => [],
        };
        $scope = [...$condition, ...$loop->stmts];
        $nodes = $this->within($scope);
        $reset = $this->resetPaths($loop->stmts);
        $appended = array_diff_key($this->appendedPaths($scope), $reset);
        $tested = $this->accessPaths($condition);

        foreach ($nodes as $node) {
            if ($node instanceof FuncCall) {
                $this->call($node, $appended, $tested, $reset);
            } elseif ($node instanceof Assign) {
                $this->assignment($node, $reset);
            }
        }
        foreach ($this->mergeAccumulations($scope) as $assignment) {
            $this->report('KC-PERF-002', $assignment);
        }
    }

    /**
     * The rules a call of the loop can break: a search of an array the loop appends to (KC-PERF-001), a
     * queue the loop tests drained by array_shift() (KC-PERF-003), array_unshift() on an array the loop
     * keeps (KC-PERF-004), in_array() over array_keys() (KC-PERF-005) and array_splice($a, 0, 1) on an array
     * the loop keeps (KC-PERF-006), the forms their proofs measure.
     *
     * @param array<string, true> $appended
     * @param array<string, true> $tested
     * @param array<string, true> $reset
     */
    private function call(FuncCall $call, array $appended, array $tested, array $reset): void
    {
        $target = $this->argumentPath($call, 0);
        $kept = null !== $target && ! isset($reset[$target]);
        $rule = match ($this->functionName($call)) {
            'in_array', 'array_search' => $this->searchRule($call, $appended),
            'array_shift' => isset($tested[$target ?? '']) ? 'KC-PERF-003' : null,
            'array_unshift' => $kept ? 'KC-PERF-004' : null,
            'array_splice' => $kept && $this->removesTheFirst($call) ? 'KC-PERF-006' : null,
            default => null,
        };
        if (null !== $rule) {
            $this->report($rule, $call);
        }
    }

    /**
     * The rule that a search of the loop breaks, with in_array() or array_search().
     *
     * @param array<string, true> $appended
     */
    private function searchRule(FuncCall $call, array $appended): ?string
    {
        return match (true) {
            isset($appended[$this->argumentPath($call, 1) ?? '']) => 'KC-PERF-001',
            'in_array' === $this->functionName($call) && $this->isCallTo($call->args[1] ?? null, 'array_keys') => 'KC-PERF-005',
            default => null,
        };
    }

    /** Whether the call of array_splice() takes one entry from the start, as array_shift() does. */
    private function removesTheFirst(FuncCall $call): bool
    {
        return $this->isInteger($call->args[1] ?? null, 0) && $this->isInteger($call->args[2] ?? null, 1);
    }

    /**
     * The rules an assignment of the loop can break: an array the loop keeps, rebuilt with the spread
     * operator (`$a = [...$a, $x]`, KC-PERF-007) or with the union operator (`$a = $a + [...]`, KC-PERF-008).
     *
     * @param array<string, true> $reset
     */
    private function assignment(Assign $assignment, array $reset): void
    {
        $target = $this->path($assignment->var);
        if (null === $target || isset($reset[$target])) {
            return;
        }
        $value = $assignment->expr;
        if ($value instanceof Array_ && isset($this->spreadPaths($value)[$target])) {
            $this->report('KC-PERF-007', $assignment);
        } elseif ($value instanceof Plus && $value->right instanceof Array_ && $this->path($value->left) === $target) {
            $this->report('KC-PERF-008', $assignment);
        }
    }

    /**
     * The access paths an array literal spreads, as `[...$a, $x]` and `[$x, ...$a]` spread `$a`.
     *
     * @return array<string, true>
     */
    private function spreadPaths(Array_ $array): array
    {
        $paths = [];
        foreach ($array->items as $item) {
            $path = $item instanceof ArrayItem && $item->unpack ? $this->path($item->value) : null;
            if (null !== $path) {
                $paths[$path] = true;
            }
        }

        return $paths;
    }

    /**
     * The access paths the scope appends to: `$path[] = ...` and `array_push($path, ...)`.
     *
     * @param array<Node> $scope
     *
     * @return array<string, true>
     */
    private function appendedPaths(array $scope): array
    {
        $paths = [];
        foreach ($this->within($scope) as $node) {
            $path = match (true) {
                $node instanceof Assign && $node->var instanceof ArrayDimFetch && ! $node->var->dim instanceof Expr => $this->path($node->var->var),
                $node instanceof FuncCall && 'array_push' === $this->functionName($node) => $this->argumentPath($node, 0),
                default => null,
            };
            if (null !== $path) {
                $paths[$path] = true;
            }
        }

        return $paths;
    }

    /**
     * The access paths a statement of the loop body itself sets to a value that does not read them, such as
     * `$seen = [];`: the array starts again on each iteration, so a search cannot see what an earlier
     * iteration appended. A loop nested in the body is a loop of its own.
     *
     * @param array<Stmt> $statements
     *
     * @return array<string, true>
     */
    private function resetPaths(array $statements): array
    {
        $paths = [];
        foreach ($statements as $statement) {
            if (! $statement instanceof Expression || ! $statement->expr instanceof Assign) {
                continue;
            }
            $path = $this->path($statement->expr->var);
            if (null !== $path && ! isset($this->accessPaths([$statement->expr->expr])[$path])) {
                $paths[$path] = true;
            }
        }

        return $paths;
    }

    /**
     * The assignments `$path = array_merge(..., $path, ...)` of the scope.
     *
     * @param array<Node> $scope
     *
     * @return list<Expr\Assign>
     */
    private function mergeAccumulations(array $scope): array
    {
        $found = [];
        foreach ($this->within($scope) as $node) {
            if (! $node instanceof Assign || ! $node->expr instanceof FuncCall || 'array_merge' !== $this->functionName($node->expr)) {
                continue;
            }
            $target = $this->path($node->var);
            $merge = $node->expr;
            if (null !== $target && array_any(array_keys(array_values($merge->args)), fn(int $position): bool => $this->argumentPath($merge, $position) === $target)) {
                $found[] = $node;
            }
        }

        return $found;
    }

    /**
     * Every access path the expressions read or write.
     *
     * @param array<Node> $expressions
     *
     * @return array<string, true>
     */
    private function accessPaths(array $expressions): array
    {
        $paths = [];
        foreach ($this->within($expressions) as $node) {
            $path = $node instanceof Expr ? $this->path($node) : null;
            if (null !== $path) {
                $paths[$path] = true;
            }
        }

        return $paths;
    }

    /**
     * The nodes of the scope, without those of a closure, an arrow function, a function or a class declared in it.
     *
     * @param array<Node> $scope
     *
     * @return list<Node>
     */
    private function within(array $scope): array
    {
        $found = [];
        $pending = array_values($scope);
        while ([] !== $pending) {
            $node = array_pop($pending);
            $found[] = $node;
            if ($node instanceof Closure || $node instanceof ArrowFunction || $node instanceof Function_ || $node instanceof ClassLike) {
                continue;
            }
            foreach ($node->getSubNodeNames() as $name) {
                array_push($pending, ...$this->nodes($node->{$name}));
            }
        }

        return $found;
    }

    /** @return list<Node> The nodes that a member of a node holds: the member itself, or the entries of a list */
    private function nodes(mixed $member): array
    {
        if (! is_array($member)) {
            return $member instanceof Node ? [$member] : [];
        }
        $nodes = [];
        foreach ($member as $item) {
            if (! $item instanceof Node) {
                continue;
            }
            $nodes[] = $item;
        }

        return $nodes;
    }

    /** The access path of a variable or of a property of $this; null for any other expression. */
    private function path(Expr $expression): ?string
    {
        if ($expression instanceof Variable && is_string($expression->name)) {
            return '$' . $expression->name;
        }
        if ($expression instanceof PropertyFetch && $expression->var instanceof Variable && 'this' === $expression->var->name && $expression->name instanceof Identifier) {
            return '$this->' . $expression->name->toString();
        }

        return null;
    }

    private function argumentPath(FuncCall $call, int $position): ?string
    {
        $argument = $call->args[$position] ?? null;

        return $argument instanceof Arg && ! $argument->name instanceof Identifier && ! $argument->unpack ? $this->path($argument->value) : null;
    }

    /** Whether an argument, passed by position, is a call to the named function, such as `array_keys($map)`. */
    private function isCallTo(mixed $argument, string $function): bool
    {
        return $argument instanceof Arg && ! $argument->name instanceof Identifier && $argument->value instanceof FuncCall && $function === $this->functionName($argument->value);
    }

    /** Whether an argument is the given integer literal, passed by position. */
    private function isInteger(mixed $argument, int $value): bool
    {
        return $argument instanceof Arg && ! $argument->name instanceof Identifier && $argument->value instanceof Int_ && $value === $argument->value->value;
    }

    private function functionName(FuncCall $call): string
    {
        return $call->name instanceof Name ? strtolower($call->name->getLast()) : '';
    }

    private function report(string $rule, Node $node): void
    {
        $key = $rule . '@' . $node->getStartFilePos();
        if (! isset($this->reported[$key])) {
            $this->reported[$key] = true;
            $this->hits[] = new PerfAuditHit($rule, max(1, $node->getStartLine()));
        }
    }
}

$options = perfAuditOptions($argv);
$autoloader = $options->root . '/.kcode/vendor/autoload.php';
if (! is_file($autoloader)) {
    perfAuditFail('nikic/php-parser is not installed in .kcode/vendor; run kcode init first.');
}
require $autoloader;

$started = hrtime(true);
$parser = new ParserFactory()->createForHostVersion();
$scanner = new PerfAuditScanner();
$findings = [];
$parseErrors = [];
$unreadable = [];
$selection = perfAuditFiles($options->root, $options->targets);

foreach ($selection->files as $subject) {
    if (! perfAuditNameable($subject)) {
        $parseErrors[] = perfAuditPrintable($subject);

        continue;
    }
    $source = @file_get_contents($options->root . '/' . $subject);
    if (false === $source) {
        // A file that was not read was not audited.
        $parseErrors[] = $subject;
        $unreadable[] = $subject;

        continue;
    }

    try {
        $ast = $parser->parse($source) ?? [];
    } catch (PhpParserError) {
        $parseErrors[] = $subject;

        continue;
    }
    $occurrences = [];
    foreach ($scanner->scan($ast) as $hit) {
        $key = $hit->rule . ':' . $hit->line;
        $occurrences[$key] = ($occurrences[$key] ?? 0) + 1;
        $findings[] = [
            'schema_version' => '1.0',
            'provider' => 'devkit-perf-audit',
            'provider_version' => $options->providerVersion,
            'provider_sha256' => $options->providerSha256,
            'rule' => $hit->rule,
            'subject' => $subject,
            'line' => $hit->line,
            'occurrence' => $occurrences[$key],
        ];
    }
}

echo json_encode([
    'scope' => $selection->scope,
    'files_scanned' => count($selection->files),
    'parse_errors' => $parseErrors,
    'unreadable' => $unreadable,
    'duration_ms' => intdiv(hrtime(true) - $started, 1_000_000),
    'findings' => $findings,
], JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_SLASHES) . "\n";

exit([] === $parseErrors ? 0 : 2);
