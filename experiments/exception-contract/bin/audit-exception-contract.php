<?php

declare(strict_types=1);

use PhpParser\Node;
use PhpParser\NodeFinder;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitor\NameResolver;
use PhpParser\ParserFactory;

if (!isset($argv[1]) || !is_file($argv[1])) {
    fwrite(STDERR, "Pass the DevKit Composer autoloader and a source directory.\n");
    exit(2);
}

require $argv[1];

$root = realpath($argv[2] ?? '');
if (false === $root || !is_dir($root)) {
    fwrite(STDERR, "Expected a readable source directory.\n");
    exit(2);
}

$generic = [
    'exception', 'errorexception', 'logicexception', 'runtimeexception',
    'invalidargumentexception', 'domainexception', 'outofrangeexception',
    'lengthexception', 'badfunctioncallexception', 'badmethodcallexception',
    'outofboundsexception', 'overflowexception', 'rangeexception',
    'underflowexception', 'unexpectedvalueexception',
];
$generic = array_map(strtolower(...), $generic);
$parser = new ParserFactory()->createForNewestSupportedVersion();
$finder = new NodeFinder();
$hits = [];
$factoryCandidates = [];
$errors = [];
$files = 0;

foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS)) as $entry) {
    if (!$entry->isFile() || $entry->isLink() || 'php' !== $entry->getExtension()) {
        continue;
    }

    $relative = substr($entry->getPathname(), strlen($root) + 1);
    ++$files;
    try {
        $source = file_get_contents($entry->getPathname());
        if (false === $source) {
            $errors[] = $relative;
            continue;
        }
        $nodes = new NodeTraverser(new NameResolver())->traverse($parser->parse($source) ?? []);
    } catch (PhpParser\Error) {
        $errors[] = $relative;
        continue;
    }

    foreach ($finder->findInstanceOf($nodes, Node\Stmt\Class_::class) as $class) {
        if (!str_starts_with($relative, 'Exception/') || $class->isAnonymous()) {
            continue;
        }
        foreach ($class->getMethods() as $method) {
            if (!$method->isPublic() || !$method->isStatic()) {
                continue;
            }
            foreach ($method->params as $parameter) {
                if ($parameter->var instanceof Node\Expr\Variable
                    && is_string($parameter->var->name)
                    && in_array($parameter->var->name, ['message', 'reason', 'detail', 'rule', 'output'], true)
                ) {
                    $factoryCandidates[] = [
                        'file' => $relative, 'line' => $parameter->getStartLine(),
                        'method' => $method->name->toString(), 'parameter' => $parameter->var->name,
                    ];
                }
            }
        }
    }

    foreach ($finder->findInstanceOf($nodes, Node\Expr\Throw_::class) as $throw) {
        $expression = $throw->expr;
        if (!$expression instanceof Node\Expr\New_ || !$expression->class instanceof Node\Name) {
            continue;
        }
        $resolved = $expression->class->toString();
        if (in_array(strtolower($resolved), $generic, true)) {
            $hits[] = ['file' => $relative, 'line' => $throw->getStartLine(), 'type' => $resolved];
        }
    }
}

usort($hits, static fn(array $left, array $right): int => [$left['file'], $left['line']] <=> [$right['file'], $right['line']]);
sort($errors);
echo json_encode([
    'scope' => 'direct-spl-exception-throws',
    'files' => $files,
    'diagnostics' => $hits,
    'namedFactoryParametersForReview' => $factoryCandidates,
    'unreadableOrUnparseable' => $errors,
], JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), PHP_EOL;
exit($errors !== [] || 0 === $files ? 2 : ($hits === [] ? 0 : 1));
