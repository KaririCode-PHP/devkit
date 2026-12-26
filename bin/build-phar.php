<?php

declare(strict_types=1);

/**
 * Manual PHAR builder for kcode — bypasses Box chdir() bug on PHP 8.4.
 *
 * The PHAR bundles the DevKit sources, the required official Contract
 * interfaces, and a minimal PSR-4 autoloader. Dev tools (phpunit,
 * phpstan, etc.) are NOT bundled — `kcode init` installs them dynamically
 * into .kcode/vendor/ of the target project via composer.
 */

$root = dirname(__DIR__);
$output = $root . '/build/kcode.phar';

if (file_exists($output)) {
    unlink($output);
}

@mkdir($root . '/build', 0o755, true);

$phar = new Phar($output, 0, 'kcode.phar');
$phar->startBuffering();

echo "📦 Building kcode.phar...\n";

// ── 1. Add src/ ────────────────────────────────────────────
$added = 0;
$srcDir = $root . '/src';
$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($srcDir, FilesystemIterator::SKIP_DOTS));
foreach ($it as $file) {
    if (! $file instanceof SplFileInfo || ! $file->isFile() || $file->getExtension() !== 'php') {
        continue;
    }
    $contents = file_get_contents($file->getPathname());
    if ($contents === false) {
        throw new RuntimeException('Cannot read source file: ' . $file->getPathname());
    }
    $phar['src/' . $it->getSubPathname()] = $contents;
    $added++;
}
echo "  + src/: $added PHP files\n";

// Bundle only the allowlisted quality resources, with no project-specific
// baselines or generated artifacts.
foreach (['complexity.php', 'secret-scan.php', 'sbom.php', 'config-providers.php', 'coverage-evidence.php', 'perf-audit.php', 'perf-profile.php'] as $script) {
    $relative = 'resources/quality/' . $script;
    $contents = file_get_contents($root . '/' . $relative);
    if ($contents === false) {
        throw new RuntimeException('Missing quality resource: ' . $relative);
    }
    $phar[$relative] = $contents;
}
echo "  + resources/quality/: 6 scripts\n";

// Rules the Semgrep providers hand to the external tool.
foreach (['semgrep-php.yaml', 'semgrep-config.yaml'] as $ruleset) {
    $relative = 'resources/security/' . $ruleset;
    $rules = file_get_contents($root . '/' . $relative);
    if ($rules === false) {
        throw new RuntimeException('Missing security resource: ' . $relative);
    }
    $phar[$relative] = $rules;
}
echo "  + resources/security/: 2 rulesets\n";

// Inert optional npm verifier resources. The protected owner host extracts
// and pins them independently; PHP startup never executes or installs Node.
$portalResources = [
    'dependency-driver.mjs', 'audit-evidence.mjs', 'inventory.mjs', 'scope.mjs', 'verify.mjs',
    'producer/package.json', 'producer/package-lock.json',
];
foreach ($portalResources as $resource) {
    $relative = 'resources/security/portal-npm/' . $resource;
    $contents = file_get_contents($root . '/' . $relative);
    if ($contents === false) {
        throw new RuntimeException('Missing portal verifier resource: ' . $relative);
    }
    $phar[$relative] = $contents;
}
echo "  + resources/security/portal-npm/: " . count($portalResources) . " optional verifier resources\n";


// The KaririCode Specification manifest that kcode checks against, and its pin.
foreach (['manifest.json', 'pin.json'] as $document) {
    $relative = 'resources/specification/' . $document;
    $contents = file_get_contents($root . '/' . $relative);
    if ($contents === false) {
        throw new RuntimeException('Missing specification resource: ' . $relative);
    }
    $phar[$relative] = $contents;
}
echo "  + resources/specification/: manifest and pin\n";

// The Agent Skill that kcode agent:skill prints.
$skill = file_get_contents($root . '/resources/agents/kcode/SKILL.md');
if ($skill === false) {
    throw new RuntimeException('Missing agent resource: resources/agents/kcode/SKILL.md');
}
$phar['resources/agents/kcode/SKILL.md'] = $skill;
echo "  + resources/agents/: 1 skill\n";

$evidenceFiles = glob($root . '/resources/evidence/*.py');
if ($evidenceFiles === false || $evidenceFiles === []) {
    throw new RuntimeException('Missing evidence resources.');
}
foreach ($evidenceFiles as $file) {
    $contents = file_get_contents($file);
    if ($contents === false) {
        throw new RuntimeException('Cannot read evidence resource: ' . $file);
    }
    $phar['resources/evidence/' . basename($file)] = $contents;
}
echo "  + resources/evidence/: " . count($evidenceFiles) . " scripts\n";

// Copy only the official interfaces used by this PHAR, plus their package license.
$contract = 'vendor/kariricode/contract/';
foreach (['LICENSE', 'src/Exception/ExceptionInterface.php', 'src/Exception/Configuration.php', 'src/Exception/Runtime.php', 'src/Exception/Protocol.php'] as $file) {
    $contents = @file_get_contents($root . '/' . $contract . $file);
    if ($contents === false) {
        throw new RuntimeException('Missing official Contract file: ' . $file . '. Run composer install first.');
    }
    $phar[$contract . $file] = $contents;
}

// ── 2. Minimal PSR-4 autoloader (no external Composer install needed) ─
$autoloader = <<<'PHP'
    <?php
    spl_autoload_register(static function (string $class): void {
        foreach (['KaririCode\\Devkit\\' => '../src/', 'KaririCode\\Contract\\' => 'kariricode/contract/src/'] as $prefix => $directory) {
            if (!str_starts_with($class, $prefix)) {
                continue;
            }
            $relative = substr($class, strlen($prefix));
            $file = __DIR__ . '/' . $directory . str_replace('\\', '/', $relative) . '.php';
            if (is_file($file)) {
                require $file;
            }
            return;
        }
    });
    PHP;
$phar['vendor/autoload.php'] = $autoloader;
echo "  + vendor/autoload.php: inline PSR-4 autoloader\n";


// ── 3. Add LICENSE ──────────────────────────────────────────
$license = file_get_contents($root . '/LICENSE');
if ($license === false) {
    throw new RuntimeException('Missing LICENSE.');
}
$phar['LICENSE'] = $license;
echo "  + LICENSE\n";

// ── 4. Set bin/kcode as the entry point (stub) ─────────────
$launcher = file_get_contents($root . '/bin/kcode');
if ($launcher === false) {
    throw new RuntimeException('Missing launcher: bin/kcode');
}
$phar['bin/kcode'] = $launcher;

$stub = <<<'STUB'
    #!/usr/bin/env php
    <?php
    /*
     * KaririCode Devkit — kcode
     *
     * Unified quality toolchain for KaririCode Framework.
     *
     * (c) Walmir Silva <walmir.silva@kariricode.org>
     *
     * For the full copyright and license information, please view
     * the LICENSE file that was distributed with this source code.
     */
    Phar::mapPhar('kcode.phar');
    require 'phar://kcode.phar/bin/kcode';
    __HALT_COMPILER();
    STUB;

$phar->setStub($stub);
echo "  + stub (bin/kcode entry point)\n";

// ── 5. Finalize ─────────────────────────────────────────────
$phar->stopBuffering();
$phar->compressFiles(Phar::GZ);
chmod($output, 0o755);

$bytes = filesize($output);
if ($bytes === false) {
    throw new RuntimeException('Cannot read the size of ' . $output);
}
$size = round($bytes / 1_048_576, 2);
echo "\n✅ Built: $output ($size MB)\n";
echo "   Files: " . count($phar) . "\n";
