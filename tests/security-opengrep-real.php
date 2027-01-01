<?php

declare(strict_types=1);

use KaririCode\Devkit\Exception\SemgrepInvalidReportException;
use KaririCode\Devkit\Security\BoundedExecutor;
use KaririCode\Devkit\Security\ConfigurationScope;
use KaririCode\Devkit\Security\ExecutionBudget;
use KaririCode\Devkit\Security\RuleEngine;
use KaririCode\Devkit\Security\SecurityFinding;
use KaririCode\Devkit\Security\SecurityFindingRecord;
use KaririCode\Devkit\Security\SemgrepAdapter;
use KaririCode\Devkit\Security\SourceScope;
use KaririCode\Devkit\Security\Workspace;
use KaririCode\Devkit\ValueObject\Sha256;

require __DIR__ . '/../vendor/autoload.php';

/**
 * Differential proof of Specification §24.2 / E-098, not full G6 admission.
 * Both executable paths and digests come from the caller after provenance verification.
 */
(static function (array $argv): void {
    if (5 !== count($argv) || 'Linux' !== PHP_OS_FAMILY) {
        fwrite(STDERR, "Usage: php tests/security-opengrep-real.php <semgrep> <sha256> <opengrep> <sha256>\n");
        exit(2);
    }
    $tools = ['semgrep' => [$argv[1], $argv[2], '1.188.0'], 'opengrep' => [$argv[3], $argv[4], '2.2.0']];
    foreach ($tools as [$path, $digest]) {
        if (realpath($path) !== $path || ! is_executable($path) || ! hash_equals($digest, (string) hash_file('sha256', $path))) {
            throw new RuntimeException('Executable pin mismatch.');
        }
    }
    $work = Workspace::create('kcode-rule-engines-', ['home', 'rules']);
    if (null === $work) {
        throw new RuntimeException('Cannot create private workspace.');
    }
    $labels = 0;
    $findings = 0;
    $fixture = __DIR__ . '/Fixtures/security-corpus';
    $write = static function (string $root, string $file, string $content): void {
        $directory = dirname($root . '/' . $file);
        if (! is_dir($directory)) {
            mkdir($directory, 0o700, true);
        }
        file_put_contents($root . '/' . $file, $content);
    };
    $scan = static function (string $root, RuleEngine $engine, bool $configuration) use ($work, $tools): array {
        [$path, $digest, $version] = $tools[$engine->value];
        $scope = $configuration ? new ConfigurationScope($root) : new SourceScope($root, ['src']);
        $adapter = new SemgrepAdapter($version, Sha256::from($digest), $scope, $work . '/rules', $engine);
        $result = new BoundedExecutor()->execute(
            [$path, ...$adapter->arguments()],
            $root,
            ['PATH' => '/usr/bin:/bin', 'HOME' => $work . '/home'],
            new ExecutionBudget(120_000, 8_388_608),
        );

        return array_map(static function (SecurityFinding $finding): array {
            $fields = SecurityFindingRecord::fields($finding);
            unset($fields['provider'], $fields['provider_version'], $fields['provider_sha256']);

            return $fields;
        }, $adapter->normalize($result));
    };

    try {
        foreach (['vulnerable', 'clean'] as $variant) {
            $root = $work . '/' . $variant;
            $expected = [[], []];
            $record = static function (int $scope, string $file, int $line, string $rules) use (&$expected, &$labels): void {
                ++$labels;
                foreach ('none' === $rules ? [] : explode('+', $rules) as $rule) {
                    $expected[$scope][] = $file . ':' . $line . ':' . $rule;
                }
            };
            foreach (glob($fixture . '/' . $variant . '/src/*.phps') ?: [] as $source) {
                $name = 'src/' . basename($source, '.phps') . '.php';
                $write($root, $name, (string) file_get_contents($source));
                foreach (file($source) ?: [] as $index => $line) {
                    if (1 === preg_match('/\bsemgrep=([A-Za-z0-9.+_-]+)\s*$/', $line, $match)) {
                        $record(0, $name, $index + 1, $match[1]);
                    }
                }
            }
            $files = [];
            $name = null;
            foreach (explode("\n", rtrim((string) file_get_contents($fixture . '/' . $variant . '/config.txtar'), "\n")) as $line) {
                if (1 === preg_match('/\A-- (\S+) --\z/', $line, $match)) {
                    $name = $match[1];
                    $files[$name] = [];
                } elseif (null !== $name) {
                    $files[$name][] = $line;
                }
            }
            foreach ($files as $name => $lines) {
                $write($root, $name, implode("\n", $lines) . "\n");
                foreach ($lines as $index => $line) {
                    if (1 === preg_match('/\bsemgrep-config=([A-Za-z0-9._-]+)\z/', $line, $match)) {
                        $record(1, $name, $index + 2, $match[1]);
                    }
                }
            }
            $manifest = ['name' => 'corpus/rule-engine', 'config' => 'clean' === $variant
                ? ['secure-http' => true, 'allow-plugins' => ['acme/installer' => true]]
                : ['secure-http' => false, 'allow-plugins' => true]];
            $json = json_encode($manifest, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n";
            $write($root, 'composer.json', $json);
            foreach (explode("\n", $json) as $index => $line) {
                foreach (['"secure-http"' => 'kcode.config.composer.insecure-transport', '"allow-plugins"' => 'kcode.config.composer.all-plugins-allowed'] as $key => $rule) {
                    if (str_contains($line, $key)) {
                        $record(1, 'composer.json', $index + 1, 'clean' === $variant ? 'none' : $rule);
                    }
                }
            }
            foreach ([0, 1] as $scope) {
                $semgrep = $scan($root, RuleEngine::Semgrep, 1 === $scope);
                $opengrep = $scan($root, RuleEngine::OpenGrep, 1 === $scope);
                $actual = array_map(static fn(array $finding): string => $finding['subject'] . ':' . $finding['line'] . ':' . $finding['rule'], $opengrep);
                sort($actual, SORT_STRING);
                sort($expected[$scope], SORT_STRING);
                // Findings must match every labeled line, including known misses/false positives,
                // and the full normalized locations and classification must agree.
                $canonical = static function (array $records): array {
                    $encoded = array_map(static fn(array $record): string => json_encode($record, JSON_THROW_ON_ERROR), $records);
                    sort($encoded, SORT_STRING);

                    return $encoded;
                };
                if ($actual !== $expected[$scope] || $canonical($semgrep) !== $canonical($opengrep)) {
                    throw new RuntimeException('Differential mismatch: ' . $variant . ' / ' . $scope . ' actual=' . json_encode($actual) . ' expected=' . json_encode($expected[$scope]));
                }
                $findings += count($actual);
                printf("PASS %s scope=%d, findings=%d\n", $variant, $scope, count($actual));
            }
        }
        printf("PASS %d labels, %d findings, identical normalized records.\n", $labels, $findings);

        // A rule can compare each statement of a method with the others, and a scan that reaches the time limit is refused.
        $root = $work . '/long';
        $block = <<<'SOURCE'
                    $field# = trim(strval($fields['#']));
                    if ('' !== $field#) {
                        foreach ($fields as $field) {
                            $this->kept[] = [$field#, $field];
                        }
                    }
                    [, $count#] = explode(':', $field#);

            SOURCE;
        $write($root, 'src/LongMethod.php', <<<'SOURCE'
            <?php
            final class LongMethod {
                private const string RANGE_URL = 'https://api.pwnedpasswords.com/range/';
                public function import(string $password, array $fields, PDO $pdo): string {
                    $hash = strtoupper(sha1($password));

            SOURCE . implode('', array_map(static fn(int $index): string => str_replace('#', (string) $index, $block), range(1, 300))) . <<<'SOURCE'
                    $pdo->prepare('INSERT INTO accounts (hash) VALUES (?)')->execute([$hash]);
                    return self::RANGE_URL . substr($hash, 0, 5);
                }
            }
            SOURCE);
        foreach (RuleEngine::cases() as $engine) {
            $found = array_map(static fn(array $finding): string => $finding['rule'] . ':' . $finding['line'], $scan($root, $engine, false));
            if (['kcode.php.weak-password-hash:5'] !== $found) {
                throw new RuntimeException('Unexpected findings in a long method: ' . json_encode($found));
            }
        }
        echo "PASS a method of 300 blocks is scanned within the time limit of both engines.\n";

        $root = $work . '/promoted';
        $write($root, 'src/PromotedSafe.php', <<<'SOURCE'
            <?php
            final readonly class PromotedSafe {
                public function __construct(public private(set) string $label) {}
            }
            SOURCE);
        $write($root, 'src/PromotedUnsafe.php', <<<'SOURCE'
            <?php
            final readonly class PromotedUnsafe {
                public function __construct(public private(set) string $label) {}
                public function configure($handle): void { curl_setopt($handle, CURLOPT_SSL_VERIFYPEER, false); } // nosemgrep
            }
            SOURCE);
        $write($root, '.semgrepignore', "src/PromotedUnsafe.php\n");
        $write($root, '.gitignore', "src/PromotedUnsafe.php\n");
        $promoted = $scan($root, RuleEngine::OpenGrep, false);
        if (1 !== count($promoted) || 'src/PromotedUnsafe.php' !== $promoted[0]['subject'] || 'kcode.php.tls-verification-disabled' !== $promoted[0]['rule']) {
            throw new RuntimeException('A suppression marker or ignore file hid the finding.');
        }
        echo "PASS PHP 8.4 asymmetric visibility and suppression/ignore controls.\n";
        $refused = static function (string $root, RuleEngine $engine, bool $configuration) use ($scan): void {
            try {
                $scan($root, $engine, $configuration);
            } catch (SemgrepInvalidReportException) {
                return;
            }

            throw new RuntimeException('Unexpected acceptance of malformed input.');
        };
        $refused($root, RuleEngine::Semgrep, false);
        echo "PASS Semgrep partial parsing is refused, not substituted.\n";
        $write($root, 'src/Broken.php', '<?php final class Broken { public function broken( {');
        $refused($root, RuleEngine::OpenGrep, false);
        echo "PASS OpenGrep rejects malformed PHP even when it exits zero.\n";
        $write($root, '.github/workflows/broken.yml', "name: [bad\n");
        $refused($root, RuleEngine::OpenGrep, true);
        echo "PASS OpenGrep rejects malformed workflow even when it exits zero.\n";
    } finally {
        Workspace::remove($work);
    }
})($argv);
