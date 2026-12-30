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
 * writes nothing. The version comes from
 * COMPOSER_ROOT_VERSION (a leading "v" is dropped) and defaults to dev-main.
 */

// The only argument is the output file: an option or a second argument is a mistake, never a file name.
$arguments = array_slice($argv, 1);
if (count($arguments) > 1 || str_starts_with($arguments[0] ?? '', '-')) {
    fwrite(STDERR, "Usage: kcode sbom [<output>]\n");
    exit(2);
}

$root = getcwd();
if ($root === false) {
    throw new RuntimeException('Project directory unavailable.');
}

$read = static function (string $file): array {
    $json = file_get_contents($file);
    if ($json === false) {
        throw new RuntimeException($file . ' cannot be read.');
    }
    $data = json_decode($json, true, 512, JSON_THROW_ON_ERROR);

    return is_array($data) ? $data : throw new RuntimeException($file . ' is not a JSON object.');
};

$text = static fn(mixed $value): string => is_scalar($value) ? (string) $value : '';

$spdx = [];
foreach (preg_split('/\s+/', trim(spdxLicenseIds())) ?: [] as $id) {
    $spdx[strtolower($id)] = $id;
}

// CycloneDX accepts only listed SPDX identifiers as an id; any other declared license is kept as a name.
$licenses = static function (mixed $declared) use ($spdx, $text): array {
    $entries = [];
    foreach ((array) $declared as $value) {
        $license = trim($text($value));
        if ($license !== '') {
            $id = $spdx[strtolower($license)] ?? null;
            $entries[] = ['license' => $id !== null ? ['id' => $id] : ['name' => $license]];
        }
    }

    return $entries;
};

$purl = static fn(string $name, string $version): string => sprintf('pkg:composer/%s@%s', strtolower($name), str_replace('%3A', ':', rawurlencode($version)));

$property = static fn(string $name, string $value): array => ['name' => $name, 'value' => $value];

// The vendor and the package of a name in the vendor/package form the callers have checked.
$split = static function (string $name): array {
    $slash = strpos($name, '/');
    if ($slash === false) {
        throw new RuntimeException('A package name has no vendor: ' . $name);
    }

    return [substr($name, 0, $slash), substr($name, $slash + 1)];
};

$components = [];
$scopes = [];
$edges = [];
$unresolved = [];

// Adds the packages of one lock section and returns their references by lowercase package name.
$inventory = static function (array $packages, string $scope) use (&$components, &$scopes, $licenses, $purl, $property, $split, $text): array {
    $references = [];
    foreach ($packages as $package) {
        $package = (array) $package;
        $name = $text($package['name'] ?? '');
        $version = ltrim($text($package['version'] ?? ''), 'v');
        if (preg_match('~\A[A-Za-z0-9][A-Za-z0-9_.-]*/[A-Za-z0-9][A-Za-z0-9_.-]*\z~', $name) !== 1 || $version === '') {
            throw new RuntimeException('A locked package has no usable name or version.');
        }
        $reference = $purl($name, $version);
        $references[strtolower($name)] = $reference;
        $scopes[$reference][$scope] = true;
        if (isset($components[$reference])) {
            continue;
        }
        [$group, $short] = $split($name);
        $entry = ['type' => 'library', 'bom-ref' => $reference, 'group' => $group, 'name' => $short, 'version' => $version, 'scope' => 'excluded', 'purl' => $reference];
        $declared = $licenses($package['license'] ?? []);
        if ($declared !== []) {
            $entry['licenses'] = $declared;
        }
        $shasum = is_array($package['dist'] ?? null) ? $text($package['dist']['shasum'] ?? '') : '';
        if (preg_match('/\A[0-9a-fA-F]{40}\z/', $shasum) === 1) {
            $entry['hashes'] = [['alg' => 'SHA-1', 'content' => $shasum]];
        }
        // The exact commit, which a branch version such as dev-main does not name.
        foreach (['source' => 'sourceReference', 'dist' => 'distReference'] as $origin => $label) {
            $commit = is_array($package[$origin] ?? null) ? $text($package[$origin]['reference'] ?? '') : '';
            if ($commit !== '') {
                $entry['properties'][] = $property('cdx:composer:package:' . $label, $commit);
            }
        }
        $components[$reference] = $entry;
    }

    return $references;
};

// Links one requirement list to the packages of its own lock; a replaced or provided name leads to its provider.
$link = static function (string $from, mixed $requirements, array $references, array $providers) use (&$edges, &$unresolved): void {
    $edges[$from] ??= [];
    foreach (array_keys((array) $requirements) as $requirement) {
        $name = strtolower((string) $requirement);
        // Composer's platform packages (PHP, extensions, system libraries, Composer itself) are not components.
        if (preg_match('{\A(?:php(?:-64bit|-ipv6|-zts|-debug)?|hhvm|(?:ext|lib)-[a-z0-9](?:[_.-]?[a-z0-9]+)*|composer(?:-(?:plugin|runtime)-api)?)\z}', $name) === 1) {
            continue;
        }
        $targets = isset($references[$name]) ? [$references[$name]] : ($providers[$name] ?? []);
        if ($targets === []) {
            $unresolved[$from][] = $name;
        }
        foreach ((array) $targets as $target) {
            if (is_string($target) && $target !== $from) {
                $edges[$from][] = $target;
            }
        }
    }
};

$composer = $read($root . '/composer.json');
$lock = $read($root . '/composer.lock');
$version = ltrim(getenv('COMPOSER_ROOT_VERSION') ?: 'dev-main', 'v');
$name = $text($composer['name'] ?? '');
// A project without a package name has no package URL; the directory names it.
$named = preg_match('~\A[A-Za-z0-9][A-Za-z0-9_.-]*/[A-Za-z0-9][A-Za-z0-9_.-]*\z~', $name) === 1;
$self = $named ? $purl($name, $version) : 'root';

// Inventories one lock, by scope, and links its packages and the manifest that requires them. The owner is
// the component that answers for what the manifest replaces or provides.
$resolve = static function (array $sections, array $manifest, array $references, ?string $owner) use ($inventory, $link, $self, $text): void {
    $packages = [];
    foreach ($sections as $scope => $section) {
        $references += $inventory((array) $section, $scope);
        $packages = [...$packages, ...array_map(static fn(mixed $package): array => (array) $package, (array) $section)];
    }
    $providers = [];
    $offer = static function (array $package, ?string $provider) use (&$providers): void {
        foreach ([...array_keys((array) ($package['replace'] ?? [])), ...array_keys((array) ($package['provide'] ?? []))] as $provided) {
            if ($provider !== null) {
                $providers[strtolower((string) $provided)][] = $provider;
            }
        }
    };
    // Every locked package has a reference: $inventory gave one to each package of the sections.
    $reference = static fn(array $package): string => $text($references[strtolower($text($package['name']))]);
    foreach ($packages as $package) {
        $offer($package, $reference($package));
    }
    $offer($manifest, $owner);
    foreach ($packages as $package) {
        $link($reference($package), $package['require'] ?? [], $references, $providers);
    }
    $link($self, [...(array) ($manifest['require'] ?? []), ...(array) ($manifest['require-dev'] ?? [])], $references, $providers);
};

// The project itself answers for its own name and for what it replaces or provides.
$resolve(['runtime' => $lock['packages'] ?? [], 'development' => $lock['packages-dev'] ?? []], $composer, $named ? [strtolower($name) => $self] : [], $self);

// The toolchain is installed by kcode (ADR-010) and resolved on its own: a second lock, a second set of versions.
$toolchain = 'not-inventoried';
if (is_file($root . '/.kcode/composer.lock')) {
    $tools = $read($root . '/.kcode/composer.lock');
    // The manifest names the tools the project asks for; without it only the packages are known.
    $toolchain = is_file($root . '/.kcode/composer.json') ? 'inventoried' : 'inventoried-without-manifest';
    $resolve(
        ['toolchain' => [...(array) ($tools['packages'] ?? []), ...(array) ($tools['packages-dev'] ?? [])]],
        $toolchain === 'inventoried' ? $read($root . '/.kcode/composer.json') : [],
        [],
        null,
    );
}

$count = ['runtime' => 0, 'development' => 0, 'toolchain' => 0];
foreach ($components as $reference => $entry) {
    $found = array_keys($scopes[$reference]);
    // A package both locks hold is counted in each scope it is found in.
    foreach ($found as $scope) {
        ++$count[$scope];
    }
    $labels = array_map(static fn(string $scope): array => $property('kariricode:devkit:scope', $scope), $found);
    if (isset($scopes[$reference]['runtime'])) {
        $entry['scope'] = 'required';
    } elseif (isset($scopes[$reference]['development'])) {
        $labels[] = $property('cdx:composer:package:isDevRequirement', 'true');
    }
    foreach (array_unique($unresolved[$reference] ?? []) as $requirement) {
        $labels[] = $property('kariricode:devkit:unresolvedRequirement', $requirement);
    }
    $entry['properties'] = [...$labels, ...($entry['properties'] ?? [])];
    $components[$reference] = $entry;
}

if ($named) {
    [$group, $short] = $split($name);
    $main = ['type' => 'library', 'bom-ref' => $self, 'group' => $group, 'name' => $short, 'version' => $version, 'purl' => $self];
} else {
    $main = ['type' => 'library', 'bom-ref' => $self, 'name' => basename($root), 'version' => $version];
}
$main['licenses'] = $licenses($composer['license'] ?? []);
foreach (array_unique($unresolved[$self] ?? []) as $requirement) {
    $main['properties'][] = $property('kariricode:devkit:unresolvedRequirement', $requirement);
}

$dependencies = [];
$edgeCount = 0;
foreach ([$self, ...array_keys($components)] as $reference) {
    $targets = array_values(array_unique(array_filter($edges[$reference] ?? [], is_string(...))));
    sort($targets, SORT_STRING);
    $edgeCount += count($targets);
    $dependencies[] = ['ref' => $reference, 'dependsOn' => $targets];
}

// Unless the toolchain lock and its manifest were read, the tools the project asks for are not all known.
$incomplete = array_keys($unresolved);
if ($toolchain !== 'inventoried' && ! in_array($self, $incomplete, true)) {
    $incomplete[] = $self;
}
sort($incomplete, SORT_STRING);

$bytes = random_bytes(16);
$bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
$bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);

$bom = [
    'bomFormat' => 'CycloneDX',
    'specVersion' => '1.5',
    'serialNumber' => 'urn:uuid:' . vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4)),
    'version' => 1,
    'metadata' => [
        'timestamp' => gmdate('Y-m-d\TH:i:s\Z'),
        'tools' => ['components' => [['type' => 'application', 'author' => 'KaririCode', 'name' => 'kcode sbom']]],
        'component' => $main,
        'properties' => [$property('kariricode:devkit:toolchain', $toolchain)],
    ],
    'components' => array_values($components),
    'dependencies' => $dependencies,
];
if ($incomplete !== []) {
    $bom['compositions'] = [['aggregate' => 'incomplete', 'dependencies' => $incomplete]];
}

$output = $arguments[0] ?? 'sbom.cdx.json';
if (file_put_contents($output, json_encode($bom, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n") === false) {
    throw new RuntimeException('Cannot write SBOM: ' . $output);
}
fwrite(STDOUT, sprintf(
    "%s: %s %s, %d component(s) (%d runtime, %d development, %d toolchain), %d dependency edge(s), %d unresolved requirement(s)%s\n",
    $output,
    $named ? $name : basename($root),
    $version,
    count($components),
    $count['runtime'],
    $count['development'],
    $count['toolchain'],
    $edgeCount,
    array_sum(array_map(static fn(array $names): int => count(array_unique($names)), $unresolved)),
    $toolchain === 'inventoried' ? '' : ', toolchain ' . str_replace('-', ' ', $toolchain),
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
