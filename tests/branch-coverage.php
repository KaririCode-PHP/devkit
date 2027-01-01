<?php

declare(strict_types=1);

/**
 * Counts the branches of src/ that the tests take, one test file at a time, and keeps the result of each file as soon
 * as it exists: a run that was stopped goes on with the test files it had not finished (ADR-051).
 *
 * PHP compiles a file differently when classes it uses are loaded already, so two processes can give one branch two
 * numbers, and php-code-coverage, which joins the reports of processes by those numbers, then counts it twice and gives
 * the hits of one branch to another. OPcache compiles each file on its own, and without its optimizer the opcodes stay
 * those of the source. Every process of this count runs that way, the launchers that the tests start included, and the
 * branches it reports must be the ones of the inventory, which loads each file of src/ once. A result with any other
 * branch is refused, and a branch that no test loads counts as not taken.
 *
 * §19.5 of the specification asks for 90% of the domain and does not say which code that is. This repository takes all of
 * src/ as domain, so each of its directories has to reach the floor: none of them hides behind the average.
 *
 * A result belongs to one committed tree, one toolchain and one PHP. It lies in the store under the digest of the three
 * and is never used for another. The store survives the machine when its directory does: pass one that is kept.
 *
 * Usage: php tests/branch-coverage.php [--jobs=<n>] [--part=<i>/<n>] [--store=<directory>] [--floor=<percent>] [--report=<file.json>]
 * after kcode init, with Xdebug and OPcache installed, from a clean checkout. A part measures every n-th test file from
 * the i-th on, and the count is decided by the run that finds every test file in the store.
 * Exit 0 each directory reaches the floor, or the part is measured, 1 one does not, 2 the branches could not be counted.
 */

use KaririCode\Devkit\Core\ProcessExecutor;
use KaririCode\Devkit\Security\Workspace;
use SebastianBergmann\CodeCoverage\CodeCoverage;
use SebastianBergmann\CodeCoverage\Driver\Selector;
use SebastianBergmann\CodeCoverage\Filter;

require __DIR__ . '/../vendor/autoload.php';
require __DIR__ . '/../.kcode/vendor/autoload.php';

const ROOT = __DIR__ . '/..';
/**
 * What each process of the count needs from PHP; a file, because the launchers that the tests start read it too. The JIT
 * does not run beside Xdebug, and PHP warns of it in every process when the host turns it on.
 */
const SETTINGS = [
    'xdebug.mode' => 'coverage',
    'opcache.enable' => '1',
    'opcache.enable_cli' => '1',
    'opcache.optimization_level' => '0',
    'opcache.jit' => 'disable',
    'opcache.jit_buffer_size' => '0',
];
const PHPUNIT = ['.kcode/vendor/bin/phpunit', '--configuration', 'phpunit.xml.dist', '--no-coverage', '--no-logging', '--colors=never'];
/** A test file with any issue has no result: a test that did not run took no branch. */
const STRICT = ['--fail-on-risky', '--fail-on-warning', '--fail-on-skipped', '--fail-on-incomplete', '--do-not-cache-result', '--order-by=default', '--no-progress'];

function fail(string $message): never
{
    fwrite(STDERR, 'branch coverage: ' . $message . "\n");

    exit(2);
}

/** The output of a command that has to succeed. */
function output(string ...$command): string
{
    $result = new ProcessExecutor(ROOT)->execute($command[0], array_values($command), false, 120);

    return $result->success ? trim($result->stdout) : fail(implode(' ', $command) . ' failed: ' . trim($result->stderr . $result->stdout));
}

function encode(mixed $value): string
{
    return json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
}

/** Writes a file that is complete whenever it exists: a run that stops here leaves the old one, or none. */
function keep(string $file, mixed $value): void
{
    $json = encode($value);
    $temporary = $file . '.' . getmypid() . '.tmp';
    $stream = fopen($temporary, 'wb');
    $isWritten = false !== $stream && fwrite($stream, $document = encode(['sha256' => hash('sha256', $json), 'value' => $json])) === strlen($document) && fsync($stream);
    if (! $isWritten || ! fclose($stream) || ! rename($temporary, $file)) {
        fail('cannot write ' . $file);
    }
}

/** What keep() wrote, or null when the file is missing or damaged, which means measuring it again. */
function kept(string $file): ?array
{
    $document = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;
    $json = is_array($document) ? $document['value'] ?? null : null;
    if (! is_string($json) || hash('sha256', $json) !== ($document['sha256'] ?? null)) {
        return null;
    }
    $value = json_decode($json, true);

    return is_array($value) ? $value : null;
}

/** @return array{revision: string, tree: string, toolchain: string} */
function identity(): array
{
    if ('' !== output('git', 'status', '--porcelain', '--untracked-files=normal')) {
        fail('the checkout has changes; commit them first, so that the count belongs to a revision');
    }
    $installed = array_map(static fn(string $file): string => (string) hash_file('sha256', ROOT . $file), ['/vendor/composer/installed.json', '/.kcode/vendor/composer/installed.json', '/tests/branch-coverage.php']);

    return ['revision' => output('git', 'rev-parse', 'HEAD'), 'tree' => output('git', 'rev-parse', 'HEAD^{tree}'), 'toolchain' => hash('sha256', implode('', $installed))];
}

/** The environment of every process of the count: SETTINGS after the configuration that PHP reads anyway. */
function environment(string $workspace): array
{
    $lines = [];
    // Before PHP 8.5 OPcache is a library of its own, and a host may install a library without loading it.
    foreach (['Zend OPcache' => 'opcache', 'xdebug' => 'xdebug'] as $extension => $library) {
        if (! extension_loaded($extension)) {
            $lines[] = 'zend_extension=' . $library;
        }
    }
    foreach (SETTINGS as $name => $value) {
        $lines[] = $name . '=' . $value;
    }
    // Xdebug keeps to src/ from the start. PHPUnit sets this filter when its own code is loaded, which Xdebug then follows as well.
    $filter = sprintf('<?php xdebug_set_filter(XDEBUG_FILTER_CODE_COVERAGE, XDEBUG_PATH_INCLUDE, [%s]);', var_export(realpath(ROOT . '/src') . '/', true));
    if (! mkdir($workspace . '/ini') || false === file_put_contents($workspace . '/ini/branches.ini', implode("\n", $lines) . "\n") || false === file_put_contents($workspace . '/filter.php', $filter)) {
        fail('cannot write in ' . $workspace);
    }
    $environment = array_diff_key(getenv(), ['XDEBUG_MODE' => 0, 'XDEBUG_CONFIG' => 0, 'INFECTION' => 0]);

    return [...$environment, 'PHP_INI_SCAN_DIR' => getenv('PHP_INI_SCAN_DIR') . PATH_SEPARATOR . $workspace . '/ini'];
}

/** @param list<string> $command */
function start(array $command, string $log, array $environment): mixed
{
    $process = proc_open(['php', ...$command], [['file', '/dev/null', 'r'], ['file', $log . '.out', 'w'], ['file', $log . '.err', 'w']], $pipes, ROOT, $environment);

    return is_resource($process) ? $process : fail('cannot start php ' . implode(' ', $command));
}

/** @param list<string> $command */
function run(array $command, string $log, array $environment): void
{
    if (0 !== proc_close(start($command, $log, $environment))) {
        fail('php ' . implode(' ', $command) . " failed:\n" . ending($log));
    }
}

function ending(string $log): string
{
    return trim(substr(file_get_contents($log . '.out') . "\n" . file_get_contents($log . '.err'), -4000));
}

/** A path under the root of the repository, also inside the name that Xdebug gives a closure. */
function relative(string $text): string
{
    return str_replace(realpath(ROOT) . '/', '', $text);
}

/**
 * The branches that a report names, by source file and function. The code outside every function is the declaration
 * that a file of src/ makes, which has no branch to take.
 *
 * @return array<string, array<string, array<int, array{list<int>, bool}>>> For each branch where it lies and whether a test took it
 */
function branches(CodeCoverage $coverage): array
{
    $branches = [];
    foreach ($coverage->getData(true)->functionCoverage() as $file => $functions) {
        foreach (array_diff_key($functions, ['{main}' => 0]) as $name => $function) {
            foreach ($function->branches as $id => $branch) {
                $branches[relative($file)][relative($name)][$id] = [[$branch->op_start, $branch->op_end, $branch->line_start, $branch->line_end], [] !== $branch->hit];
            }
        }
    }

    return $branches;
}

/** @return list<string> Each file of src/ */
function sources(): array
{
    $files = new RegexIterator(new RecursiveIteratorIterator(new RecursiveDirectoryIterator(ROOT . '/src', FilesystemIterator::SKIP_DOTS)), '/\.php\z/');

    return array_map(static fn(string $file): string => (string) realpath($file), array_keys(iterator_to_array($files)));
}

/** Child process: loads each file of src/ once and writes every branch that it holds. */
function inventory(string $output): void
{
    $cache = function_exists('opcache_get_status') ? opcache_get_status(false) : false;
    if (! extension_loaded('xdebug') || ! str_contains((string) ini_get('xdebug.mode'), 'coverage')) {
        fail('PHP has no Xdebug in coverage mode');
    }
    if (false === $cache || ! $cache['opcache_enabled'] || '0' !== ini_get('opcache.optimization_level')) {
        fail('PHP runs without OPcache, or with its optimizer');
    }
    $files = sources();
    $filter = new Filter();
    $filter->includeFiles($files);
    $coverage = new CodeCoverage(new Selector()->forLineAndPathCoverage($filter), $filter);
    $coverage->ignoreDeprecatedCode();
    $coverage->start('inventory');
    foreach ($files as $file) {
        require_once $file;
    }
    $coverage->stop(false);
    keep($output, [
        'php' => PHP_VERSION, 'xdebug' => phpversion('xdebug'), 'files' => count($files),
        'branches' => array_map(static fn(array $functions): array => array_map(static fn(array $all): array => array_map(static fn(array $branch): array => $branch[0], $all), $functions), branches($coverage)),
    ]);
}

/** @return array<string, list<string>> The tests of each test file, the files with most tests first */
function plan(string $workspace, array $environment): array
{
    run([...PHPUNIT, '--list-tests-xml', $workspace . '/tests.xml'], $workspace . '/list', $environment);
    $plan = [];
    foreach (simplexml_load_file($workspace . '/tests.xml')->tests->testClass ?? [] as $class) {
        foreach ($class->testMethod as $test) {
            $plan[relative((string) $class['file'])][] = (string) $test['id'];
        }
    }
    uksort($plan, static fn(string $a, string $b): int => [count($plan[$b]), $a] <=> [count($plan[$a]), $b]);

    return [] === $plan ? fail('PHPUnit lists no test') : $plan;
}

/**
 * The name of the function in the inventory. Xdebug 3 leaves the class out when a method runs through a first-class
 * callable, such as self::isAllowed(...), and does not report most of those runs at all: the count is a lower bound.
 *
 * @param array<string, mixed> $functions
 */
function member(string $name, array $functions): string
{
    $methods = array_values(array_filter(array_keys($functions), static fn(string $function): bool => str_ends_with($function, '->' . $name)));

    return ! isset($functions[$name]) && 1 === count($methods) ? $methods[0] : $name;
}

/**
 * What one test file took. Refuses a run whose tests are not those of the plan, and a branch that the inventory does not have.
 *
 * @param list<string> $tests
 * @param array<string, array<string, array<int, list<int>>>> $inventory
 */
function result(array $tests, string $directory, array $inventory): array
{
    preg_match_all('/^Test Finished \((.+)\)$/m', (string) file_get_contents($directory . '/events.txt'), $finished);
    sort($tests);
    sort($finished[1]);
    if ($tests !== $finished[1]) {
        throw new RuntimeException('ran ' . count($finished[1]) . ' tests, and the plan has ' . count($tests));
    }
    // The report is PHP and runs when it is loaded; this count wrote it a moment ago.
    $coverage = (static fn(): mixed => require $directory . '/coverage.php')();
    if (! $coverage instanceof CodeCoverage) {
        throw new RuntimeException('has no coverage report');
    }
    $taken = [];
    foreach (branches($coverage) as $file => $functions) {
        foreach ($functions as $name => $branches) {
            $name = member($name, $inventory[$file] ?? []);
            if (array_map(static fn(array $branch): array => $branch[0], $branches) !== ($inventory[$file][$name] ?? null)) {
                throw new RuntimeException(sprintf('compiled %s of %s in another way than the inventory, so its branches cannot be joined', $name, $file));
            }
            if ([] !== $ids = array_keys(array_filter($branches, static fn(array $branch): bool => $branch[1]))) {
                $taken[$file][$name] = array_values(array_unique([...$taken[$file][$name] ?? [], ...$ids]));
            }
        }
    }

    return ['tests' => $tests, 'branches' => $taken];
}

/**
 * Measures the test files as child processes, at most $jobs at a time, and keeps each result as soon as it is there.
 *
 * @param array<string, list<string>> $missing
 * @return list<string> Why each test file without a result has none
 */
function measure(array $missing, int $jobs, string $store, string $workspace, array $environment, array $inventory): array
{
    $running = [];
    $failures = [];
    $done = 0;
    $total = count($missing);
    $queue = array_keys($missing);
    while ([] !== $queue || [] !== $running) {
        while ([] !== $queue && count($running) < $jobs) {
            $file = array_shift($queue);
            $directory = $workspace . '/' . count($queue);
            mkdir($directory);
            $command = ['-d', 'auto_prepend_file=' . $workspace . '/filter.php', ...PHPUNIT, ...STRICT, '--path-coverage', '--coverage-php', $directory . '/coverage.php', '--log-events-text', $directory . '/events.txt', $file];
            $running[$file] = [start($command, $directory . '/log', $environment), $directory, hrtime(true)];
        }
        foreach ($running as $file => [$process, $directory, $started]) {
            $status = proc_get_status($process);
            if ($status['running']) {
                continue;
            }
            proc_close($process);
            unset($running[$file]);

            try {
                if (0 !== $status['exitcode']) {
                    throw new RuntimeException('ended with ' . $status['exitcode'] . ":\n" . ending($directory . '/log'));
                }
                keep($store . '/' . strtr($file, '/', '.') . '.json', result($missing[$file], $directory, $inventory));
            } catch (RuntimeException $failure) {
                $failures[] = $file . ' ' . $failure->getMessage();
            }
            Workspace::remove($directory);
            fprintf(STDERR, "%3d of %d  %5.1f s  %s%s\n", ++$done, $total, (hrtime(true) - $started) / 1e9, $file, isset($failure) ? '  FAILED' : '');
            unset($failure);
        }
        usleep(50_000);
    }

    return $failures;
}

/** @param array<string, array<int|string, mixed>> $lists */
function total(array $lists): int
{
    return array_sum(array_map(count(...), $lists));
}

/**
 * @return array{branches: array{taken: int, all: int}, layers: array<string, array{taken: int, all: int}>, not_taken: array<string, array<string, list<string>>>}
 *         In all of src/ and in each of its directories, and the lines of each branch that no test took
 */
function count_up(array $inventory, array $results): array
{
    $taken = [];
    foreach ($results as $result) {
        foreach ($result['branches'] as $file => $functions) {
            foreach ($functions as $name => $ids) {
                $taken[$file . "\n" . $name] = ($taken[$file . "\n" . $name] ?? []) + array_fill_keys($ids, true);
            }
        }
    }
    $layers = $notTaken = [];
    foreach ($inventory['branches'] as $file => $functions) {
        $layer = implode('/', array_slice(explode('/', $file), 0, 2));
        $layers[$layer] ??= ['taken' => 0, 'all' => 0];
        foreach ($functions as $name => $branches) {
            $missing = array_diff_key($branches, $taken[$file . "\n" . $name] ?? []);
            $layers[$layer]['all'] += count($branches);
            $layers[$layer]['taken'] += count($branches) - count($missing);
            foreach ($missing as [, , $first, $last]) {
                $notTaken[$file][$name][] = $first === $last ? (string) $first : $first . '-' . $last;
            }
        }
    }
    ksort($layers);

    return ['branches' => ['taken' => array_sum(array_column($layers, 'taken')), 'all' => array_sum(array_column($layers, 'all'))], 'layers' => $layers, 'not_taken' => $notTaken];
}

$options = [];
foreach (array_slice($argv, 1) as $argument) {
    if (1 !== preg_match('/\A--(jobs|part|store|floor|report|inventory)=(.+)\z/s', $argument, $match)) {
        fail('usage: php tests/branch-coverage.php [--jobs=<n>] [--part=<i>/<n>] [--store=<directory>] [--floor=<percent>] [--report=<file.json>]');
    }
    $options[$match[1]] = $match[2];
}
if (isset($options['inventory'])) {
    inventory($options['inventory']);

    exit(0);
}
if (1 !== preg_match('~\A([1-9]\d?)/([1-9]\d?)\z~', $options['part'] ?? '1/1', $match) || (int) $match[1] > (int) $match[2]) {
    fail('--part takes <i>/<n>, such as 1/4');
}
[$part, $parts] = [(int) $match[1], (int) $match[2]];
$floor = $options['floor'] ?? '90';
if (! is_numeric($floor)) {
    fail('--floor takes a percentage');
}

$identity = identity();
$workspace = Workspace::create('kcode-branches-') ?? fail('cannot create a private directory');
register_shutdown_function(static fn() => Workspace::remove($workspace));
$environment = environment($workspace);
// OPcache leaves a file that is less than two seconds old to PHP, which compiles it in another way. The setting that turns
// this off is no answer: a test that writes a PHP file twice would read the first one again.
sleep(max(0, min(2, max(array_map(filemtime(...), sources())) + 2 - time())));
run([__FILE__, '--inventory=' . $workspace . '/inventory.json'], $workspace . '/inventory', $environment);
$inventory = kept($workspace . '/inventory.json') ?? fail('the inventory is damaged');
$plan = plan($workspace, $environment);

// The revision stays out of the key: another commit of the same tree has the same branches.
$key = hash('sha256', encode([$identity['tree'], $identity['toolchain'], $inventory, $plan]));
$store = ($options['store'] ?? ROOT . '/.kcode/build/branch-coverage') . '/' . $key;
if (! is_dir($store) && ! mkdir($store, 0o777, true)) {
    fail('cannot create ' . $store);
}
$result = static fn(string $file): ?array => kept($store . '/' . strtr($file, '/', '.') . '.json');
$selected = array_filter(array_keys($plan), static fn(int $index): bool => $index % $parts === $part - 1, ARRAY_FILTER_USE_KEY);
$missing = array_filter(array_intersect_key($plan, array_flip($selected)), static fn(string $file): bool => null === $result($file), ARRAY_FILTER_USE_KEY);
fprintf(STDERR, "%d of %d test files are in %s\n", count($selected) - count($missing), count($selected), $store);
$failures = measure($missing, max(1, (int) ($options['jobs'] ?? 4)), $store, $workspace, $environment, $inventory['branches']);
if ([] !== $failures) {
    fail(count($failures) . " test files have no result; the others are kept:\n" . implode("\n\n", $failures));
}

$results = array_filter(array_map($result, array_combine(array_keys($plan), array_keys($plan))));
if (count($results) < count($plan)) {
    printf("branch coverage: part %d of %d measured; %d of %d test files are in the store\n", $part, $parts, count($results), count($plan));

    exit(0);
}
$count = count_up($inventory, $results);
$percent = static fn(array $branches): float => 100 * $branches['taken'] / max(1, $branches['all']);
$low = array_keys(array_filter($count['layers'], static fn(array $branches): bool => $percent($branches) < (float) $floor));
if (isset($options['report'])) {
    $report = [...$identity, 'php' => $inventory['php'], 'xdebug' => $inventory['xdebug'], 'settings' => SETTINGS, 'source_files' => $inventory['files'], 'test_files' => count($plan), 'tests' => total($plan), 'floor' => (float) $floor, 'passed' => [] === $low, ...$count];
    if (false === file_put_contents($options['report'], json_encode($report, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n")) {
        fail('cannot write ' . $options['report']);
    }
}
foreach ($count['layers'] as $layer => $branches) {
    printf("%-18s %6.2f%%  %5d of %5d branches\n", $layer, $percent($branches), ...array_values($branches));
}
printf("Branch coverage of src/: %.2f%% (%d of %d branches), floor %s%% in each directory.\n", $percent($count['branches']), ...[...array_values($count['branches']), $floor]);
printf("%d tests in %d files, PHP %s, Xdebug %s.\n", total($plan), count($plan), $inventory['php'], $inventory['xdebug']);

if ([] !== $low) {
    fwrite(STDERR, 'branch coverage: under the floor: ' . implode(', ', $low) . "\n");
}

exit([] === $low ? 0 : 1);
