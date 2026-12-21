<?php

declare(strict_types=1);

/*
 * The configuration a component declares, for `kcode config:providers`: every class of the source
 * directory that implements KaririCode\Contract\Configuration\ConfigProvider is built and asked for its
 * namespace, its defaults and its schema, and the three answers are checked against each other.
 *
 * Usage: kcode config:providers [<source-dir>]
 *
 * It runs the code of the project: the autoloader of vendor/, each source file that names the contract
 * and the constructor and the three methods of each provider. It does not boot the component, read a
 * configuration file or reach a server, so a pass says that the declaration agrees with itself and not
 * that the component works with it. That needs a test that boots the component.
 *
 * Exit status: 0 when every provider agrees with itself, or when there is none; 1 when one does not;
 * 2 when a provider could not be asked, which is not a pass.
 */

use KaririCode\Contract\Configuration\ConfigProvider;

const SCALAR_TYPES = ['string', 'int', 'integer', 'float', 'double', 'bool', 'boolean', 'array', 'numeric', 'scalar'];

/** The class a source file declares, or null when it declares none. */
function declaredClass(string $source): ?string
{
    $tokens = array_values(array_filter(PhpToken::tokenize($source), static fn(PhpToken $token): bool => ! $token->isIgnorable()));
    $namespace = '';
    foreach ($tokens as $position => $token) {
        $next = $tokens[$position + 1] ?? null;
        if ($token->is(T_NAMESPACE) && $next !== null) {
            $namespace = $next->text . '\\';
        }
        if ($token->is(T_CLASS) && $next !== null && $next->is(T_STRING)) {
            return $namespace . $next->text;
        }
    }

    return null;
}

/**
 * The classes of the source directory whose file names the contract, in the order of their paths.
 *
 * @return list<string>
 */
function candidates(string $source): array
{
    $paths = [];
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($source, FilesystemIterator::SKIP_DOTS)) as $file) {
        if ($file instanceof SplFileInfo && $file->isFile() && $file->getExtension() === 'php') {
            $paths[] = $file->getPathname();
        }
    }
    sort($paths);

    $classes = [];
    foreach ($paths as $path) {
        $contents = (string) file_get_contents($path);
        $class = str_contains($contents, 'ConfigProvider') ? declaredClass($contents) : null;
        if ($class !== null) {
            $classes[] = $class;
        }
    }

    return $classes;
}

/** The provider a class is, or null for a class that is none or that only its children can build. */
function providerOf(string $class): ?ConfigProvider
{
    if (! class_exists($class)) {
        throw new LogicException('The autoloader does not find the class.');
    }
    $reflection = new ReflectionClass($class);
    $provider = $reflection->implementsInterface(ConfigProvider::class) && $reflection->isInstantiable() ? $reflection->newInstance() : null;

    return $provider instanceof ConfigProvider ? $provider : null;
}

/** Whether a default may stand under a schema type, as kariricode/configurator reads one. */
function accepts(string $type, mixed $value): bool
{
    return match ($type) {
        'string' => is_string($value),
        'int', 'integer' => is_int($value),
        'float', 'double' => is_float($value),
        'bool', 'boolean' => is_bool($value),
        'array' => is_array($value),
        'numeric' => is_numeric($value),
        'scalar' => is_scalar($value),
        default => $value instanceof $type,
    };
}

/**
 * The value of a key of the defaults, which a provider may write as a dotted path or as nested arrays.
 *
 * @param array<array-key, mixed> $defaults
 *
 * @return array{bool, mixed} whether the key is there, and its value
 */
function defaultOf(array $defaults, string $key): array
{
    if (array_key_exists($key, $defaults)) {
        return [true, $defaults[$key]];
    }
    $value = $defaults;
    foreach (explode('.', $key) as $segment) {
        if (! is_array($value) || ! array_key_exists($segment, $value)) {
            return [false, null];
        }
        $value = $value[$segment];
    }

    return [true, $value];
}

/** What is wrong with one key of the schema, or null. A message names keys and types, never a value. */
function problemOfType(string $key, mixed $descriptor, bool $present, mixed $default): ?string
{
    if (! is_string($descriptor)) {
        return "schema '{$key}' is " . get_debug_type($descriptor) . ', not the name of a type';
    }
    $type = ltrim($descriptor, '?');
    if (! in_array($type, SCALAR_TYPES, true) && ! class_exists($type) && ! interface_exists($type)) {
        return "schema '{$key}' names '{$descriptor}', which is neither a type nor a class";
    }
    if (! $present || ($default === null && $descriptor !== $type) || accepts($type, $default)) {
        return null;
    }

    return "default '{$key}' is " . get_debug_type($default) . " where the schema says {$descriptor}";
}

/**
 * The keys of the defaults that no key of the schema covers: neither the key itself, nor a key above it
 * (`channels` covers `channels.app`), nor a key below it (`logging.level` types a part of `logging`).
 *
 * @param array<array-key, mixed> $defaults
 * @param array<array-key, mixed> $schema
 *
 * @return list<string>
 */
function untypedKeys(array $defaults, array $schema): array
{
    $untyped = [];
    foreach (array_map(strval(...), array_keys($defaults)) as $key) {
        $covers = static fn(int|string $typed): bool => $typed === $key || str_starts_with($key, $typed . '.') || str_starts_with((string) $typed, $key . '.');
        if (! array_any(array_keys($schema), $covers)) {
            $untyped[] = "default '{$key}' has no type in the schema";
        }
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
    $defaults = $provider->defaults();
    $schema = $provider->schema();
    $problems = preg_match('/^[A-Za-z0-9_-]+$/D', $provider->namespace()) === 1 ? [] : ['the namespace is not one top-level key'];
    foreach ($schema as $key => $descriptor) {
        [$present, $default] = defaultOf($defaults, (string) $key);
        $problem = problemOfType((string) $key, $descriptor, $present, $default);
        if ($problem !== null) {
            $problems[] = $problem;
        }
    }

    return [...$problems, ...untypedKeys($defaults, $schema)];
}

$arguments = array_slice($argv, 1);
if (count($arguments) > 1 || str_starts_with($arguments[0] ?? '', '-')) {
    fwrite(STDERR, "Usage: kcode config:providers [<source-dir>]\n");
    exit(2);
}
$source = $arguments[0] ?? 'src';
$autoload = './vendor/autoload.php';
if (! is_dir($source) || ! is_file($autoload)) {
    fwrite(STDERR, "config-providers: '{$source}' and vendor/autoload.php must exist; run composer install first\n");
    exit(2);
}
require $autoload;

$status = 0;
$owners = [];
foreach (candidates($source) as $name) {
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
fwrite(STDOUT, 'config-providers: ' . count($owners) . " namespace(s) declared; the component was not booted\n");
exit($status);
