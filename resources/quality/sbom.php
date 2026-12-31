<?php

declare(strict_types=1);

/*
 * Writes a CycloneDX 1.5 SBOM of this package from composer.json, composer.lock
 * and the toolchain lock in .kcode/ (KaririCode Specification §32). Runtime
 * packages are "required"; development and toolchain packages are "excluded"
 * because they never ship (§19.6), and the property kariricode:devkit:scope
 * tells the three apart. The dependency graph holds the requirements the locks
 * resolve; a requirement no locked package satisfies is listed on its component
 * and the component is declared incomplete, never silently dropped.
 *
 * Usage: kcode sbom [output]; an option or a second argument exits 2 and
 * writes nothing, and so does a manifest or a lock that cannot be read, holds
 * a package without a name or a version, or holds its packages or requirements
 * in another form than an object or a list. The version comes from
 * COMPOSER_ROOT_VERSION (a leading "v" is dropped) and defaults to dev-main.
 */

namespace KaririCode\Devkit\Quality\Sbom;

use RuntimeException;
use Throwable;

/** A package name in the vendor/package form. */
const PACKAGE_NAME = '~\A[A-Za-z0-9][A-Za-z0-9_.-]*/[A-Za-z0-9][A-Za-z0-9_.-]*\z~';

/** Composer's platform packages (PHP, extensions, system libraries, Composer itself) are not components. */
const PLATFORM_PACKAGE = '{\A(?:php(?:-64bit|-ipv6|-zts|-debug)?|hhvm|(?:ext|lib)-[a-z0-9](?:[_.-]?[a-z0-9]+)*|composer(?:-(?:plugin|runtime)-api)?)\z}';

/** How the notice of fwrite() names a pipe whose reader is gone (EPIPE). */
const BROKEN_PIPE = 'errno=32 ';

/** How a warning of PHP ends when the system refused the access (EACCES). */
const DENIED = 'Permission denied';

/** The members of a manifest, a lock or a locked package that hold packages or requirements. */
const SECTIONS = ['packages', 'packages-dev', 'require', 'require-dev', 'replace', 'provide'];

/** What the inventory knows of the toolchain that kcode installs. */
enum Toolchain: string
{
    case Inventoried = 'inventoried';

    /** The packages are known, but not which of them the project asks for. */
    case WithoutManifest = 'inventoried-without-manifest';

    case NotInventoried = 'not-inventoried';
}

/** The packages of the locks as CycloneDX components, with what requires each of them. */
final class Inventory
{
    /** @var array<string, array<string, mixed>> The component of each package, by its reference */
    public private(set) array $components = [];

    /** @var array<string, array<string, true>> The scopes each package is found in, by its reference */
    public private(set) array $scopes = [];

    /** @var array<string, list<string>> The references each component depends on, by its own */
    public private(set) array $edges = [];

    /** @var array<string, list<string>> The requirements of each component that no locked package satisfies */
    public private(set) array $unresolved = [];

    /** @param string $self The reference of the project itself */
    public function __construct(private readonly string $self) {}

    /**
     * Inventories one lock, by scope, and links its packages and the manifest that requires them.
     *
     * @param array<string, list<array<array-key, mixed>>> $sections The packages of the lock, by scope
     * @param array<array-key, mixed> $manifest   The composer.json that requires the packages
     * @param array<string, string>   $references The references known before the lock is read, by lowercase package name
     * @param string|null             $owner      The component that answers for what the manifest replaces or provides
     */
    public function resolve(array $sections, array $manifest, array $references, ?string $owner): void
    {
        $packages = [];
        foreach ($sections as $scope => $locked) {
            $found = [];
            foreach ($locked as $package) {
                $found[packageKey($package)] = $this->add($package, $scope);
            }
            $references += $found;
            array_push($packages, ...$locked);
        }
        // A component stands in for each package that it replaces or provides.
        $providers = $owner === null ? [] : array_fill_keys(offers($manifest), [$owner]);
        foreach ($packages as $package) {
            foreach (offers($package) as $name) {
                $providers[$name][] = $references[packageKey($package)];
            }
        }
        foreach ($packages as $package) {
            $this->link($references[packageKey($package)], names(section($package, 'require')), $references, $providers);
        }
        $this->link($this->self, names([...section($manifest, 'require'), ...section($manifest, 'require-dev')]), $references, $providers);
    }

    /**
     * Adds a locked package, once however many scopes hold it, and gives its reference.
     *
     * @param array<array-key, mixed> $package
     */
    private function add(array $package, string $scope): string
    {
        $name = text($package['name'] ?? '');
        $version = ltrim(text($package['version'] ?? ''), 'v');
        if (preg_match(PACKAGE_NAME, $name) !== 1 || $version === '') {
            throw new RuntimeException('A locked package has no usable name or version.');
        }
        $reference = purl($name, $version);
        $this->scopes[$reference][$scope] = true;
        $this->components[$reference] ??= component($package, $name, $version);

        return $reference;
    }

    /**
     * Links requirements to the packages of their own lock; a replaced or provided name leads to its provider.
     *
     * @param list<string>                $requirements Lowercase package names
     * @param array<string, string>       $references   The locked packages, by lowercase name
     * @param array<string, list<string>> $providers    The components that stand in for a package, by its lowercase name
     */
    private function link(string $from, array $requirements, array $references, array $providers): void
    {
        $this->edges[$from] ??= [];
        foreach ($requirements as $name) {
            if (preg_match(PLATFORM_PACKAGE, $name) === 1) {
                continue;
            }
            $targets = isset($references[$name]) ? [$references[$name]] : ($providers[$name] ?? []);
            if ($targets === []) {
                $this->unresolved[$from][] = $name;
            }
            array_push($this->edges[$from], ...array_values(array_filter($targets, static fn(string $target): bool => $target !== $from)));
        }
    }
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

/**
 * A manifest or a lock whose packages and requirements have the form that Composer writes.
 *
 * @return array<array-key, mixed>
 */
function document(string $file): array
{
    $json = @file_get_contents($file);
    if ($json === false) {
        throw new RuntimeException($file . ' cannot be read; run composer install first.');
    }

    // A text that is no JSON decodes to null.
    $document = entries(json_decode($json, true)) ?? throw new RuntimeException($file . ' is not a JSON object.');
    refuseMalformed($document, $file);
    foreach ([...packages($document, 'packages'), ...packages($document, 'packages-dev')] as $package) {
        refuseMalformed($package, \sprintf('the package "%s" in %s', text($package['name'] ?? ''), $file));
    }

    return $document;
}

/**
 * Refuses a member that is there and is neither an object nor a list, null included. Composer writes null only for the
 * development packages that a lock does not know, and reads it as absent.
 *
 * @param array<array-key, mixed> $holder A manifest, a lock or a locked package
 */
function refuseMalformed(array $holder, string $place): void
{
    foreach (SECTIONS as $name) {
        $isPresent = $name === 'packages-dev' ? isset($holder[$name]) : \array_key_exists($name, $holder);
        if ($isPresent && ! \is_array($holder[$name])) {
            throw new RuntimeException(\sprintf('"%s" of %s is neither an object nor a list.', $name, $place));
        }
    }
}

/** Whether there is such a file. A directory on the way that may not be searched hides the answer, so it is refused. */
function present(string $file): bool
{
    if (is_file($file)) {
        return true;
    }
    // Nothing is opened: the call fails for every path that is no file, and its warning says why.
    $isRefused = false === @readlink($file . '/.') && str_ends_with(error_get_last()['message'] ?? '', DENIED);

    return $isRefused ? throw new RuntimeException($file . ' cannot be read.') : false;
}

/** @return array<array-key, mixed>|null The entries of an array; null for any other value */
function entries(mixed $value): ?array
{
    return \is_array($value) ? $value : null;
}

/**
 * The entries of a member that holds packages or requirements; none when the document leaves it out.
 *
 * @param array<array-key, mixed> $document A manifest, a lock or a locked package
 *
 * @return array<array-key, mixed>
 */
function section(array $document, string $name): array
{
    return entries($document[$name] ?? null) ?? [];
}

/**
 * The packages that a lock holds in a member. One that is no object has no name, which add() refuses.
 *
 * @param array<array-key, mixed> $lock
 *
 * @return list<array<array-key, mixed>>
 */
function packages(array $lock, string $name): array
{
    return array_map(static fn(mixed $entry): array => entries($entry) ?? [], array_values(section($lock, $name)));
}

function text(mixed $value): string
{
    return \is_scalar($value) ? (string) $value : '';
}

/**
 * The lowercase package names that a map such as "require" holds as its keys.
 *
 * @param array<array-key, mixed> $map
 *
 * @return list<string>
 */
function names(array $map): array
{
    return array_map(static fn(int|string $name): string => strtolower((string) $name), array_keys($map));
}

/**
 * The lowercase names of the packages that a manifest replaces or provides.
 *
 * @param array<array-key, mixed> $manifest
 *
 * @return list<string>
 */
function offers(array $manifest): array
{
    return [...names(section($manifest, 'replace')), ...names(section($manifest, 'provide'))];
}

/** @param array<array-key, mixed> $package */
function packageKey(array $package): string
{
    return strtolower(text($package['name'] ?? ''));
}

function purl(string $name, string $version): string
{
    return \sprintf('pkg:composer/%s@%s', strtolower($name), str_replace('%3A', ':', rawurlencode($version)));
}

/** @return array<string, string> */
function property(string $name, string $value): array
{
    return ['name' => $name, 'value' => $value];
}

/**
 * The CycloneDX entry of a locked package.
 *
 * @param array<array-key, mixed> $package
 *
 * @return array<string, mixed>
 */
function component(array $package, string $name, string $version): array
{
    $reference = purl($name, $version);
    [$vendor, $short] = explode('/', $name);
    $entry = ['type' => 'library', 'bom-ref' => $reference, 'group' => $vendor, 'name' => $short, 'version' => $version, 'scope' => 'excluded', 'purl' => $reference];
    $licenses = licenses($package['license'] ?? []);
    if ($licenses !== []) {
        $entry['licenses'] = $licenses;
    }
    $shasum = text(entries($package['dist'] ?? null)['shasum'] ?? '');
    if (preg_match('/\A[0-9a-fA-F]{40}\z/', $shasum) === 1) {
        $entry['hashes'] = [['alg' => 'SHA-1', 'content' => $shasum]];
    }
    // The exact commit, which a branch version such as dev-main does not name.
    foreach (['source' => 'sourceReference', 'dist' => 'distReference'] as $origin => $label) {
        $commit = text(entries($package[$origin] ?? null)['reference'] ?? '');
        if ($commit !== '') {
            $entry['properties'][] = property('cdx:composer:package:' . $label, $commit);
        }
    }

    return $entry;
}

/**
 * The licenses a package declares. CycloneDX accepts only listed SPDX identifiers as an id; any other
 * declared license is kept as a name.
 *
 * @return list<array<string, array<string, string>>>
 */
function licenses(mixed $declared): array
{
    $entries = [];
    foreach (array_map(static fn(mixed $value): string => trim(text($value)), (array) $declared) as $license) {
        if ($license !== '') {
            $id = spdxId($license);
            $entries[] = ['license' => $id !== null ? ['id' => $id] : ['name' => $license]];
        }
    }

    return $entries;
}

/** The listed SPDX identifier that a license names, in the spelling of the list; null when it is not listed. */
function spdxId(string $license): ?string
{
    if (preg_match('/\s/', $license) === 1) {
        return null;
    }

    return preg_match('/(?<!\S)' . preg_quote($license, '/') . '(?!\S)/i', spdxLicenseIds(), $match) === 1 ? $match[0] : null;
}

// A failure is one line that says what to do, however PHP is set to show errors, and never a pass.
set_exception_handler(static function (Throwable $failure): never {
    fwrite(STDERR, 'sbom: ' . addcslashes($failure->getMessage(), "\x00..\x1f\x7f") . "\n");
    exit(2);
});

// A reader that closed the pipe, as `head` does, has what it wants: the line it does not read is not an error.
set_error_handler(static fn(int $level, string $message): bool => str_contains($message, BROKEN_PIPE), E_NOTICE);

// The only argument is the output file: an option or a second argument is a mistake, never a file name.
$arguments = arguments($argv);
if (\count($arguments) > 1 || str_starts_with($arguments[0] ?? '', '-')) {
    fwrite(STDERR, "Usage: kcode sbom [<output>]\n");
    exit(2);
}

$root = getcwd();
if ($root === false) {
    throw new RuntimeException('Project directory unavailable.');
}

$composer = document($root . '/composer.json');
$lock = document($root . '/composer.lock');
$rootVersion = getenv('COMPOSER_ROOT_VERSION');
$version = ltrim($rootVersion === false || $rootVersion === '' ? 'dev-main' : $rootVersion, 'v');
$name = text($composer['name'] ?? '');
// A project without a package name has no package URL; the directory names it.
$named = preg_match(PACKAGE_NAME, $name) === 1;
$self = $named ? purl($name, $version) : 'root';
$inventory = new Inventory($self);

// The project itself answers for its own name and for what it replaces or provides.
$inventory->resolve(['runtime' => packages($lock, 'packages'), 'development' => packages($lock, 'packages-dev')], $composer, $named ? [strtolower($name) => $self] : [], $self);

// The toolchain is installed by kcode (ADR-010) and resolved on its own: a second lock, a second set of versions.
$toolchain = Toolchain::NotInventoried;
if (present($root . '/.kcode/composer.lock')) {
    $tools = document($root . '/.kcode/composer.lock');
    // The manifest names the tools the project asks for; without it only the packages are known.
    $toolchain = present($root . '/.kcode/composer.json') ? Toolchain::Inventoried : Toolchain::WithoutManifest;
    $inventory->resolve(
        ['toolchain' => [...packages($tools, 'packages'), ...packages($tools, 'packages-dev')]],
        $toolchain === Toolchain::Inventoried ? document($root . '/.kcode/composer.json') : [],
        [],
        null,
    );
}

$count = ['runtime' => 0, 'development' => 0, 'toolchain' => 0];
$components = [];
foreach ($inventory->components as $reference => $entry) {
    $found = array_keys($inventory->scopes[$reference]);
    // A package both locks hold is counted in each scope it is found in.
    foreach ($found as $scope) {
        ++$count[$scope];
    }
    $labels = array_map(static fn(string $scope): array => property('kariricode:devkit:scope', $scope), $found);
    if (\in_array('runtime', $found, true)) {
        $entry['scope'] = 'required';
    } elseif (\in_array('development', $found, true)) {
        $labels[] = property('cdx:composer:package:isDevRequirement', 'true');
    }
    foreach (array_unique($inventory->unresolved[$reference] ?? []) as $requirement) {
        $labels[] = property('kariricode:devkit:unresolvedRequirement', $requirement);
    }
    $entry['properties'] = [...$labels, ...(entries($entry['properties'] ?? null) ?? [])];
    $components[] = $entry;
}

if ($named) {
    [$vendor, $short] = explode('/', $name);
    $main = ['type' => 'library', 'bom-ref' => $self, 'group' => $vendor, 'name' => $short, 'version' => $version, 'purl' => $self];
} else {
    $main = ['type' => 'library', 'bom-ref' => $self, 'name' => basename($root), 'version' => $version];
}
$main['licenses'] = licenses($composer['license'] ?? []);
foreach (array_unique($inventory->unresolved[$self] ?? []) as $requirement) {
    $main['properties'][] = property('kariricode:devkit:unresolvedRequirement', $requirement);
}

$dependencies = [];
$edgeCount = 0;
foreach ([$self, ...array_keys($inventory->components)] as $reference) {
    $targets = array_values(array_unique($inventory->edges[$reference] ?? []));
    sort($targets, SORT_STRING);
    $edgeCount += \count($targets);
    $dependencies[] = ['ref' => $reference, 'dependsOn' => $targets];
}

// Unless the toolchain lock and its manifest were read, the tools the project asks for are not all known.
$incomplete = array_keys($inventory->unresolved);
if ($toolchain !== Toolchain::Inventoried && ! \in_array($self, $incomplete, true)) {
    $incomplete[] = $self;
}
sort($incomplete, SORT_STRING);

$bytes = random_bytes(16);
$bytes[6] = \chr((\ord($bytes[6]) & 0x0f) | 0x40);
$bytes[8] = \chr((\ord($bytes[8]) & 0x3f) | 0x80);

$bom = [
    'bomFormat' => 'CycloneDX',
    'specVersion' => '1.5',
    'serialNumber' => 'urn:uuid:' . vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4)),
    'version' => 1,
    'metadata' => [
        'timestamp' => gmdate('Y-m-d\TH:i:s\Z'),
        'tools' => ['components' => [['type' => 'application', 'author' => 'KaririCode', 'name' => 'kcode sbom']]],
        'component' => $main,
        'properties' => [property('kariricode:devkit:toolchain', $toolchain->value)],
    ],
    'components' => $components,
    'dependencies' => $dependencies,
];
if ($incomplete !== []) {
    $bom['compositions'] = [['aggregate' => 'incomplete', 'dependencies' => $incomplete]];
}

$output = $arguments[0] ?? 'sbom.cdx.json';
if (@file_put_contents($output, json_encode($bom, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n") === false) {
    throw new RuntimeException('Cannot write SBOM: ' . $output);
}
fwrite(STDOUT, \sprintf(
    "%s: %s %s, %d component(s) (%d runtime, %d development, %d toolchain), %d dependency edge(s), %d unresolved requirement(s)%s\n",
    $output,
    $named ? $name : basename($root),
    $version,
    \count($components),
    $count['runtime'],
    $count['development'],
    $count['toolchain'],
    $edgeCount,
    array_sum(array_map(static fn(array $names): int => \count(array_unique($names)), $inventory->unresolved)),
    $toolchain === Toolchain::Inventoried ? '' : ', toolchain ' . str_replace('-', ' ', $toolchain->value),
));

/** The license identifiers of the CycloneDX 1.5 schema (spdx.schema.json), in its spelling. */
function spdxLicenseIds(): string
{
    return <<<'IDS'
        0BSD AAL Abstyles AdaCore-doc Adobe-2006 Adobe-Glyph ADSL AFL-1.1 AFL-1.2 AFL-2.0 AFL-2.1 AFL-3.0 Afmparse AGPL-1.0
        AGPL-1.0-only AGPL-1.0-or-later AGPL-3.0 AGPL-3.0-only AGPL-3.0-or-later Aladdin AMDPLPA AML AMPAS ANTLR-PD
        ANTLR-PD-fallback Apache-1.0 Apache-1.1 Apache-2.0 APAFML APL-1.0 App-s2p APSL-1.0 APSL-1.1 APSL-1.2 APSL-2.0
        Arphic-1999 Artistic-1.0 Artistic-1.0-cl8 Artistic-1.0-Perl Artistic-2.0 ASWF-Digital-Assets-1.0
        ASWF-Digital-Assets-1.1 Baekmuk Bahyph Barr Beerware Bitstream-Charter Bitstream-Vera BitTorrent-1.0 BitTorrent-1.1
        blessing BlueOak-1.0.0 Boehm-GC Borceux Brian-Gladman-3-Clause BSD-1-Clause BSD-2-Clause BSD-2-Clause-FreeBSD
        BSD-2-Clause-NetBSD BSD-2-Clause-Patent BSD-2-Clause-Views BSD-3-Clause BSD-3-Clause-Attribution BSD-3-Clause-Clear
        BSD-3-Clause-LBNL BSD-3-Clause-Modification BSD-3-Clause-No-Military-License BSD-3-Clause-No-Nuclear-License
        BSD-3-Clause-No-Nuclear-License-2014 BSD-3-Clause-No-Nuclear-Warranty BSD-3-Clause-Open-MPI BSD-4-Clause
        BSD-4-Clause-Shortened BSD-4-Clause-UC BSD-4.3RENO BSD-4.3TAHOE BSD-Advertising-Acknowledgement
        BSD-Attribution-HPND-disclaimer BSD-Protection BSD-Source-Code BSL-1.0 BUSL-1.1 bzip2-1.0.5 bzip2-1.0.6 C-UDA-1.0
        CAL-1.0 CAL-1.0-Combined-Work-Exception Caldera CATOSL-1.1 CC-BY-1.0 CC-BY-2.0 CC-BY-2.5 CC-BY-2.5-AU CC-BY-3.0
        CC-BY-3.0-AT CC-BY-3.0-DE CC-BY-3.0-IGO CC-BY-3.0-NL CC-BY-3.0-US CC-BY-4.0 CC-BY-NC-1.0 CC-BY-NC-2.0 CC-BY-NC-2.5
        CC-BY-NC-3.0 CC-BY-NC-3.0-DE CC-BY-NC-4.0 CC-BY-NC-ND-1.0 CC-BY-NC-ND-2.0 CC-BY-NC-ND-2.5 CC-BY-NC-ND-3.0
        CC-BY-NC-ND-3.0-DE CC-BY-NC-ND-3.0-IGO CC-BY-NC-ND-4.0 CC-BY-NC-SA-1.0 CC-BY-NC-SA-2.0 CC-BY-NC-SA-2.0-DE
        CC-BY-NC-SA-2.0-FR CC-BY-NC-SA-2.0-UK CC-BY-NC-SA-2.5 CC-BY-NC-SA-3.0 CC-BY-NC-SA-3.0-DE CC-BY-NC-SA-3.0-IGO
        CC-BY-NC-SA-4.0 CC-BY-ND-1.0 CC-BY-ND-2.0 CC-BY-ND-2.5 CC-BY-ND-3.0 CC-BY-ND-3.0-DE CC-BY-ND-4.0 CC-BY-SA-1.0
        CC-BY-SA-2.0 CC-BY-SA-2.0-UK CC-BY-SA-2.1-JP CC-BY-SA-2.5 CC-BY-SA-3.0 CC-BY-SA-3.0-AT CC-BY-SA-3.0-DE
        CC-BY-SA-3.0-IGO CC-BY-SA-4.0 CC-PDDC CC0-1.0 CDDL-1.0 CDDL-1.1 CDL-1.0 CDLA-Permissive-1.0 CDLA-Permissive-2.0
        CDLA-Sharing-1.0 CECILL-1.0 CECILL-1.1 CECILL-2.0 CECILL-2.1 CECILL-B CECILL-C CERN-OHL-1.1 CERN-OHL-1.2
        CERN-OHL-P-2.0 CERN-OHL-S-2.0 CERN-OHL-W-2.0 CFITSIO checkmk ClArtistic Clips CMU-Mach CNRI-Jython CNRI-Python
        CNRI-Python-GPL-Compatible COIL-1.0 Community-Spec-1.0 Condor-1.1 copyleft-next-0.3.0 copyleft-next-0.3.1
        Cornell-Lossless-JPEG CPAL-1.0 CPL-1.0 CPOL-1.02 Crossword CrystalStacker CUA-OPL-1.0 Cube curl D-FSL-1.0 diffmark
        DL-DE-BY-2.0 DOC Dotseqn DRL-1.0 DSDP dtoa dvipdfm ECL-1.0 ECL-2.0 eCos-2.0 EFL-1.0 EFL-2.0 eGenix Elastic-2.0
        Entessa EPICS EPL-1.0 EPL-2.0 ErlPL-1.1 etalab-2.0 EUDatagrid EUPL-1.0 EUPL-1.1 EUPL-1.2 Eurosym Fair FDK-AAC
        Frameworx-1.0 FreeBSD-DOC FreeImage FSFAP FSFUL FSFULLR FSFULLRWD FTL GD GFDL-1.1 GFDL-1.1-invariants-only
        GFDL-1.1-invariants-or-later GFDL-1.1-no-invariants-only GFDL-1.1-no-invariants-or-later GFDL-1.1-only
        GFDL-1.1-or-later GFDL-1.2 GFDL-1.2-invariants-only GFDL-1.2-invariants-or-later GFDL-1.2-no-invariants-only
        GFDL-1.2-no-invariants-or-later GFDL-1.2-only GFDL-1.2-or-later GFDL-1.3 GFDL-1.3-invariants-only
        GFDL-1.3-invariants-or-later GFDL-1.3-no-invariants-only GFDL-1.3-no-invariants-or-later GFDL-1.3-only
        GFDL-1.3-or-later Giftware GL2PS Glide Glulxe GLWTPL gnuplot GPL-1.0 GPL-1.0+ GPL-1.0-only GPL-1.0-or-later GPL-2.0
        GPL-2.0+ GPL-2.0-only GPL-2.0-or-later GPL-2.0-with-autoconf-exception GPL-2.0-with-bison-exception
        GPL-2.0-with-classpath-exception GPL-2.0-with-font-exception GPL-2.0-with-GCC-exception GPL-3.0 GPL-3.0+
        GPL-3.0-only GPL-3.0-or-later GPL-3.0-with-autoconf-exception GPL-3.0-with-GCC-exception Graphics-Gems gSOAP-1.3b
        HaskellReport Hippocratic-2.1 HP-1986 HPND HPND-export-US HPND-Markus-Kuhn HPND-sell-variant
        HPND-sell-variant-MIT-disclaimer HTMLTIDY IBM-pibs ICU IEC-Code-Components-EULA IJG IJG-short ImageMagick iMatix
        Imlib2 Info-ZIP Inner-Net-2.0 Intel Intel-ACPI Interbase-1.0 IPA IPL-1.0 ISC Jam JasPer-2.0 JPL-image JPNIC JSON
        Kazlib Knuth-CTAN LAL-1.2 LAL-1.3 Latex2e Latex2e-translated-notice Leptonica LGPL-2.0 LGPL-2.0+ LGPL-2.0-only
        LGPL-2.0-or-later LGPL-2.1 LGPL-2.1+ LGPL-2.1-only LGPL-2.1-or-later LGPL-3.0 LGPL-3.0+ LGPL-3.0-only
        LGPL-3.0-or-later LGPLLR Libpng libpng-2.0 libselinux-1.0 libtiff libutil-David-Nugent LiLiQ-P-1.1 LiLiQ-R-1.1
        LiLiQ-Rplus-1.1 Linux-man-pages-1-para Linux-man-pages-copyleft Linux-man-pages-copyleft-2-para
        Linux-man-pages-copyleft-var Linux-OpenIB LOOP LPL-1.0 LPL-1.02 LPPL-1.0 LPPL-1.1 LPPL-1.2 LPPL-1.3a LPPL-1.3c
        LZMA-SDK-9.11-to-9.20 LZMA-SDK-9.22 MakeIndex Martin-Birgmeier metamail Minpack MirOS MIT MIT-0 MIT-advertising
        MIT-CMU MIT-enna MIT-feh MIT-Festival MIT-Modern-Variant MIT-open-group MIT-Wu MITNFA Motosoto mpi-permissive mpich2
        MPL-1.0 MPL-1.1 MPL-2.0 MPL-2.0-no-copyleft-exception mplus MS-LPL MS-PL MS-RL MTLL MulanPSL-1.0 MulanPSL-2.0
        Multics Mup NAIST-2003 NASA-1.3 Naumen NBPL-1.0 NCGL-UK-2.0 NCSA Net-SNMP NetCDF Newsletr NGPL NICTA-1.0 NIST-PD
        NIST-PD-fallback NIST-Software NLOD-1.0 NLOD-2.0 NLPL Nokia NOSL Noweb NPL-1.0 NPL-1.1 NPOSL-3.0 NRL NTP NTP-0 Nunit
        O-UDA-1.0 OCCT-PL OCLC-2.0 ODbL-1.0 ODC-By-1.0 OFFIS OFL-1.0 OFL-1.0-no-RFN OFL-1.0-RFN OFL-1.1 OFL-1.1-no-RFN
        OFL-1.1-RFN OGC-1.0 OGDL-Taiwan-1.0 OGL-Canada-2.0 OGL-UK-1.0 OGL-UK-2.0 OGL-UK-3.0 OGTSL OLDAP-1.1 OLDAP-1.2
        OLDAP-1.3 OLDAP-1.4 OLDAP-2.0 OLDAP-2.0.1 OLDAP-2.1 OLDAP-2.2 OLDAP-2.2.1 OLDAP-2.2.2 OLDAP-2.3 OLDAP-2.4 OLDAP-2.5
        OLDAP-2.6 OLDAP-2.7 OLDAP-2.8 OLFL-1.3 OML OpenPBS-2.3 OpenSSL OPL-1.0 OPL-UK-3.0 OPUBL-1.0 OSET-PL-2.1 OSL-1.0
        OSL-1.1 OSL-2.0 OSL-2.1 OSL-3.0 Parity-6.0.0 Parity-7.0.0 PDDL-1.0 PHP-3.0 PHP-3.01 Plexus
        PolyForm-Noncommercial-1.0.0 PolyForm-Small-Business-1.0.0 PostgreSQL PSF-2.0 psfrag psutils Python-2.0 Python-2.0.1
        Qhull QPL-1.0 QPL-1.0-INRIA-2004 Rdisc RHeCos-1.1 RPL-1.1 RPL-1.5 RPSL-1.0 RSA-MD RSCPL Ruby SAX-PD Saxpath SCEA
        SchemeReport Sendmail Sendmail-8.23 SGI-B-1.0 SGI-B-1.1 SGI-B-2.0 SGP4 SHL-0.5 SHL-0.51 SimPL-2.0 SISSL SISSL-1.2
        Sleepycat SMLNJ SMPPL SNIA snprintf Spencer-86 Spencer-94 Spencer-99 SPL-1.0 SSH-OpenSSH SSH-short SSPL-1.0
        StandardML-NJ SugarCRM-1.1.3 SunPro SWL Symlinks TAPR-OHL-1.0 TCL TCP-wrappers TermReadKey TMate TORQUE-1.1 TOSL
        TPDL TPL-1.0 TTWL TU-Berlin-1.0 TU-Berlin-2.0 UCAR UCL-1.0 Unicode-DFS-2015 Unicode-DFS-2016 Unicode-TOU UnixCrypt
        Unlicense UPL-1.0 Vim VOSTROM VSL-1.0 W3C W3C-19980720 W3C-20150513 w3m Watcom-1.0 Widget-Workshop Wsuipa WTFPL
        wxWindows X11 X11-distribute-modifications-variant Xdebug-1.03 Xerox Xfig XFree86-1.1 xinetd xlock Xnet xpp XSkat
        YPL-1.0 YPL-1.1 Zed Zend-2.0 Zimbra-1.3 Zimbra-1.4 Zlib zlib-acknowledgement ZPL-1.1 ZPL-2.0 ZPL-2.1 389-exception
        Asterisk-exception Autoconf-exception-2.0 Autoconf-exception-3.0 Autoconf-exception-generic Autoconf-exception-macro
        Bison-exception-2.2 Bootloader-exception Classpath-exception-2.0 CLISP-exception-2.0 cryptsetup-OpenSSL-exception
        DigiRule-FOSS-exception eCos-exception-2.0 Fawkes-Runtime-exception FLTK-exception Font-exception-2.0
        freertos-exception-2.0 GCC-exception-2.0 GCC-exception-3.1 GNAT-exception gnu-javamail-exception
        GPL-3.0-interface-exception GPL-3.0-linking-exception GPL-3.0-linking-source-exception GPL-CC-1.0
        GStreamer-exception-2005 GStreamer-exception-2008 i2p-gpl-java-exception KiCad-libraries-exception
        LGPL-3.0-linking-exception libpri-OpenH323-exception Libtool-exception Linux-syscall-note LLGPL LLVM-exception
        LZMA-exception mif-exception Nokia-Qt-exception-1.1 OCaml-LGPL-linking-exception OCCT-exception-1.0
        OpenJDK-assembly-exception-1.0 openvpn-openssl-exception PS-or-PDF-font-exception-20170817
        QPL-1.0-INRIA-2004-exception Qt-GPL-exception-1.0 Qt-LGPL-exception-1.1 Qwt-exception-1.0 SHL-2.0 SHL-2.1
        SWI-exception Swift-exception u-boot-exception-2.0 Universal-FOSS-exception-1.0 vsftpd-openssl-exception
        WxWindows-exception-3.1 x11vnc-openssl-exception
        IDS;
}
