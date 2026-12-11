<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Core;

use FilesystemIterator;

use const JSON_PRETTY_PRINT;
use const JSON_THROW_ON_ERROR;
use const JSON_UNESCAPED_SLASHES;

use KaririCode\Devkit\Core\Specification;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

/**
 * A specification manifest and its pin in a throw-away directory: the shape the specification repository
 * generates (tools/manifest.py), with whatever a test changes in it.
 */
final class SpecificationFixture
{
    /** @return array<string, mixed> */
    public static function manifest(): array
    {
        return [
            'schemaVersion' => '1.0',
            'repository' => 'https://github.com/KaririCode-PHP/specification',
            'generatedBy' => 'tools/manifest.py',
            'specifications' => [
                'arfa' => ['title' => 'ARFA: Adaptive Reactive Flow Architecture', 'version' => '1.3', 'status' => 'final'],
                'kariricode' => ['title' => 'KaririCode Specification', 'version' => '4.4.0', 'status' => 'release-candidate', 'arfa' => '1.3', 'documents' => []],
            ],
            'rules' => [
                'arfaLevels' => [['level' => 1, 'name' => 'Core'], ['level' => 2, 'name' => 'Reactive'], ['level' => 3, 'name' => 'Full']],
                'complexity' => [
                    'cyclomatic' => 10, 'cognitive' => 15, 'nesting' => 3, 'parameters' => 4, 'publicMethods' => 10,
                    'publicMethodsBlocking' => false, 'matchCountsOnce' => true, 'promotedReadonlyConstructorExempt' => true,
                ],
                'qualityGate' => [
                    'phpstan' => ['level' => 'max', 'baseline' => false],
                    'psalm' => ['errorLevel' => 1, 'baseline' => false],
                    'phpCsFixer' => ['ruleSet' => '@PER-CS3x0', 'acceptedAliases' => ['@PER-CS3.0']],
                    'phpunit' => ['failOnRisky' => true, 'failOnWarning' => true, 'failOnNotice' => true, 'failOnDeprecation' => true],
                ],
                'security' => ['exitStatus' => ['passed' => 0, 'failed' => 1, 'incomplete' => 2], 'asvsLevels' => [1, 2, 3]],
                'declarations' => ['composerKey' => 'extra.kariricode', 'required' => ['arfa.level', 'asvs.level'], 'recommended' => ['spec']],
                'performance' => [
                    'algorithmicCost' => [
                        'rules' => [
                            ['id' => 'KC-PERF-001', 'flags' => 'a search of a growing array', 'remedy' => 'keys tested with isset()'],
                            ['id' => 'KC-PERF-002', 'flags' => 'an array rebuilt by array_merge()', 'remedy' => 'one merge'],
                        ],
                        'proof' => [
                            'sizes' => ['n', '2n', '4n'], 'modes' => ['plain', 'opcache', 'jit'], 'php' => 'php -n',
                            'cycleCollector' => 'off', 'quadraticAtLeast' => 1.8, 'linearAtMost' => 1.2,
                        ],
                        'baseline' => ['key' => '<rule>:<file>:<line>:<occurrence>', 'setting' => 'performance.audit_baseline', 'onlyShrinks' => true],
                        'script' => 'perf-audit',
                        'command' => 'perf:audit',
                    ],
                    'instructionGate' => [
                        'counter' => '--tool=cachegrind --cache-sim=no',
                        'steadyPass' => ['run' => 'warmup + 2', 'less' => 'warmup + 1', 'warmup' => 1],
                        'modes' => ['plain', 'opcache', 'jit'],
                        'defaultModes' => ['opcache', 'jit'],
                        'uninstrumented' => true,
                        'benchmarks' => 'performance.benchmarks',
                        'tolerance' => ['default' => 0.01, 'max' => 0.5],
                        'undecidedPasses' => false,
                        'script' => 'perf-cachegrind',
                        'command' => 'perf:cachegrind',
                        'requiredWhen' => 'the component states a performance number (§17.4)',
                    ],
                ],
            ],
        ];
    }

    /**
     * Write the manifest, and a pin with its SHA-256 unless another is given, to the directory.
     *
     * @param array<array-key, mixed> $manifest
     */
    public static function write(string $directory, array $manifest, ?string $sha256 = null): string
    {
        if (! is_dir($directory)) {
            mkdir($directory, 0o700, true);
        }
        $bytes = json_encode($manifest, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n";
        file_put_contents($directory . '/manifest.json', $bytes);
        file_put_contents($directory . '/pin.json', json_encode([
            'schemaVersion' => 1,
            'repository' => 'KaririCode-PHP/specification',
            'revision' => str_repeat('ab', 20),
            'tag' => null,
            'manifestSha256' => $sha256 ?? hash('sha256', $bytes),
        ], JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT));

        return $directory;
    }

    /** @param array<array-key, mixed>|null $manifest */
    public static function load(string $directory, ?array $manifest = null): Specification
    {
        return Specification::load(self::write($directory, $manifest ?? self::manifest()));
    }

    public static function remove(string $directory): void
    {
        if (! is_dir($directory)) {
            return;
        }
        $entries = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($entries as $entry) {
            if ($entry instanceof SplFileInfo) {
                $entry->isDir() && ! $entry->isLink() ? rmdir($entry->getPathname()) : unlink($entry->getPathname());
            }
        }
        rmdir($directory);
    }
}
