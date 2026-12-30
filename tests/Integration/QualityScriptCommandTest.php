<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Integration;

use const JSON_PRETTY_PRINT;
use const JSON_THROW_ON_ERROR;

use KaririCode\Devkit\Command\QualityScript;
use KaririCode\Devkit\Command\QualityScriptCommand;
use KaririCode\Devkit\Core\BundledFiles;
use KaririCode\Devkit\Core\Specification;
use KaririCode\Devkit\Exception\QualityScriptWorkspaceException;
use KaririCode\Devkit\Tests\Integration\Support\KcodeTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;

#[CoversClass(QualityScriptCommand::class)]
#[CoversClass(QualityScript::class)]
#[CoversClass(BundledFiles::class)]
#[CoversClass(QualityScriptWorkspaceException::class)]
final class QualityScriptCommandTest extends KcodeTestCase
{
    #[Test]
    public function secretScanReportsEachStatusAsOneDocument(): void
    {
        foreach ([0, 1, 2] as $status) {
            $arguments = ['secret:scan', '--json'];
            if (1 === $status) {
                file_put_contents($this->projectRoot . '/planted.env', 'AWS_KEY=AKIA' . str_repeat('Z', 16));
            }
            if (2 === $status) {
                $arguments[] = '--invalid';
            }
            $result = $this->kcode($arguments);
            $this->assertSame($status, $result['exitCode']);
            $this->assertSame($status, json_decode($result['stdout'], true, 32, JSON_THROW_ON_ERROR)['exit_code']);
            $this->assertStringNotContainsString(str_repeat('Z', 16), $result['stdout']);
        }
    }

    #[Test]
    public function secretScanUsesTheProjectRootAndPropagatesFailures(): void
    {
        $result = $this->kcode(['secret:scan', '--self-test']);
        $this->assertSame(0, $result['exitCode'], $result['stdout'] . $result['stderr']);

        $result = $this->kcode(['secret:scan'], $this->projectRoot . '/src');
        $this->assertSame(0, $result['exitCode'], $result['stdout'] . $result['stderr']);

        $fixture = 'AKIA' . str_repeat('A', 16);
        file_put_contents($this->projectRoot . '/fixture.env', 'AWS_KEY=' . $fixture . "\n");
        $result = $this->kcode(['secret:scan'], $this->projectRoot . '/src');
        $this->assertSame(1, $result['exitCode']);
        $this->assertStringContainsString('fixture.env:1: AWS access key id', $result['stderr']);
        $this->assertStringNotContainsString($fixture, $result['stdout'] . $result['stderr']);
    }

    #[Test]
    public function secretScanOrdersFindingsAndEscapesDiagnosticPaths(): void
    {
        $fixture = 'AKIA' . str_repeat('B', 16);
        file_put_contents($this->projectRoot . '/z.env', $fixture);
        file_put_contents($this->projectRoot . "/a\nforged.env", $fixture);

        $result = $this->kcode(['secret:scan']);
        $this->assertSame(1, $result['exitCode']);
        $this->assertStringContainsString('a\\nforged.env:1: AWS access key id', $result['stderr']);
        $this->assertStringNotContainsString("a\nforged.env", $result['stderr']);
        $this->assertStringNotContainsString($fixture, $result['stderr']);
        $this->assertLessThan(
            strpos($result['stderr'], 'z.env:1: AWS access key id'),
            strpos($result['stderr'], 'a\\nforged.env:1: AWS access key id'),
        );
    }

    #[Test]
    public function secretScanDoesNotCompleteWithoutReadingEveryFile(): void
    {
        if (0 === posix_getuid()) {
            $this->markTestSkipped('The superuser reads every file.');
        }
        mkdir($this->projectRoot . '/config', 0o700);
        file_put_contents($this->projectRoot . '/config/hidden.env', 'KEY=1');
        foreach (['/config/hidden.env' => 'Cannot read scan candidate: ', '/config' => 'Failed to open directory: '] as $path => $reason) {
            chmod($this->projectRoot . $path, 0o000);
            $result = $this->kcode(['secret:scan']);
            chmod($this->projectRoot . $path, 0o700);

            $this->assertSame(2, $result['exitCode'], $result['stderr']);
            $this->assertStringStartsWith('secret-scan: the scan did not complete. ', $result['stderr']);
            $this->assertStringContainsString($reason, $result['stderr']);
            $this->assertSame('', $result['stdout']);
        }
    }

    /** kcode refuses such a directory before it, so the script runs by itself here. */
    #[Test]
    public function theSecretScanSelfTestNeedsADirectoryItCanWrite(): void
    {
        $missing = \dirname($this->projectRoot) . '/missing';
        $process = proc_open(['php', '-d', 'sys_temp_dir=' . $missing, \dirname(__DIR__, 2) . '/resources/quality/secret-scan.php', '--self-test'], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $this->projectRoot);
        $this->assertIsResource($process);

        $this->assertSame('', stream_get_contents($pipes[1]));
        $this->assertSame("secret-scan: the scan did not complete. Cannot write to {$missing}\n", stream_get_contents($pipes[2]));
        array_map(fclose(...), $pipes);
        $this->assertSame(2, proc_close($process));
    }

    #[Test]
    public function secretScanTellsAHostAndAPortBeforeTheAtSignFromACredential(): void
    {
        // URL-confusion test vectors: what precedes the @ is a host and a port, not a user and a password.
        file_put_contents($this->projectRoot . '/vectors.txt', "http://127.0.0.1:8080@example.com/\nhttp://localhost:8000@example.com/\nhttp://[::1]:8080@example.com/\n");
        $result = $this->kcode(['secret:scan']);
        $this->assertSame(0, $result['exitCode'], $result['stdout'] . $result['stderr']);

        // Built here so that this file holds no URL with a credential in it.
        $credentials = array_map(
            static fn(string $userinfo): string => 'https://' . $userinfo . "@example.com/\n",
            ['admin:12345', '127.0.0.1:secret', '127.0.0.1:123456', 'localhost:hunter2'],
        );
        file_put_contents($this->projectRoot . '/credentials.txt', implode('', $credentials));
        $result = $this->kcode(['secret:scan']);

        $this->assertSame(1, $result['exitCode']);
        $this->assertSame(
            "credentials.txt:1: credential in a URL\ncredentials.txt:2: credential in a URL\ncredentials.txt:3: credential in a URL\ncredentials.txt:4: credential in a URL\n",
            $result['stderr'],
        );
    }

    #[Test]
    #[DataProvider('psqlPasswordCases')]
    #[Group('fail-closed')]
    public function secretScanDistinguishesPsqlBindingsWithoutHidingCredentials(
        string $extension,
        string $contents,
        string $findings,
    ): void {
        $filename = 'probe.' . $extension;
        file_put_contents($this->projectRoot . '/' . $filename, $contents);

        $result = $this->kcode(['secret:scan']);

        $this->assertSame($findings === '' ? 0 : 1, $result['exitCode'], $result['stdout'] . $result['stderr']);
        $this->assertSame(str_replace('FILE', $filename, $findings), $result['stderr']);
        $this->assertStringNotContainsString('synthetic-test-value', $result['stdout'] . $result['stderr']);
    }

    /** @return iterable<string, array{string, string, string}> */
    public static function psqlPasswordCases(): iterable
    {
        // Generate all credential-shaped controls at runtime (Spec §23.5).
        $marker = "\\set ON_ERROR_STOP on\n";
        $role = 'CREATE ROLE app LOGIN NOSUPERUSER NOCREATEDB NOCREATEROLE NOINHERIT NOBYPASSRLS ';
        $keyword = 'PASSWORD';
        $variable = 'app_password';
        $binding = $keyword . " :'{$variable}';\n";
        $fixture = $marker . "-- application boundary\n" . $role . $binding;
        $literal = "'synthetic-test-value'";
        $finding = "FILE:2: hard-coded secret\n";

        yield 'historical psql fixture' => ['sql', $fixture, ''];
        yield 'CRLF' => ['SQL', str_replace("\n", "\r\n", $fixture), ''];
        yield 'no final newline' => ['sql', rtrim($fixture), ''];
        yield 'another language' => ['yaml', $fixture, "FILE:3: hard-coded secret\n"];
        yield 'no psql marker' => ['sql', $role . $binding, "FILE:1: hard-coded secret\n"];
        yield 'invalid psql marker' => ['sql', str_replace('ON_ERROR_STOP', 'NOT_A_MARKER', $marker) . $role . $binding, $finding];
        yield 'SQL before binding' => ['sql', $marker . "SELECT 1;\n" . $role . $binding, "FILE:3: hard-coded secret\n"];
        yield 'unknown lexical state' => ['sql', $marker . "DO $$\n" . $role . $binding . '$$;', "FILE:3: hard-coded secret\n"];
        yield 'same-line additional statement' => ['sql', $marker . $role . rtrim($binding) . ' ' . $keyword . ' = ' . $literal, $finding . $finding];
        yield 'second role binding not classified' => ['sql', $fixture . $role . str_replace($variable, 'other_password', $binding), "FILE:4: hard-coded secret\n"];
        yield 'unknown option' => ['sql', $marker . $role . 'UNKNOWN ' . $binding, $finding];
        yield 'whitespace after colon' => ['sql', $marker . $role . str_replace(":'", ": '", $binding), $finding];
        yield 'identifier not SQL literal' => ['sql', $marker . $role . str_replace("'", '"', $binding), $finding];
        yield 'invalid variable name' => ['sql', $marker . $role . str_replace('_', '-', $binding), $finding];
        yield 'local assignment' => ['sql', $marker . "\\set {$variable} {$literal}\n" . $role . $binding, "FILE:3: hard-coded secret\n"];
        yield 'later reference remains ambiguous' => ['sql', $fixture . "-- {$variable}\n", "FILE:3: hard-coded secret\n"];
        yield 'generic assignment still detected' => ['sql', $fixture . $keyword . ' = ' . $literal, "FILE:4: hard-coded secret\n"];
        yield 'SQL literal still detected' => ['sql', $fixture . $role . $keyword . ' ' . $literal, "FILE:4: hard-coded SQL password\n"];
        yield 'SQL literal alone' => ['sql', $role . $keyword . ' ' . $literal, "FILE:1: hard-coded SQL password\n"];
        yield 'SQL escape literal' => ['sql', $role . $keyword . ' E' . $literal, "FILE:1: hard-coded SQL password\n"];
        yield 'SQL Unicode literal' => ['sql', $role . $keyword . ' U&' . $literal, "FILE:1: hard-coded SQL password\n"];
        yield 'SQL dollar quoted literal' => ['sql', $role . $keyword . ' $tag$' . trim($literal, "'") . '$tag$', "FILE:1: hard-coded SQL password\n"];
        yield 'SQL short literal' => ['sql', $role . $keyword . " 'x'", "FILE:1: hard-coded SQL password\n"];
        yield 'SQL password disabled' => ['sql', $role . $keyword . ' NULL;', ''];
        yield 'SQL empty literal' => ['sql', $role . $keyword . " '';", ''];
        yield 'SQL empty dollar quoted literal' => ['sql', $role . $keyword . ' $tag$$tag$;', ''];
        yield 'SQL apostrophe literal' => ['sql', $role . $keyword . " '''';", "FILE:1: hard-coded SQL password\n"];
        $signature = 'AKIA' . str_repeat('Z', 16);
        yield 'other rule on interpolation name' => ['sql', str_replace($variable, $signature, $fixture), "FILE:3: AWS access key id\n"];
    }

    #[Test]
    public function sbomPreservesRuntimeScopeAndDeduplicatesTheSamePackageVersion(): void
    {
        $runtime = ['name' => 'vendor/library', 'version' => 'v1.0.0', 'license' => ['MIT']];
        $tool = ['name' => 'vendor/tool', 'version' => '2.0.0'];
        mkdir($this->projectRoot . '/.kcode', 0o700);
        file_put_contents($this->projectRoot . '/composer.lock', json_encode(
            ['packages' => [$runtime], 'packages-dev' => [$tool]],
            JSON_THROW_ON_ERROR,
        ));
        file_put_contents($this->projectRoot . '/.kcode/composer.lock', json_encode(
            ['packages' => [$runtime, $tool], 'packages-dev' => []],
            JSON_THROW_ON_ERROR,
        ));

        $result = $this->kcode(['sbom', 'report.json']);
        $this->assertSame(0, $result['exitCode'], $result['stdout'] . $result['stderr']);
        $document = json_decode((string) file_get_contents($this->projectRoot . '/report.json'), true, 512, JSON_THROW_ON_ERROR);
        $this->assertIsArray($document);
        $this->assertSame('1.5', $document['specVersion']);
        $components = $document['components'];
        $this->assertIsArray($components);
        $this->assertCount(2, $components);
        $this->assertSame(['required', 'excluded'], array_column($components, 'scope'));
        $this->assertSame(['pkg:composer/vendor/library@1.0.0', 'pkg:composer/vendor/tool@2.0.0'], array_column($components, 'bom-ref'));
        // The package ships with the project and is also a tool; the tool is a development package and a tool.
        $this->assertSame(
            [
                ['kariricode:devkit:scope=runtime', 'kariricode:devkit:scope=toolchain'],
                ['kariricode:devkit:scope=development', 'kariricode:devkit:scope=toolchain', 'cdx:composer:package:isDevRequirement=true'],
            ],
            array_map($this->properties(...), $components),
        );
        // A toolchain lock without its manifest does not say which tools the project asks for.
        $this->assertSame([['name' => 'kariricode:devkit:toolchain', 'value' => 'inventoried-without-manifest']], $this->metadata($document)['properties']);
        $this->assertSame([['aggregate' => 'incomplete', 'dependencies' => ['pkg:composer/kariricode/demo@dev-main']]], $document['compositions']);
        $this->assertStringContainsString('2 component(s) (1 runtime, 1 development, 2 toolchain), 0 dependency edge(s), 0 unresolved requirement(s)', $result['stdout']);
        $this->assertStringEndsWith(", toolchain inventoried without manifest\n", $result['stdout']);
    }

    #[Test]
    public function sbomDescribesTheGraphScopesAndIdentityOfTheReferenceProject(): void
    {
        $this->installReferenceProject();

        $result = $this->kcode(['sbom', 'report.json'], environment: ['COMPOSER_ROOT_VERSION' => 'v2.0.0']);

        $this->assertSame(0, $result['exitCode'], $result['stdout'] . $result['stderr']);
        $this->assertSame(
            "report.json: fixture/shop 2.0.0, 10 component(s) (6 runtime, 2 development, 3 toolchain), 12 dependency edge(s), 1 unresolved requirement(s)\n",
            $result['stdout'],
        );
        $document = $this->sbom();
        $shop = 'pkg:composer/fixture/shop@2.0.0';
        $http = 'pkg:composer/fixture/http@2.1.0';
        $uri = 'pkg:composer/fixture/uri@1.4.2';
        $logger = 'pkg:composer/fixture/logger@1.0.0';
        $branch = 'pkg:composer/fixture/branch@dev-feature%2Flogin';
        $closed = 'pkg:composer/fixture/closed@3.0.0';
        $legacy = 'pkg:composer/fixture/legacy@1.0.0';
        $testKit = 'pkg:composer/fixture/test-kit@1.2.0';
        $assert = 'pkg:composer/fixture/assert@1.0.1';
        $analyser = 'pkg:composer/fixture/analyser@1.0.0';
        $toolUri = 'pkg:composer/fixture/uri@2.0.0';

        // Platform requirements are no components; a replaced name and a provided one lead to the package behind them.
        $this->assertSame(
            [
                ['ref' => $shop, 'dependsOn' => [$analyser, $assert, $http, $logger, $testKit]],
                ['ref' => $http, 'dependsOn' => [$branch, $legacy, $uri]],
                ['ref' => $uri, 'dependsOn' => []],
                ['ref' => $logger, 'dependsOn' => [$closed]],
                ['ref' => $branch, 'dependsOn' => []],
                ['ref' => $closed, 'dependsOn' => []],
                ['ref' => $legacy, 'dependsOn' => []],
                ['ref' => $testKit, 'dependsOn' => [$assert, $uri]],
                ['ref' => $assert, 'dependsOn' => []],
                ['ref' => $analyser, 'dependsOn' => [$toolUri]],
                ['ref' => $toolUri, 'dependsOn' => []],
            ],
            $document['dependencies'],
        );
        // The requirement no locked package satisfies is named, and its component is declared incomplete.
        $this->assertSame([['aggregate' => 'incomplete', 'dependencies' => [$logger]]], $document['compositions']);

        $components = $document['components'];
        $this->assertIsArray($components);
        $this->assertSame([$http, $uri, $logger, $branch, $closed, $legacy, $testKit, $assert, $analyser, $toolUri], array_column($components, 'bom-ref'));
        $this->assertSame(array_column($components, 'bom-ref'), array_column($components, 'purl'));
        $this->assertSame(
            ['required', 'required', 'required', 'required', 'required', 'required', 'excluded', 'excluded', 'excluded', 'excluded'],
            array_column($components, 'scope'),
        );
        $this->assertSame(
            ['2.1.0', '1.4.2', '1.0.0', 'dev-feature/login', '3.0.0', '1.0.0', '1.2.0', '1.0.1', '1.0.0', '2.0.0'],
            array_column($components, 'version'),
        );
        // The lock spells this package "Fixture/Legacy"; only the package URL is lowercase.
        $this->assertSame(['group' => 'Fixture', 'name' => 'Legacy'], array_intersect_key((array) $components[5], ['group' => true, 'name' => true]));

        $reference = static fn(string $commit): array => ['cdx:composer:package:sourceReference=' . $commit, 'cdx:composer:package:distReference=' . $commit];
        $this->assertSame(
            [
                ['kariricode:devkit:scope=runtime', ...$reference('c511c0ead877e1081a5af33d9ff94eb0366892ab')],
                ['kariricode:devkit:scope=runtime', ...$reference('b54916c6eb143ef8d7fb154a22c59122ef81bdcc')],
                ['kariricode:devkit:scope=runtime', 'kariricode:devkit:unresolvedRequirement=fixture/missing', ...$reference('e0f26b34faf13d76fd6cd8fc0ddb0363aec0c683')],
                ['kariricode:devkit:scope=runtime', ...$reference('0c4e38d49e5b953a98e41cfa81de6950306ad777')],
                ['kariricode:devkit:scope=runtime', ...$reference('4cda9797c9a35636f1092b6feb9314cd2980250c')],
                ['kariricode:devkit:scope=runtime', ...$reference('5fedf277523560c87d66650b2f0f4ecc6aa415b3')],
                ['kariricode:devkit:scope=development', 'cdx:composer:package:isDevRequirement=true', ...$reference('942526d74c1a5a51c4260b6c0cccdfddb61e469f')],
                ['kariricode:devkit:scope=development', 'kariricode:devkit:scope=toolchain', 'cdx:composer:package:isDevRequirement=true', ...$reference('50e1ecad3a1c2489582d17a8525e1a65484cd590')],
                ['kariricode:devkit:scope=toolchain', ...$reference('d076d801d6224bd3d9b7fd158f93d7694508e7f9')],
                ['kariricode:devkit:scope=toolchain', ...$reference('9f67739b25d307b559921e835888d9560e879ee3')],
            ],
            array_map($this->properties(...), $components),
        );

        // A listed SPDX identifier is an id in the schema's spelling; any other declared license is a name; none is none.
        $this->assertSame(
            [
                [['license' => ['id' => 'MIT']]],
                [['license' => ['id' => 'MIT']], ['license' => ['id' => 'Apache-2.0']]],
                [['license' => ['id' => 'BSD-3-Clause']]],
                null,
                [['license' => ['name' => 'proprietary']]],
                [['license' => ['id' => 'MIT']]],
                [['license' => ['id' => 'MIT']]],
                [['license' => ['id' => 'GPL-3.0-or-later']]],
                [['license' => ['id' => 'MIT']]],
                [['license' => ['id' => 'MIT']]],
            ],
            array_map(static fn(mixed $component): mixed => \is_array($component) ? $component['licenses'] ?? null : false, $components),
        );
        $this->assertSame(
            [[['alg' => 'SHA-1', 'content' => str_repeat('ab', 20)]], null, null, null, null, null, null, null, null, null],
            array_map(static fn(mixed $component): mixed => \is_array($component) ? $component['hashes'] ?? null : false, $components),
        );

        $metadata = $this->metadata($document);
        $this->assertSame(
            ['type' => 'library', 'bom-ref' => $shop, 'group' => 'fixture', 'name' => 'shop', 'version' => '2.0.0', 'purl' => $shop, 'licenses' => [['license' => ['name' => 'proprietary']]]],
            $metadata['component'],
        );
        $this->assertSame([['name' => 'kariricode:devkit:toolchain', 'value' => 'inventoried']], $metadata['properties']);
    }

    #[Test]
    public function sbomSaysWhenTheToolchainIsNotInventoried(): void
    {
        $this->installReferenceProject(toolchain: false);

        $result = $this->kcode(['sbom', 'report.json'], environment: ['COMPOSER_ROOT_VERSION' => '']);

        $this->assertSame(0, $result['exitCode'], $result['stdout'] . $result['stderr']);
        $this->assertStringEndsWith("8 component(s) (6 runtime, 2 development, 0 toolchain), 9 dependency edge(s), 1 unresolved requirement(s), toolchain not inventoried\n", $result['stdout']);
        $document = $this->sbom();
        $this->assertSame([['name' => 'kariricode:devkit:toolchain', 'value' => 'not-inventoried']], $this->metadata($document)['properties']);
        // The project's own list is incomplete as well: the tools it is built with are unknown.
        $this->assertSame(
            [['aggregate' => 'incomplete', 'dependencies' => ['pkg:composer/fixture/logger@1.0.0', 'pkg:composer/fixture/shop@dev-main']]],
            $document['compositions'],
        );
    }

    #[Test]
    public function sbomTakesZeroForAVersion(): void
    {
        $this->installReferenceProject();

        $result = $this->kcode(['sbom', 'report.json'], environment: ['COMPOSER_ROOT_VERSION' => '0']);

        $this->assertSame(0, $result['exitCode'], $result['stdout'] . $result['stderr']);
        $this->assertStringStartsWith('report.json: fixture/shop 0, ', $result['stdout']);
        $this->assertSame('pkg:composer/fixture/shop@0', $this->sbom()['dependencies'][0]['ref'] ?? null);
    }

    #[Test]
    public function sbomLinksARequirementTheProjectItselfSatisfiesAndNamesWhatNothingSatisfies(): void
    {
        $this->writeComposerJson([
            'name' => 'Vendor/Suite',
            'license' => ['MIT', 'not a license identifier'],
            'require' => ['vendor/plugin' => '^1.0', 'vendor/absent' => '^1.0', 'php' => '^8.4', 'ext-json' => '*', 'lib-curl' => '*', 'composer-runtime-api' => '^2.2'],
            'replace' => ['vendor/core' => 'self.version'],
            'provide' => ['vendor/contract-implementation' => '1.0'],
        ]);
        mkdir($this->projectRoot . '/.kcode', 0o700);
        file_put_contents($this->projectRoot . '/composer.lock', json_encode(['packages' => [
            ['name' => 'vendor/plugin', 'version' => '1.0.0', 'require' => ['vendor/suite' => '*', 'vendor/core' => '*', 'vendor/contract-implementation' => '^1.0', 'vendor/plugin' => '*']],
        ]], JSON_THROW_ON_ERROR));
        file_put_contents($this->projectRoot . '/.kcode/composer.json', '{"require":{"vendor/tool":"^1.0"}}');
        file_put_contents($this->projectRoot . '/.kcode/composer.lock', '{"packages":[],"packages-dev":[]}');

        $result = $this->kcode(['sbom', 'report.json'], environment: ['COMPOSER_ROOT_VERSION' => '1.2.3']);

        $this->assertSame(0, $result['exitCode'], $result['stdout'] . $result['stderr']);
        $document = $this->sbom();
        $suite = 'pkg:composer/vendor/suite@1.2.3';
        $plugin = 'pkg:composer/vendor/plugin@1.0.0';
        $this->assertSame([['ref' => $suite, 'dependsOn' => [$plugin]], ['ref' => $plugin, 'dependsOn' => [$suite]]], $document['dependencies']);
        $this->assertSame([['aggregate' => 'incomplete', 'dependencies' => [$suite]]], $document['compositions']);
        $this->assertSame(
            [
                'type' => 'library', 'bom-ref' => $suite, 'group' => 'Vendor', 'name' => 'Suite', 'version' => '1.2.3', 'purl' => $suite,
                'licenses' => [['license' => ['id' => 'MIT']], ['license' => ['name' => 'not a license identifier']]],
                'properties' => [
                    ['name' => 'kariricode:devkit:unresolvedRequirement', 'value' => 'vendor/absent'],
                    ['name' => 'kariricode:devkit:unresolvedRequirement', 'value' => 'vendor/tool'],
                ],
            ],
            $this->metadata($document)['component'],
        );
        $this->assertStringContainsString('2 dependency edge(s), 2 unresolved requirement(s)', $result['stdout']);
    }

    #[Test]
    public function sbomNamesAProjectWithoutAPackageNameAfterItsDirectory(): void
    {
        // Without a name the project still answers for what it replaces.
        $this->writeComposerJson(['require' => ['vendor/library' => '^1.0'], 'replace' => ['vendor/old' => '*']]);
        file_put_contents($this->projectRoot . '/composer.lock', '{"packages":[{"name":"vendor/library","version":"1.0.0","require":{"vendor/old":"*"}}],"packages-dev":[]}');

        $result = $this->kcode(['sbom', 'report.json'], environment: ['COMPOSER_ROOT_VERSION' => '']);

        $this->assertSame(0, $result['exitCode'], $result['stdout'] . $result['stderr']);
        $document = $this->sbom();
        $this->assertSame(['type' => 'library', 'bom-ref' => 'root', 'name' => 'project', 'version' => 'dev-main', 'licenses' => []], $this->metadata($document)['component']);
        $this->assertSame(
            [['ref' => 'root', 'dependsOn' => ['pkg:composer/vendor/library@1.0.0']], ['ref' => 'pkg:composer/vendor/library@1.0.0', 'dependsOn' => ['root']]],
            $document['dependencies'],
        );
        $this->assertSame(
            "report.json: project dev-main, 1 component(s) (1 runtime, 0 development, 0 toolchain), 2 dependency edge(s), 0 unresolved requirement(s), toolchain not inventoried\n",
            $result['stdout'],
        );
    }

    /** @param array<string, mixed> $package */
    #[Test]
    #[DataProvider('packagesWithoutIdentity')]
    public function sbomRefusesALockedPackageItCannotIdentify(array $package): void
    {
        file_put_contents($this->projectRoot . '/composer.lock', json_encode(['packages' => [$package], 'packages-dev' => []], JSON_THROW_ON_ERROR));

        $result = $this->kcode(['sbom', 'report.json']);

        $this->assertNotSame(0, $result['exitCode']);
        $this->assertSame([2, '', "sbom: A locked package has no usable name or version.\n"], [$result['exitCode'], $result['stdout'], $result['stderr']]);
        $this->assertFileDoesNotExist($this->projectRoot . '/report.json');
    }

    /** @return iterable<string, array{array<string, mixed>}> */
    public static function packagesWithoutIdentity(): iterable
    {
        yield 'no version' => [['name' => 'vendor/library']];
        yield 'empty version' => [['name' => 'vendor/library', 'version' => 'v']];
        yield 'no name' => [['version' => '1.0.0']];
        yield 'name without a vendor' => [['name' => 'library', 'version' => '1.0.0']];
        yield 'name that would forge a package URL' => [['name' => 'vendor/library@9.9.9?x=', 'version' => '1.0.0']];
        yield 'name that is not text' => [['name' => ['vendor/library'], 'version' => '1.0.0']];
    }

    /**
     * @param string               $place     What holds the section, with <root> for the directory of the project
     * @param array<string, mixed> $lock      What the project lock holds besides no package
     * @param array<string, mixed> $manifest  What composer.json holds besides the name
     * @param array<string, mixed> $toolchain What the toolchain lock holds
     */
    #[Test]
    #[DataProvider('unusableSections')]
    public function sbomRefusesASectionThatIsNeitherAnObjectNorAList(string $name, string $place, array $lock, array $manifest = [], array $toolchain = []): void
    {
        $write = fn(string $file, array $document): int|false => file_put_contents($this->projectRoot . $file, json_encode($document, JSON_THROW_ON_ERROR));
        mkdir($this->projectRoot . '/.kcode', 0o700);
        $write('/composer.json', ['name' => 'fixture/shop', ...$manifest]);
        $write('/composer.lock', ['packages' => [], 'packages-dev' => [], ...$lock]);
        $write('/.kcode/composer.lock', $toolchain);

        $this->assertRefusal("sbom: \"{$name}\" of " . str_replace('<root>', $this->projectRoot, $place) . " is neither an object nor a list.\n", ['sbom', 'report.json']);
        $this->assertFileDoesNotExist($this->projectRoot . '/report.json');
    }

    /** @return iterable<string, array{0: string, 1: string, 2: array<string, mixed>, 3?: array<string, mixed>, 4?: array<string, mixed>}> */
    public static function unusableSections(): iterable
    {
        $package = ['name' => 'vendor/library', 'version' => '1.0.0'];
        $locked = 'the package "vendor/library" in <root>/composer.lock';

        yield 'packages of the project' => ['packages', '<root>/composer.lock', ['packages' => 'vendor/library']];
        yield 'development packages of the project' => ['packages-dev', '<root>/composer.lock', ['packages-dev' => false]];
        yield 'packages of the toolchain' => ['packages', '<root>/.kcode/composer.lock', [], [], ['packages' => 1]];
        yield 'development packages of the toolchain' => ['packages-dev', '<root>/.kcode/composer.lock', [], [], ['packages-dev' => 'vendor/tool']];
        yield 'requirements of the project' => ['require', '<root>/composer.json', [], ['require' => 'vendor/library']];
        yield 'development requirements of the project' => ['require-dev', '<root>/composer.json', [], ['require-dev' => true]];
        yield 'what the project replaces' => ['replace', '<root>/composer.json', [], ['replace' => 'vendor/library']];
        yield 'what the project provides' => ['provide', '<root>/composer.json', [], ['provide' => 1.5]];
        yield 'requirements of a package' => ['require', $locked, ['packages' => [[...$package, 'require' => 'php']]]];
        yield 'what a development package replaces' => ['replace', $locked, ['packages-dev' => [[...$package, 'replace' => 'vendor/old']]]];
        // Composer writes none of these, and refuses a null in a manifest.
        yield 'null for the packages' => ['packages', '<root>/composer.lock', ['packages' => null]];
        yield 'null for the requirements of the project' => ['require', '<root>/composer.json', [], ['require' => null]];
        yield 'null for what a package provides' => ['provide', $locked, ['packages' => [[...$package, 'provide' => null]]]];
    }

    #[Test]
    public function sbomReadsALockThatDoesNotKnowItsDevelopmentPackages(): void
    {
        file_put_contents($this->projectRoot . '/composer.json', '{"name": "fixture/shop", "require-dev": {"vendor/tool": "^1.0"}}');
        $results = [];
        // Composer writes null there when it resolved no development packages, and reads it as absent.
        foreach (['{"packages": [], "packages-dev": null}', '{"packages": []}'] as $lock) {
            file_put_contents($this->projectRoot . '/composer.lock', $lock);
            $result = $this->kcode(['sbom', 'report.json']);
            $results[] = [$result['exitCode'], $result['stdout'], $result['stderr']];
        }

        $this->assertSame([0, ''], [$results[0][0], $results[0][2]]);
        $this->assertStringContainsString(' 1 unresolved requirement(s)', $results[0][1]);
        $this->assertSame($results[1], $results[0]);
    }

    #[Test]
    public function sbomDoesNotTakeAToolchainItCannotSeeForAbsent(): void
    {
        if (0 === posix_getuid()) {
            $this->markTestSkipped('The superuser searches every directory.');
        }
        file_put_contents($this->projectRoot . '/composer.lock', '{"packages":[],"packages-dev":[]}');
        mkdir($this->projectRoot . '/.kcode', 0o000);
        $this->assertRefusal("sbom: {$this->projectRoot}/.kcode/composer.lock cannot be read.\n", ['sbom', 'report.json']);
        chmod($this->projectRoot . '/.kcode', 0o700);

        $this->assertFileDoesNotExist($this->projectRoot . '/report.json');
    }

    /**
     * What a reader such as `head` leaves in the pipe is not an error.
     *
     * @param list<string> $arguments
     */
    #[Test]
    #[TestWith([['secret:scan']])]
    #[TestWith([['sbom', 'report.json']])]
    #[TestWith([['config:providers']])]
    #[TestWith([['complexity']])]
    public function aCheckWhoseReaderIsGoneKeepsItsStatusAndHasNothingToSay(array $arguments): void
    {
        mkdir($this->projectRoot . '/vendor');
        file_put_contents($this->projectRoot . '/vendor/autoload.php', '<?php');
        file_put_contents($this->projectRoot . '/composer.lock', '{"packages":[],"packages-dev":[]}');
        $this->writeBranchyClass(1);
        $result = $this->kcode($arguments, environment: [...$this->useTheDevelopmentAutoloader(), ...$this->withNoticesOnStandardError()], isRead: false);

        $this->assertSame([0, ''], [$result['exitCode'], $result['stderr']]);
    }

    #[Test]
    public function missingInputOrUnwritableDestinationFailsClosed(): void
    {
        $lock = $this->projectRoot . '/composer.lock';
        $this->assertRefusal("sbom: {$lock} cannot be read; run composer install first.\n", ['sbom']);
        foreach (['{', '"packages"'] as $noObject) {
            file_put_contents($lock, $noObject);
            $this->assertRefusal("sbom: {$lock} is not a JSON object.\n", ['sbom']);
        }
        file_put_contents($lock, '{"packages":[],"packages-dev":[]}');
        $this->assertRefusal("sbom: Cannot write SBOM: missing/report.json\n", ['sbom', 'missing/report.json']);
    }

    #[Test]
    public function dockerUsesAMaterializedScriptInTheMountedProject(): void
    {
        $this->markContainerRunning();
        $result = $this->kcode(['secret:scan', '--self-test', '--docker']);
        $this->assertSame(0, $result['exitCode'], $result['stdout'] . $result['stderr']);
        $this->assertStringContainsString($this->execOptions() . ' php ' . $this->projectRoot . '/.kcode/kcode-quality-', $this->dockerCalls());
        $this->assertSame([], glob($this->projectRoot . '/.kcode/kcode-quality-*'));
    }

    #[Test]
    public function aScriptRefusesArgumentsItDoesNotTakeAndWritesNothing(): void
    {
        file_put_contents($this->projectRoot . '/composer.lock', '{"packages":[],"packages-dev":[]}');
        $environment = $this->useTheDevelopmentAutoloader();
        $before = scandir($this->projectRoot);
        $refusals = [
            'Usage: kcode sbom [<output>]' => [['sbom', '-x'], ['sbom', '--output=report.json'], ['sbom', 'first.json', 'second.json']],
            'Usage: kcode secret:scan [--self-test]' => [['secret:scan', '--bogus'], ['secret:scan', '--self-test', 'extra']],
            'Usage: kcode complexity [<source-dir> [<baseline.json>]]' => [['complexity', '--strict'], ['complexity', 'src', 'baseline.json', 'extra']],
        ];

        foreach ($refusals as $usage => $invocations) {
            foreach ($invocations as $invocation) {
                $result = $this->kcode($invocation, environment: $environment);

                $this->assertSame(2, $result['exitCode'], implode(' ', $invocation) . ': ' . $result['stdout'] . $result['stderr']);
                $this->assertSame($usage . "\n", $result['stderr'], implode(' ', $invocation));
            }
        }

        $this->assertSame($before, scandir($this->projectRoot));
    }

    #[Test]
    public function complexityNamesAMissingSourceDirectory(): void
    {
        $result = $this->kcode(['complexity', 'source'], environment: $this->useTheDevelopmentAutoloader());

        $this->assertSame(2, $result['exitCode'], $result['stdout'] . $result['stderr']);
        $this->assertSame("complexity: the source directory source does not exist.\n", $result['stderr']);
    }

    #[Test]
    public function coverageEvidenceMapsEveryExecutableLineToTheTestsThatCoveredIt(): void
    {
        if (! \extension_loaded('pcov') && ! \extension_loaded('xdebug')) {
            $this->markTestSkipped('Writing a coverage report needs pcov or Xdebug.');
        }
        $environment = $this->useTheDevelopmentAutoloader();
        $this->writeCoverageReport();

        $result = $this->kcode(['coverage:evidence', 'coverage.php', '.', 'abc123', 'run-1', 'evidence.json'], environment: $environment);

        $this->assertSame(0, $result['exitCode'], $result['stdout'] . $result['stderr']);
        $evidence = json_decode((string) file_get_contents($this->projectRoot . '/evidence.json'), true, 512, JSON_THROW_ON_ERROR);
        $this->assertIsArray($evidence);
        $this->assertSame(['abc123', 'run-1'], [$evidence['revision'], $evidence['run_id']]);
        $this->assertIsArray($evidence['lines']);
        $this->assertSame(['src/Calculator.php', 'src/Sign.php'], array_keys($evidence['lines']));
        $calculator = $evidence['lines']['src/Calculator.php'];
        $this->assertIsArray($calculator);
        $this->assertSame([['class_name' => 'Demo\Tests\CalculatorTest', 'test' => 'testAdds']], $calculator['11']);
        // An executable line that no test covered: the public reports of php-code-coverage leave it out.
        $this->assertSame([], $calculator['16']);
        $this->assertArrayNotHasKey('9', $calculator);
        // The method of an enum, which the Clover and Cobertura reports leave out, and a data set, whose ID stays unresolved.
        $sign = $evidence['lines']['src/Sign.php'];
        $this->assertIsArray($sign);
        $this->assertSame([['class_name' => '@unresolved-coverage-id', 'test' => 'Demo\Tests\CalculatorTest::testSigns#0']], $sign['13']);
        $this->assertSame(['Demo\Tests\CalculatorTest::testSigns#0'], $evidence['unresolved_test_ids']);
    }

    #[Test]
    public function coverageEvidenceRefusesAnIncompleteInvocationAndASourceOutsideTheRepository(): void
    {
        $environment = $this->useTheDevelopmentAutoloader();
        $usage = $this->kcode(['coverage:evidence', 'coverage.php', '.'], environment: $environment);

        $this->assertSame(2, $usage['exitCode']);
        $this->assertSame("Usage: kcode coverage:evidence <coverage.php> <repository> <revision> <run_id> <output.json>\n", $usage['stderr']);
        $this->assertRefusal("Cannot read coverage report coverage.php; write it with kcode test --coverage-php coverage.php.\n", ['coverage:evidence', 'coverage.php', '.', 'abc123', 'run-1', 'evidence.json'], $environment);

        if (! \extension_loaded('pcov') && ! \extension_loaded('xdebug')) {
            return;
        }
        $this->writeCoverageReport();
        mkdir($this->projectRoot . '/other/src', 0o777, true);
        $outside = $this->kcode(['coverage:evidence', 'coverage.php', 'other', 'abc123', 'run-1', 'evidence.json'], environment: $environment);

        $this->assertNotSame(0, $outside['exitCode']);
        $this->assertStringContainsString('Coverage source outside repository src', $outside['stderr']);
        $this->assertFileDoesNotExist($this->projectRoot . '/evidence.json');
    }

    /** The report is loaded, not decoded, and the types of an internal API are no promise, so each line is checked. */
    #[Test]
    #[TestWith(['[7 => "covered"]'], 'no list of tests')]
    #[TestWith(['[7 => [1]]'], 'a test without a name')]
    #[TestWith(['[0 => []]'], 'a line that no file has')]
    public function coverageEvidenceRefusesALineItCannotRead(string $lines): void
    {
        $environment = $this->useTheDevelopmentAutoloader();
        touch($this->projectRoot . '/src/Calculator.php');
        file_put_contents($this->projectRoot . '/coverage.php', <<<PHP
            <?php

            use SebastianBergmann\CodeCoverage\{CodeCoverage, Filter};
            use SebastianBergmann\CodeCoverage\Data\{ProcessedCodeCoverageData, RawCodeCoverageData};
            use SebastianBergmann\CodeCoverage\Driver\Driver;

            \$data = new ProcessedCodeCoverageData();
            \$data->setLineCoverage([__DIR__ . '/src/Calculator.php' => {$lines}]);
            \$coverage = new CodeCoverage(new class extends Driver {
                public function nameAndVersion(): string
                {
                    return 'none';
                }

                public function start(): void {}

                public function stop(): RawCodeCoverageData
                {
                    return RawCodeCoverageData::fromXdebugWithoutPathCoverage([]);
                }
            }, new Filter());
            \$coverage->setData(\$data);

            return \$coverage;
            PHP);

        $result = $this->kcode(['coverage:evidence', 'coverage.php', '.', 'abc123', 'run-1', 'evidence.json'], environment: $environment);

        $this->assertSame([2, '', "Invalid coverage line\n"], [$result['exitCode'], $result['stdout'], $result['stderr']]);
        $this->assertFileDoesNotExist($this->projectRoot . '/evidence.json');
    }

    #[Test]
    public function complexityRejectsMissingAndStaleBaselines(): void
    {
        $environment = $this->useTheDevelopmentAutoloader();
        file_put_contents($this->projectRoot . '/src/Example.php', '<?php final class Example { public function ok(): void {} }');
        $result = $this->kcode(['complexity', 'src'], environment: $environment);
        $this->assertSame(0, $result['exitCode'], $result['stdout'] . $result['stderr']);

        $this->assertRefusal("complexity: Cannot read complexity baseline: missing.json\n", ['complexity', 'src', 'missing.json'], $environment);
        file_put_contents($this->projectRoot . '/baseline.json', '{"parameters":{"Example::ok":"obsolete"}}');
        $result = $this->kcode(['complexity', 'src', 'baseline.json'], environment: $environment);
        $this->assertSame(1, $result['exitCode']);
        $this->assertStringContainsString('baseline accepts a parameters breach that no longer exists', $result['stderr']);
    }

    /** @return iterable<string, array{string, string}> */
    public static function baselinesThatAcceptNothing(): iterable
    {
        yield 'no JSON' => ['{', 'Complexity baseline must be a JSON object: baseline.json'];
        yield 'no object' => ['"none"', 'Complexity baseline must be a JSON object: baseline.json'];
        yield 'an unknown metric' => ['{"lines":{}}', "Invalid complexity baseline metric 'lines' in baseline.json: a baseline accepts cyclomatic, nesting, parameters, each as an object."];
        yield 'a metric without entries' => ['{"nesting":3}', "Invalid complexity baseline metric 'nesting' in baseline.json: a baseline accepts cyclomatic, nesting, parameters, each as an object."];
        yield 'an entry without a reason' => ['{"nesting":{"Example::ok":" "}}', "Invalid complexity baseline entry 'Example::ok' of nesting in baseline.json: give the breach its reason."];
    }

    #[DataProvider('baselinesThatAcceptNothing')]
    #[Test]
    public function complexityNamesWhatIsWrongWithABaseline(string $baseline, string $refusal): void
    {
        file_put_contents($this->projectRoot . '/baseline.json', $baseline);

        $this->assertRefusal('complexity: ' . $refusal . "\n", ['complexity', 'src', 'baseline.json'], $this->useTheDevelopmentAutoloader());
    }

    #[Test]
    public function aScriptNamesTheToolThatIsNotInstalled(): void
    {
        mkdir($this->projectRoot . '/.kcode');
        $environment = ['KCODE_NO_PROVISION' => '1'];

        $this->assertRefusal("complexity: nikic/php-parser is not installed in .kcode/vendor; run kcode init first.\n", ['complexity'], $environment);
        $this->assertRefusal("PHPUnit is not installed in .kcode/vendor; run kcode init first.\n", ['coverage:evidence', 'coverage.php', '.', 'abc123', 'run-1', 'evidence.json'], $environment);
    }

    #[Test]
    public function complexityTakesItsBudgetsFromTheBundledSpecification(): void
    {
        $environment = $this->useTheDevelopmentAutoloader();
        $specification = Specification::bundled();
        $budget = $this->manifest()['rules']['complexity']['cyclomatic'];
        $this->assertIsInt($budget);

        // One decision over the budget: 1 + $budget.
        $this->writeBranchyClass($budget);
        $result = $this->kcode(['complexity', 'src'], environment: $environment);
        $this->assertSame(1, $result['exitCode'], $result['stdout'] . $result['stderr']);
        $this->assertStringContainsString(\sprintf("violation: Branchy::pick cyclomatic %d > %d\n", $budget + 1, $budget), $result['stderr']);

        $this->writeBranchyClass($budget - 1);
        $result = $this->kcode(['complexity', 'src'], environment: $environment);
        $this->assertSame(0, $result['exitCode'], $result['stdout'] . $result['stderr']);
        $this->assertSame(\sprintf("complexity: 1 methods within the §13 budgets of the Specification %s; 0 accepted breaches\n", $specification->version), $result['stdout']);
    }

    #[Test]
    public function complexityReportsTheCheckOutcomeAsJson(): void
    {
        $environment = $this->useTheDevelopmentAutoloader();
        $budget = $this->manifest()['rules']['complexity']['cyclomatic'];
        $this->assertIsInt($budget);
        $this->writeBranchyClass($budget - 1);
        $this->assertComplexityReport(['complexity', '--json'], $environment, 0, 'methods within');
        $this->writeBranchyClass($budget);
        $this->assertComplexityReport(['complexity', 'src', '--json'], $environment, 1, 'violation: Branchy::pick cyclomatic');
        $this->assertComplexityReport(['complexity', '--json', 'absent'], $environment, 2, 'does not exist');
        $this->assertComplexityReport(['complexity', 'src', 'missing.json', '--json'], $environment, 2, 'Cannot read complexity baseline');
        $this->assertComplexityReport(['complexity', '--json', '--json'], $environment, 2, 'Usage:');
    }

    #[Test]
    public function complexityDoesNotReportSuccessForIncompleteSource(): void
    {
        $environment = $this->useTheDevelopmentAutoloader();
        $this->writeBranchyClass(1);
        symlink($this->projectRoot . '/absent.php', $this->projectRoot . '/src/Unreadable.php');
        $this->assertComplexityReport(['complexity', '--json'], $environment, 2, 'cannot read source file');
        unlink($this->projectRoot . '/src/Unreadable.php');
        file_put_contents($this->projectRoot . '/src/Invalid.php', '<?php class {');
        $this->assertComplexityReport(['complexity', '--json'], $environment, 2, 'complexity: src/Invalid.php does not parse: Syntax error');
        $this->assertRefusal("complexity: src/Invalid.php does not parse: Syntax error, unexpected '{', expecting T_STRING on line 1\n", ['complexity'], $environment);
    }

    /**
     * Asserts that a run did not complete and says why in one line: no trace of PHP and none of its warnings.
     *
     * @param list<string>          $arguments
     * @param array<string, string> $environment
     */
    private function assertRefusal(string $message, array $arguments, array $environment = []): void
    {
        $result = $this->kcode($arguments, environment: $environment);
        $this->assertSame([2, '', $message], [$result['exitCode'], $result['stdout'], $result['stderr']]);
    }

    /** @param list<string> $arguments @param array<string, string> $environment */
    private function assertComplexityReport(array $arguments, array $environment, int $status, string $output): void
    {
        $result = $this->kcode($arguments, environment: $environment);
        $this->assertSame($status, $result['exitCode'], $result['stdout'] . $result['stderr']);
        $report = json_decode($result['stdout'], true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame('complexity', $report['command']);
        $this->assertSame($status, $report['exit_code']);
        $this->assertSame(0 === $status, $report['passed']);
        $this->assertStringContainsString($output, $report['tools'][0]['output']);
    }

    #[Test]
    public function complexityReportsFailedToolchainPreparationAsIncomplete(): void
    {
        $composer = \dirname($this->projectRoot) . '/bin/composer-that-fails';
        file_put_contents($composer, "#!/bin/sh\nexit 3\n");
        chmod($composer, 0o755);
        $result = $this->kcode(['complexity', '--json'], environment: ['COMPOSER_BINARY' => $composer]);
        $this->assertSame(2, $result['exitCode'], $result['stdout'] . $result['stderr']);
        $report = json_decode($result['stdout'], true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame('complexity', $report['command']);
        $this->assertSame(2, $report['exit_code']);
        $this->assertFalse($report['passed']);
        $this->assertSame('skipped', $report['tools'][0]['status']);
        $this->assertStringContainsString('Toolchain preparation failed (exit 3).', $result['stderr']);
    }

    #[Test]
    public function checkScriptsReportAnUnavailableWorkspaceAsIncomplete(): void
    {
        $file = \dirname($this->projectRoot) . '/file';
        file_put_contents($file, '');
        $environment = ['TMPDIR' => $file . '/temporary'];
        foreach (['complexity', 'config:providers'] as $command) {
            $result = $this->kcode([$command, '--json'], environment: $environment);
            $this->assertSame(2, $result['exitCode'], $result['stdout'] . $result['stderr']);
            $this->assertJson($result['stdout'], $command . ': ' . $result['stdout'] . $result['stderr']);
            $report = json_decode($result['stdout'], true, flags: JSON_THROW_ON_ERROR);
            $this->assertSame($command, $report['command']);
            $this->assertSame(2, $report['exit_code']);
            $this->assertFalse($report['passed']);
            $this->assertSame('skipped', $report['tools'][0]['status']);
            $this->assertStringContainsString('Cannot create quality-script directory.', $result['stderr']);
        }
    }

    #[Test]
    public function cognitiveBudgetRejectsOnlyScoresAboveFifteen(): void
    {
        $environment = $this->useTheDevelopmentAutoloader();
        // Two groups of three nested decisions cost twelve cognitive points.
        $core = str_repeat('if ($a) { if ($b) { if ($c) {} } }', 2);
        $cases = [
            14 => 'if ($a) {} if ($b) {}',
            15 => 'if ($a) { if ($b) {} }',
            16 => 'if ($a) { if ($b) {} } if ($c) {}',
        ];
        foreach ($cases as $score => $tail) {
            $source = '<?php class Boundary { public function pick($a, $b, $c) { ' . $core . $tail . ' } }';
            file_put_contents($this->projectRoot . '/src/Boundary.php', $source);
            $result = $this->kcode(['complexity', 'src'], environment: $environment);

            $this->assertSame($score > 15 ? 1 : 0, $result['exitCode'], $result['stdout'] . $result['stderr']);
            if ($score > 15) {
                $this->assertSame("violation: Boundary::pick cognitive 16 > 15\n", $result['stderr']);
            }
        }
    }

    #[Test]
    public function cognitiveBudgetAlsoRejectsNamedFunctions(): void
    {
        $environment = $this->useTheDevelopmentAutoloader();
        $source = '<?php function boundary($a, $b, $c) { '
            . str_repeat('if ($a) { if ($b) { if ($c) {} } }', 2)
            . 'if ($a) { if ($b) {} } if ($c) {} }';
        file_put_contents($this->projectRoot . '/src/functions.php', $source);
        $result = $this->kcode(['complexity', 'src'], environment: $environment);
        $this->assertSame(1, $result['exitCode'], $result['stdout'] . $result['stderr']);
        $this->assertStringContainsString('function boundary cognitive 16 > 15', $result['stderr']);

        file_put_contents($this->projectRoot . '/src/functions.php', '<?php function ok() {}');
        $accepted = $this->kcode(['complexity', 'src'], environment: $environment);
        $this->assertSame(0, $accepted['exitCode'], $accepted['stdout'] . $accepted['stderr']);
        $this->assertStringContainsString('1 named functions checked for cognitive complexity', $accepted['stdout']);
    }

    #[Test]
    public function aBaselineEntryKeptForAHotPathLivesAsLongAsItsLane(): void
    {
        $environment = $this->useTheDevelopmentAutoloader();
        $budget = $this->manifest()['rules']['complexity']['cyclomatic'];
        $this->assertIsInt($budget);
        $this->writeBranchyClass($budget);
        mkdir($this->projectRoot . '/benchmarks');
        file_put_contents($this->projectRoot . '/benchmarks/pick.php', "<?php\n");
        file_put_contents($this->projectRoot . '/devkit.php', "<?php return ['performance' => ['benchmarks' => ['pick' => ['script' => 'benchmarks/pick.php']]]];\n");

        $this->writeBaseline('hot-path:pick/jit one call per value, see ADR-001');
        $kept = $this->kcode(['complexity', 'src', 'baseline.json'], environment: $environment);
        $this->assertSame(0, $kept['exitCode'], $kept['stdout'] . $kept['stderr']);
        $this->assertStringContainsString('1 accepted breaches, 1 of them on a hot path', $kept['stdout']);

        // The lane of a mode the gate does not measure: performance.modes is opcache and jit by default.
        $this->writeBaseline('hot-path:pick/plain');
        $plain = $this->kcode(['complexity', 'src', 'baseline.json'], environment: $environment);
        $this->assertSame(1, $plain['exitCode'], $plain['stdout']);
        $this->assertStringContainsString('Branchy::pick: the baseline keeps a cyclomatic breach for the hot path of the lane pick/plain, which devkit.php does not declare', $plain['stderr']);

        $this->writeBaseline('hot-path:');
        $unnamed = $this->kcode(['complexity', 'src', 'baseline.json'], environment: $environment);
        $this->assertSame(1, $unnamed['exitCode'], $unnamed['stdout']);
        $this->assertStringContainsString('Branchy::pick: the baseline keeps a cyclomatic breach for a hot path without naming its lane', $unnamed['stderr']);

        // The lane goes, and the entry with it.
        file_put_contents($this->projectRoot . '/devkit.php', "<?php return [];\n");
        $this->writeBaseline('hot-path:pick/jit');
        $gone = $this->kcode(['complexity', 'src', 'baseline.json'], environment: $environment);
        $this->assertSame(1, $gone['exitCode'], $gone['stdout']);
        $this->assertStringContainsString('for the hot path of the lane pick/jit, which devkit.php does not declare', $gone['stderr']);
    }

    #[Test]
    public function onlyAHotPathEntryNeedsAPerformanceEntryKcodeCanRead(): void
    {
        $environment = $this->useTheDevelopmentAutoloader();
        $budget = $this->manifest()['rules']['complexity']['cyclomatic'];
        $this->assertIsInt($budget);
        $this->writeBranchyClass($budget);
        file_put_contents($this->projectRoot . '/devkit.php', "<?php return ['performance' => ['benchmarks' => ['Pick' => ['script' => 'missing.php']]]];\n");

        $this->writeBaseline('A table the parser reads once per run.');
        $ordinary = $this->kcode(['complexity', 'src', 'baseline.json'], environment: $environment);
        $this->assertSame(0, $ordinary['exitCode'], $ordinary['stdout'] . $ordinary['stderr']);

        $this->writeBaseline('hot-path:pick/jit');
        $hotPath = $this->kcode(['complexity', 'src', 'baseline.json'], environment: $environment);
        $this->assertSame(2, $hotPath['exitCode'], $hotPath['stdout']);
        $this->assertStringContainsString('complexity: Branchy::pick is kept for a hot path, and the lanes of devkit.php cannot be read: performance.benchmarks.Pick:', $hotPath['stderr']);
    }

    #[Test]
    public function theComplexityScriptRefusesToRunWithoutTheManifestOrWithAnotherCounting(): void
    {
        $this->useTheDevelopmentAutoloader();
        file_put_contents($this->projectRoot . '/src/Example.php', '<?php final class Example { public function ok(): void {} }');

        $alone = $this->script(['src']);
        $this->assertSame(2, $alone['exitCode'], $alone['stderr']);
        $this->assertSame("complexity: run it as kcode complexity, which hands it the specification manifest and the lanes of devkit.php.\n", $alone['stderr']);
        $withoutLanes = $this->script([Specification::DIRECTORY . '/manifest.json', 'src']);
        $this->assertSame(2, $withoutLanes['exitCode'], $withoutLanes['stderr']);
        $this->assertSame($alone['stderr'], $withoutLanes['stderr']);

        $manifest = $this->manifest();
        $this->assertIsArray($manifest['rules']);
        $this->assertIsArray($manifest['rules']['complexity']);
        $manifest['rules']['complexity']['matchCountsOnce'] = false;
        file_put_contents($this->projectRoot . '/manifest.json', json_encode($manifest, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT));
        file_put_contents($this->projectRoot . '/lanes.json', '{"lanes": [], "problem": null}');
        $other = $this->script([$this->projectRoot . '/manifest.json', $this->projectRoot . '/lanes.json', \dirname(__DIR__, 2) . '/resources/quality/cognitive/CognitiveComplexity.php', \dirname(__DIR__, 2) . '/resources/quality/cognitive/LegacyCognitiveTransport.php', 'src']);
        $this->assertNotSame(0, $other['exitCode']);
        $this->assertStringContainsString('counts complexity in a way this script does not: matchCountsOnce.', $other['stdout'] . $other['stderr']);

        $missing = $this->script([$this->projectRoot . '/manifest.json', $this->projectRoot . '/lanes.json', 'src']);
        $this->assertSame(2, $missing['exitCode'], $missing['stdout'] . $missing['stderr']);
        $this->assertSame("complexity: the bundled cognitive scorer is unavailable.\n", $missing['stderr']);

        $manifest['rules']['complexity']['matchCountsOnce'] = true;
        unset($manifest['rules']['complexity']['cognitive']);
        file_put_contents($this->projectRoot . '/manifest.json', json_encode($manifest, JSON_THROW_ON_ERROR));
        $invalid = $this->script([$this->projectRoot . '/manifest.json', $this->projectRoot . '/lanes.json', \dirname(__DIR__, 2) . '/resources/quality/cognitive/CognitiveComplexity.php', \dirname(__DIR__, 2) . '/resources/quality/cognitive/LegacyCognitiveTransport.php', 'src']);
        $this->assertNotSame(0, $invalid['exitCode']);
        $this->assertStringContainsString('no complexity budget for cognitive', $invalid['stdout'] . $invalid['stderr']);
    }

    #[Test]
    #[DataProvider('incompatibleCognitiveReferences')]
    public function theComplexityScriptRejectsAnIncompatibleCognitiveReference(mixed $reference): void
    {
        $this->useTheDevelopmentAutoloader();
        file_put_contents($this->projectRoot . '/src/Example.php', '<?php final class Example { public function ok(): void {} }');
        $manifest = $this->manifest();
        $this->assertIsArray($manifest['rules']);
        $this->assertIsArray($manifest['rules']['complexity']);
        if ($reference === null) {
            unset($manifest['rules']['complexity']['cognitiveReference']);
        } else {
            $manifest['rules']['complexity']['cognitiveReference'] = $reference;
        }
        file_put_contents($this->projectRoot . '/manifest.json', json_encode($manifest, JSON_THROW_ON_ERROR));
        file_put_contents($this->projectRoot . '/lanes.json', '{"lanes": [], "problem": null}');

        $result = $this->script([$this->projectRoot . '/manifest.json', $this->projectRoot . '/lanes.json', \dirname(__DIR__, 2) . '/resources/quality/cognitive/CognitiveComplexity.php', \dirname(__DIR__, 2) . '/resources/quality/cognitive/LegacyCognitiveTransport.php', 'src']);
        $this->assertNotSame(0, $result['exitCode']);
        $this->assertStringContainsString('counts complexity in a way this script does not: cognitiveReference.', $result['stdout'] . $result['stderr']);
    }

    /** @return iterable<string, array{mixed}> */
    public static function incompatibleCognitiveReferences(): iterable
    {
        yield 'missing' => [null];
        yield 'previous' => ['1.2.0'];
        yield 'future' => ['1.4.0'];
        yield 'wrong type' => [1.3];
    }

    #[Test]
    #[DataProvider('scripts')]
    public function printsTheUsageAndThePurposeOfAScriptWithoutRunningIt(string $command, string $usage, string $purpose): void
    {
        $result = $this->kcode([$command, '--help']);

        $this->assertSame(0, $result['exitCode'], $result['stdout'] . $result['stderr']);
        $this->assertSame("Usage: kcode {$command} {$usage}\n\n{$purpose}\n", $result['stdout']);
        $this->assertSame('', $this->composerCalls());
        $this->assertDirectoryDoesNotExist($this->projectRoot . '/.kcode');
    }

    /** @return iterable<string, array{string, string, string}> */
    public static function scripts(): iterable
    {
        yield 'complexity' => ['complexity', '[<source-dir> [<baseline.json>]] [--json]', 'Check architectural complexity budgets [source-dir [baseline.json]]'];
        yield 'secret:scan' => ['secret:scan', '[--self-test] [--json]', 'Scan project files for credential patterns [--self-test]'];
        yield 'sbom' => ['sbom', '[<output>]', 'Generate CycloneDX 1.5 from Composer locks [output]'];
        yield 'config:providers' => ['config:providers', '[<source-dir>] [--json]', 'Check that the configuration each ConfigProvider declares agrees with itself [source-dir]'];
        yield 'coverage:evidence' => ['coverage:evidence', '<coverage.php> <repository> <revision> <run_id> <output.json>', 'Export trusted PHPUnit line-coverage evidence'];
    }

    #[Test]
    public function runsNoScriptWithoutATemporaryDirectory(): void
    {
        $file = \dirname($this->projectRoot) . '/file';
        file_put_contents($file, '');
        $result = $this->kcode(['secret:scan', '--self-test'], null, ['TMPDIR' => $file . '/temporary']);

        $this->assertSame(2, $result['exitCode'], $result['stdout'] . $result['stderr']);
        $this->assertStringContainsString('Cannot create quality-script directory.', $result['stderr']);
        $this->assertStringNotContainsString('secret-scan self-test: ok', $result['stdout']);
    }

    #[Test]
    public function runsNoScriptWhereItCannotCreateOne(): void
    {
        $temporary = \dirname($this->projectRoot) . '/temporary';
        mkdir($temporary, 0o700);
        $this->makeReadOnly($temporary);

        try {
            $result = $this->kcode(['secret:scan', '--self-test'], null, ['TMPDIR' => $temporary]);
        } finally {
            chmod($temporary, 0o700);
        }

        $this->assertSame(2, $result['exitCode'], $result['stdout'] . $result['stderr']);
        $this->assertStringContainsString('Cannot allocate quality-script file.', $result['stderr']);
        $this->assertStringNotContainsString('secret-scan self-test: ok', $result['stdout']);
        $this->assertSame(['.', '..'], scandir($temporary));
    }

    #[Test]
    public function runsNoScriptThatWouldBeOutsideTheMountedProject(): void
    {
        $this->markContainerRunning();
        $first = $this->kcode(['secret:scan', '--self-test', '--docker']);
        $this->assertSame(0, $first['exitCode'], $first['stdout'] . $first['stderr']);
        $temporary = \dirname($this->projectRoot) . '/temporary';
        mkdir($temporary, 0o700);
        // The container sees the project only: a script the system's temporary directory would take in is not run.
        $this->makeReadOnly($this->projectRoot . '/.kcode');

        try {
            $result = $this->kcode(['secret:scan', '--self-test', '--docker'], null, ['TMPDIR' => $temporary]);
        } finally {
            chmod($this->projectRoot . '/.kcode', 0o755);
        }

        $this->assertSame(2, $result['exitCode'], $result['stdout'] . $result['stderr']);
        $this->assertStringContainsString('Quality-script allocation escaped its requested directory.', $result['stderr']);
        $this->assertSame(1, substr_count($this->dockerCalls(), ' php ' . $this->projectRoot . '/.kcode/kcode-quality-'));
        $this->assertSame(['.', '..'], scandir($temporary));
        $this->assertSame([], glob($this->projectRoot . '/.kcode/kcode-quality-*'));
    }

    #[Test]
    public function runsNoScriptItCannotCopyFromTheBundle(): void
    {
        $directory = \dirname($this->projectRoot);
        mkdir($directory . '/temporary', 0o700);
        $result = $this->kcode(['secret:scan', '--self-test'], null, [
            ...$this->withUnreadable(\dirname(__DIR__, 2) . '/resources'),
            'TMPDIR' => $directory . '/temporary',
        ]);

        $this->assertSame(2, $result['exitCode'], $result['stdout'] . $result['stderr']);
        $this->assertSame('', $result['stdout']);
        $this->assertStringContainsString('Cannot materialize bundled quality script.', $result['stderr']);
        $this->assertSame(['.', '..'], scandir($directory . '/temporary'));
    }

    /** Takes the write permission of a directory from its owner; skips the test when this run can write it anyway, as root can. */
    private function makeReadOnly(string $directory): void
    {
        chmod($directory, 0o500);
        clearstatcache();
        if (is_writable($directory)) {
            chmod($directory, 0o700);
            $this->markTestSkipped('This run can write a directory whose mode makes it read-only.');
        }
    }

    /** @return array<array-key, mixed> The specification manifest bundled with kcode */
    private function manifest(): array
    {
        $manifest = json_decode((string) file_get_contents(Specification::DIRECTORY . '/manifest.json'), true, 64, JSON_THROW_ON_ERROR);
        $this->assertIsArray($manifest);

        return $manifest;
    }

    /** A baseline that accepts the cyclomatic breach of Branchy::pick for a reason. */
    private function writeBaseline(string $reason): void
    {
        file_put_contents($this->projectRoot . '/baseline.json', json_encode(['cyclomatic' => ['Branchy::pick' => $reason]], JSON_THROW_ON_ERROR));
    }

    /** A class whose one method has the given number of `if` statements, and so that cyclomatic complexity plus one. */
    private function writeBranchyClass(int $branches): void
    {
        $body = implode('', array_map(static fn(int $value): string => "if (\$value === {$value}) { return {$value}; } ", range(1, $branches)));
        file_put_contents($this->projectRoot . '/src/Branchy.php', "<?php final class Branchy { public function pick(int \$value): int { {$body}return 0; } }");
    }

    /**
     * Run the bundled complexity script itself, as kcode does not.
     *
     * @param list<string> $arguments
     *
     * @return array{exitCode: int, stdout: string, stderr: string}
     */
    private function script(array $arguments): array
    {
        $process = proc_open(['php', \dirname(__DIR__, 2) . '/resources/quality/complexity.php', ...$arguments], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $this->projectRoot);
        $this->assertIsResource($process);
        $stdout = (string) stream_get_contents($pipes[1]);
        $stderr = (string) stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);

        return ['exitCode' => proc_close($process), 'stdout' => $stdout, 'stderr' => $stderr];
    }

    /**
     * Point the toolchain autoloader at the installed development one, not at the fake Composer stub, for
     * the scripts that parse code.
     *
     * @return array<string, string> The environment that keeps kcode from provisioning over it
     */
    private function useTheDevelopmentAutoloader(): array
    {
        $autoload = \dirname(__DIR__, 2) . '/vendor/autoload.php';
        mkdir($this->projectRoot . '/.kcode/vendor', 0o700, true);
        file_put_contents($this->projectRoot . '/.kcode/vendor/autoload.php', '<?php require ' . var_export($autoload, true) . ';');

        return ['KCODE_NO_PROVISION' => '1'];
    }

    /**
     * Run the PHPUnit of the development dependencies with coverage on a project of a class, an enum and a
     * test case, and write its PHP coverage report to coverage.php.
     */
    private function writeCoverageReport(): void
    {
        file_put_contents($this->projectRoot . '/src/Calculator.php', <<<'PHP'
            <?php

            declare(strict_types=1);

            namespace Demo;

            final class Calculator
            {
                public function add(int $left, int $right): int
                {
                    return $left + $right;
                }

                public function unused(): int
                {
                    return 0;
                }
            }

            PHP);
        file_put_contents($this->projectRoot . '/src/Sign.php', <<<'PHP'
            <?php

            declare(strict_types=1);

            namespace Demo;

            enum Sign
            {
                case Positive;

                public static function of(int $value): self
                {
                    return self::Positive;
                }
            }

            PHP);
        file_put_contents($this->projectRoot . '/tests/Unit/CalculatorTest.php', <<<'PHP_WRAP'
            <?php

            declare(strict_types=1);

            namespace Demo\Tests;

            require_once __DIR__ . '/../../src/Calculator.php';
            require_once __DIR__ . '/../../src/Sign.php';

            use Demo\Calculator;
            use Demo\Sign;
            use PHPUnit\Framework\Attributes\TestWith;
            use PHPUnit\Framework\TestCase;

            final class CalculatorTest extends TestCase
            {
                public function testAdds(): void
                {
                    self::assertSame(3, new Calculator()->add(1, 2));
                }

                #[TestWith([1])]
                public function testSigns(int $value): void
                {
                    self::assertSame(Sign::Positive, Sign::of($value));
                }
            }

            PHP_WRAP);
        file_put_contents($this->projectRoot . '/phpunit.xml', <<<'XML'
            <?xml version="1.0"?>
            <phpunit cacheResult="false">
                <testsuites>
                    <testsuite name="unit"><directory>tests/Unit</directory></testsuite>
                </testsuites>
                <source>
                    <include><directory>src</directory></include>
                </source>
            </phpunit>

            XML);

        $driver = \extension_loaded('pcov')
            ? ['-d', 'pcov.enabled=1', '-d', 'pcov.directory=' . $this->projectRoot . '/src']
            : ['-d', 'xdebug.mode=coverage'];
        $process = proc_open(
            [PHP_BINARY, ...$driver, \dirname(__DIR__, 2) . '/vendor/bin/phpunit', '--coverage-php', 'coverage.php', '--no-progress'],
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
            $this->projectRoot,
        );
        $this->assertIsResource($process);
        fclose($pipes[0]);
        $output = stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);

        $this->assertSame(0, proc_close($process), $output);
        $this->assertFileExists($this->projectRoot . '/coverage.php');
    }

    /** @return array<array-key, mixed> */
    private function sbom(): array
    {
        $document = json_decode((string) file_get_contents($this->projectRoot . '/report.json'), true, 512, JSON_THROW_ON_ERROR);
        $this->assertIsArray($document);
        $this->assertSame('CycloneDX', $document['bomFormat'] ?? null);
        $this->assertSame('1.5', $document['specVersion'] ?? null);

        return $document;
    }

    /**
     * @param array<array-key, mixed> $document
     * @return array<array-key, mixed>
     */
    private function metadata(array $document): array
    {
        $metadata = $document['metadata'] ?? null;
        $this->assertIsArray($metadata);

        return $metadata;
    }

    /**
     * The properties of one component as "name=value", in document order.
     * @return list<string>
     */
    private function properties(mixed $component): array
    {
        $lines = [];
        foreach (\is_array($component) && \is_array($component['properties'] ?? null) ? $component['properties'] : [] as $property) {
            if (\is_array($property) && \is_string($property['name'] ?? null) && \is_string($property['value'] ?? null)) {
                $lines[] = $property['name'] . '=' . $property['value'];
            }
        }

        return $lines;
    }
}
