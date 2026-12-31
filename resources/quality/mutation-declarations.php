<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Quality;

use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Name;
use PhpParser\Node\Stmt;
use PhpParser\ParserFactory;
use PhpParser\PhpVersion;
use RuntimeException;
use Throwable;

/**
 * @phpstan-assert true $condition
 * @psalm-assert true $condition
 */
function demand(bool $condition, string $reason): void
{
    if (! $condition) {
        throw new RuntimeException($reason);
    }
}
function literal(?Node $node): bool
{
    return ! $node instanceof Node
        || $node instanceof Node\Scalar\Int_
        || ($node instanceof Expr\ConstFetch && \in_array(strtolower($node->name->toString()), ['null', 'true', 'false'], true))
        || ($node instanceof Expr\Array_ && $node->items === []);
}
function inspectMethod(Stmt\ClassMethod $member): void
{
    demand($member->stmts === null && $member->attrGroups === [], 'method body or attributes');
    foreach ($member->params as $param) {
        demand($param->attrGroups === [] && literal($param->default) && $param->hooks === [], 'nonliteral parameter default or parameter hooks/attributes');
    }
}
/** @return array{int, int} */
function interfaceBody(Stmt\Interface_ $node): array
{
    demand($node->attrGroups === [], 'attributes not admitted by this narrow proof');
    $methods = $hooks = 0;
    foreach ($node->stmts as $member) {
        if ($member instanceof Stmt\Nop) {
            continue;
        }
        if ($member instanceof Stmt\ClassMethod) {
            inspectMethod($member);
            ++$methods;

            continue;
        }
        demand($member instanceof Stmt\Property && $member->attrGroups === [], 'unknown interface member');
        foreach ($member->props as $prop) {
            demand($prop->default === null, 'property initializer');
        }
        demand($member->hooks !== [], 'property without declaration hook');
        foreach ($member->hooks as $hook) {
            demand($hook->body === null && $hook->attrGroups === [] && $hook->params === [], 'implemented or unknown property hook');
            ++$hooks;
        }
    }

    return [$methods, $hooks];
}
/** @return array{interfaces: int, bodyless_methods: int, bodyless_hooks: int} */
function inspect(string $source): array
{
    $parser = new ParserFactory()->createForVersion(PhpVersion::fromString('8.4'));
    $nodes = $parser->parse($source);
    demand(\is_array($nodes), 'unknown syntax');
    $declarations = $interfaces = $methods = $hooks = 0;
    foreach ($nodes as $node) {
        if ($node instanceof Stmt\Declare_) {
            demand($node->stmts === null && \count($node->declares) === 1 && $node->declares[0]->key->toString() === 'strict_types'
                && $node->declares[0]->value instanceof Node\Scalar\Int_ && $node->declares[0]->value->value === 1, 'unknown declare');
            ++$declarations;

            continue;
        }
        demand($node instanceof Stmt\Namespace_ && $node->name instanceof Name && ($node->name->toString() === 'KaririCode\\Contract' || str_starts_with($node->name->toString(), 'KaririCode\\Contract\\')), 'unknown top-level syntax');
        foreach ($node->stmts as $member) {
            if ($member instanceof Stmt\Use_ || $member instanceof Stmt\Nop) {
                continue;
            }
            demand($member instanceof Stmt\Interface_, 'non-interface namespace member');
            [$m, $h] = interfaceBody($member);
            ++$interfaces;
            $methods += $m;
            $hooks += $h;
        }
    }
    demand($declarations === 1 && $interfaces === 1, 'unexpected declaration count');

    return ['interfaces' => $interfaces, 'bodyless_methods' => $methods, 'bodyless_hooks' => $hooks];
}

$prefix = '<?php declare(strict_types=1); namespace KaririCode\\Contract;';
$negative = [
    'concrete_class' => $prefix . ' class X {}',
    'method_body' => $prefix . ' interface X { public function f(): int { return 1; } }',
    'hook_body' => $prefix . ' interface X { public int $a { get => 1; } }',
    'top_level_expression' => $prefix . ' echo 1; interface X {}',
    'function' => $prefix . ' function f() {} interface X {}',
    'dynamic_default' => $prefix . ' interface X { public function f($x = new \\stdClass()): void; }',
    'inline_html' => $prefix . ' interface X {} ?>text',
];
$results = [];
foreach ($negative as $name => $fixture) {
    try {
        inspect($fixture);
    } catch (Throwable $error) {
        $results[$name] = $error->getMessage();

        continue;
    }

    throw new RuntimeException('Negative fixture unexpectedly accepted: ' . $name);
}
$positive = inspect($prefix . ' interface X { public int $a { get; } public function f(): void; }');
function sourcePath(mixed $path): string
{
    demand(\is_string($path) && $path !== '', 'invalid source path');

    return $path;
}
$files = [];
foreach (array_map(sourcePath(...), \array_slice($argv, 1)) as $file) {
    $data = file_get_contents($file);
    demand(\is_string($data), 'missing source');
    $files[$file] = ['sha256' => hash('sha256', $data)] + inspect($data);
}
echo json_encode(['parser' => 'DevKit locked PHP-Parser, PHP 8.4 syntax', 'negative_controls' => $results, 'positive_control' => $positive, 'files' => $files], JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR), PHP_EOL;
