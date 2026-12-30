<?php

declare(strict_types=1);

/*
 * The configuration a component declares, for `kcode config:providers`: every class of the source
 * directory that implements KaririCode\Contract\Configuration\ConfigProvider is built and asked for its
 * namespace, its defaults and its schema, and the three answers are checked against each other.
 *
 * Usage: kcode config:providers [<source-dir>]
 *
 * It runs the code of the project: the autoloader of vendor/, each source file that declares a
 * provider and the constructor and the three methods of each provider. It does not boot the component, read a
 * configuration file or reach a server, so a pass says that the declaration agrees with itself and not
 * that the component works with it. That needs a test that boots the component.
 *
 * Exit status: 0 when every provider agrees with itself, or when there is none; 1 when one does not;
 * 2 when a provider could not be asked or a source file could not be read, which is not a pass.
 */

namespace KaririCode\Devkit\Quality\Providers;

use FilesystemIterator;
use KaririCode\Contract\Configuration\ConfigProvider;
use LogicException;
use PhpToken;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use ReflectionClass;
use RuntimeException;
use SplFileInfo;
use Throwable;

/** How the notice of fwrite() names a pipe whose reader is gone (EPIPE). */
const BROKEN_PIPE = 'errno=32 ';

const SCALAR_TYPES = ['string', 'int', 'integer', 'float', 'double', 'bool', 'boolean', 'array', 'numeric', 'scalar'];

/** A class or an interface of the project, with the short names it extends or implements. */
final readonly class DeclaredType
{
    /** @param list<string> $parents */
    public function __construct(public bool $isClass, public array $parents) {}

    /** @param list<string> $names */
    public function extendsOneOf(array $names): bool
    {
        return array_intersect($this->parents, $names) !== [];
    }
}

/** What a source file says about the contract. */
final readonly class SourceDeclarations
{
    /**
     * @param list<string>                $aliases The names the file gives the contract: `ConfigProvider`, or the alias of its `use`
     * @param array<string, DeclaredType> $types   The classes and interfaces it declares, by name
     */
    public function __construct(public array $aliases, public array $types) {}
}

/** The defaults of a provider as one tree, and the keys that do not fit into one. */
final readonly class DefaultTree
{
    /**
     * @param array<array-key, mixed> $values
     * @param list<string>            $problems
     */
    public function __construct(public array $values, public array $problems) {}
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

/** @return array<array-key, mixed> The entries of an array; none for any other value */
function entries(mixed $value): array
{
    return \is_array($value) ? $value : [];
}

function declarations(string $source): SourceDeclarations
{
    $tokens = array_values(array_filter(PhpToken::tokenize($source), static fn(PhpToken $token): bool => ! $token->isIgnorable()));
    $namespace = '';
    $aliases = ['ConfigProvider'];
    $types = [];
    $previous = '';
    foreach ($tokens as $position => $token) {
        $next = $tokens[$position + 1] ?? null;
        if ($next === null) {
            break;
        }
        if ($token->is(T_NAMESPACE) && $next->is([T_STRING, T_NAME_QUALIFIED])) {
            $namespace = $next->text . '\\';
        }
        if ($token->is(T_AS) && $next->is(T_STRING) && shortName($previous) === 'ConfigProvider') {
            $aliases[] = $next->text;
        }
        if ($token->is([T_CLASS, T_INTERFACE]) && $next->is(T_STRING)) {
            $types[$namespace . $next->text] = new DeclaredType($token->is(T_CLASS), parents($tokens, $position + 2));
        }
        $previous = $token->text;
    }

    return new SourceDeclarations($aliases, $types);
}

/** The last segment of a name, qualified or not. */
function shortName(string $name): string
{
    $parts = explode('\\', $name);

    return $parts[\count($parts) - 1];
}

/**
 * The short names between the name of a type and its body.
 *
 * @param list<PhpToken> $tokens
 *
 * @return list<string>
 */
function parents(array $tokens, int $position): array
{
    $names = [];
    for (; isset($tokens[$position]) && $tokens[$position]->text !== '{'; ++$position) {
        if ($tokens[$position]->is([T_STRING, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED, T_NAME_RELATIVE])) {
            $names[] = shortName($tokens[$position]->text);
        }
    }

    return $names;
}

/**
 * The PHP files under a directory, in the order of their paths.
 *
 * @return list<string>
 */
function sources(string $directory): array
{
    $paths = [];
    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS));
    foreach ($files as $file) {
        if (! $file instanceof SplFileInfo) {
            continue;
        }
        if ($file->isFile() && $file->getExtension() === 'php') {
            $paths[] = $file->getPathname();
        }
    }
    sort($paths);

    return $paths;
}

/**
 * The classes of the source directory that implement the contract, by its name, its alias or a parent of
 * the directory, in the order of their paths. The names are read and no file is run; providerOf() then
 * asks PHP whether the class is a provider.
 *
 * @return list<string>
 */
function candidates(string $source): array
{
    $types = [];
    $contracts = [];
    foreach (sources($source) as $path) {
        $code = @file_get_contents($path);
        if ($code === false) {
            throw new RuntimeException('cannot read ' . $path);
        }
        $file = declarations($code);
        $types += $file->types;
        foreach (array_keys(array_filter($file->types, static fn(DeclaredType $type): bool => $type->extendsOneOf($file->aliases))) as $name) {
            $contracts[shortName($name)] = true;
        }
    }
    do {
        $known = \count($contracts);
        foreach (array_keys(array_filter($types, static fn(DeclaredType $type): bool => $type->extendsOneOf(array_keys($contracts)))) as $name) {
            $contracts[shortName($name)] = true;
        }
    } while (\count($contracts) > $known);

    return array_keys(array_filter(
        $types,
        static fn(DeclaredType $type, string $name): bool => $type->isClass && isset($contracts[shortName($name)]),
        ARRAY_FILTER_USE_BOTH,
    ));
}

/** The provider a class is, or null for a class that is none or that only its children can build. */
function providerOf(string $class): ?ConfigProvider
{
    if (! class_exists($class)) {
        throw new LogicException('The autoloader does not find the class.');
    }
    $reflection = new ReflectionClass($class);
    if (! $reflection->implementsInterface(ConfigProvider::class) || $reflection->isAbstract()) {
        return null;
    }
    // A private constructor throws here: a provider the script cannot build is not a pass.
    $provider = $reflection->newInstance();

    return $provider instanceof ConfigProvider ? $provider : null;
}

/** Whether a default may stand under a schema type. A null stands under any, as in kariricode/configurator. */
function accepts(string $type, mixed $value): bool
{
    return $value === null || match ($type) {
        'string' => \is_string($value),
        'int', 'integer' => \is_int($value),
        'float', 'double' => \is_float($value),
        'bool', 'boolean' => \is_bool($value),
        'array' => \is_array($value),
        'numeric' => is_numeric($value),
        'scalar' => \is_scalar($value),
        default => $value instanceof $type,
    };
}

/**
 * The first of the other keys that holds this one or that this one holds, or null.
 *
 * @param list<string> $others
 */
function overlap(string $key, array $others): ?string
{
    return array_values(array_filter($others, static fn(string $other): bool => str_starts_with($key . '.', $other . '.') || str_starts_with($other . '.', $key . '.')))[0] ?? null;
}

/**
 * The defaults as one tree, whether the provider writes a key as a dotted path or as nested arrays.
 *
 * @param array<array-key, mixed> $defaults
 */
function expand(array $defaults): DefaultTree
{
    $tree = [];
    $keys = [];
    $problems = [];
    foreach (array_keys($defaults) as $name) {
        $key = (string) $name;
        $other = overlap($key, $keys);
        if ($other !== null) {
            $problems[] = "default '{$key}' and default '{$other}' overlap";
        }
        $keys[] = $key;
        $tree = array_replace_recursive($tree, nested(explode('.', $key), $defaults[$name]));
    }

    return new DefaultTree($tree, $problems);
}

/**
 * The value under a path of keys, as nested arrays.
 *
 * @param non-empty-list<string> $path
 *
 * @return array<array-key, mixed>
 */
function nested(array $path, mixed $value): array
{
    $inner = \array_slice($path, 1);

    return [$path[0] => $inner === [] ? $value : nested($inner, $value)];
}

/**
 * The value at a path of the tree; null when the path is absent.
 *
 * @param array<array-key, mixed> $tree
 */
function valueAt(array $tree, string $path): mixed
{
    $segments = explode('.', $path, 2);

    return isset($segments[1]) ? valueAt(entries($tree[$segments[0]] ?? null), $segments[1]) : $tree[$path] ?? null;
}

/** What is wrong with one key of the schema, or null. A message names keys and types, never a value. */
function problemOfType(string $key, mixed $descriptor, mixed $default): ?string
{
    if (! \is_string($descriptor)) {
        return "schema '{$key}' is " . get_debug_type($descriptor) . ', not the name of a type';
    }
    $type = str_starts_with($descriptor, '?') ? substr($descriptor, 1) : $descriptor;
    if (! \in_array($type, SCALAR_TYPES, true) && ! class_exists($type) && ! interface_exists($type)) {
        return "schema '{$key}' names '{$descriptor}', which is neither a type nor a class";
    }

    return accepts($type, $default) ? null : "default '{$key}' is " . get_debug_type($default) . " where the schema says {$descriptor}";
}

/**
 * The paths of the tree that no key of the schema types, neither the path itself nor one above it.
 *
 * @param array<array-key, mixed> $tree
 * @param list<string>            $typed
 *
 * @return list<string>
 */
function untypedPaths(array $tree, array $typed, string $prefix = ''): array
{
    $untyped = [];
    foreach (array_keys($tree) as $name) {
        $path = $prefix . $name;
        if (\in_array($path, $typed, true)) {
            continue;
        }
        $reaches = \is_array($tree[$name]) && array_any($typed, static fn(string $key): bool => str_starts_with($key, $path . '.'));
        array_push($untyped, ...($reaches ? untypedPaths(entries($tree[$name]), $typed, $path . '.') : ["default '{$path}' has no type in the schema"]));
    }

    return $untyped;
}

/**
 * What a provider declares that does not agree with the rest of it.
 *
 * @return list<string>
 */
function disagreements(ConfigProvider $provider): array
{
    $schema = $provider->schema();
    $defaults = expand($provider->defaults());
    $problems = $defaults->problems;
    if (preg_match('/^[A-Za-z0-9_-]+$/D', $provider->namespace()) !== 1) {
        $problems[] = 'the namespace is not one top-level key';
    }
    // PHP turns a key such as '404' into an integer.
    $typed = array_map(strval(...), array_keys($schema));
    foreach ($typed as $key) {
        $problem = problemOfType($key, $schema[$key], valueAt($defaults->values, $key));
        if ($problem !== null) {
            $problems[] = $problem;
        }
    }

    return [...$problems, ...untypedPaths($defaults->values, $typed)];
}

$arguments = arguments($argv);
if (\count($arguments) > 1 || str_starts_with($arguments[0] ?? '', '-')) {
    fwrite(STDERR, "Usage: kcode config:providers [<source-dir>]\n");
    exit(2);
}
$source = $arguments[0] ?? 'src';
$autoload = './vendor/autoload.php';
if (! is_dir($source) || ! is_file($autoload)) {
    fwrite(STDERR, "config-providers: '{$source}' and vendor/autoload.php must exist; run composer install first\n");
    exit(2);
}
// Code of the project that ends the process would end this check with its own status.
register_shutdown_function(static function (): void {
    if (! \defined('CONFIG_PROVIDERS_FINISHED')) {
        fwrite(STDERR, "config-providers: the code of the project ended the process\n");
        exit(2);
    }
});

try {
    require $autoload;
} catch (Throwable $failure) {
    // Named and not quoted, as below: the message of project code may hold a value.
    fwrite(STDERR, 'config-providers: vendor/autoload.php does not load: ' . $failure::class . "\n");
    \define('CONFIG_PROVIDERS_FINISHED', true);
    exit(2);
}

try {
    $names = candidates($source);
} catch (RuntimeException $failure) {
    fwrite(STDERR, 'config-providers: ' . addcslashes($failure->getMessage(), "\x00..\x1f\x7f") . "\n");
    \define('CONFIG_PROVIDERS_FINISHED', true);
    exit(2);
}

$status = 0;
$owners = [];
foreach ($names as $name) {
    try {
        $provider = providerOf($name);
        if (! $provider instanceof ConfigProvider) {
            continue;
        }
        $namespace = $provider->namespace();
        $problems = disagreements($provider);
    } catch (Throwable $failure) {
        fwrite(STDERR, "{$name}: could not be asked: " . $failure::class . "\n");
        $status = 2;

        continue;
    }
    if (isset($owners[$namespace])) {
        $problems[] = "the namespace '{$namespace}' already belongs to {$owners[$namespace]}";
    }
    $owners[$namespace] ??= $name;
    foreach ($problems as $problem) {
        fwrite(STDERR, "{$name}: {$problem}\n");
    }
    $status = max($status, $problems === [] ? 0 : 1);
}
// A reader that closed the pipe, as `head` does, has what it wants: the line it does not read is not an error.
set_error_handler(static fn(int $level, string $message): bool => str_contains($message, BROKEN_PIPE), E_NOTICE);
fwrite(STDOUT, 'config-providers: ' . \count($owners) . " namespace(s) declared; the component was not booted\n");
\define('CONFIG_PROVIDERS_FINISHED', true);
exit($status);
