# Building kcode.phar

[Handbook](README.md) · [Releases](RELEASES.md)

PHP 8.4+ with Phar and zlib, Composer 2.x for contributor tests, optional make. PHAR creation requires phar.readonly=0, runtime reading does not.

```bash
composer install --no-interaction --prefer-dist --optimize-autoloader --no-scripts
php bin/kcode init
php bin/kcode quality
php -d phar.readonly=0 bin/build-phar.php
php build/kcode.phar --version
php build/kcode.phar --help
```

Alternatively use make install, make quality, make build, make verify and make self-test. make release prepares and verifies a local artifact; it does not publish it.

## Archive contents

The native builder bundles src/ PHP classes, bin/kcode, LICENSE, an inline PSR-4 autoloader and GZ compression. Development builds also include allowlisted resources/quality and resources/evidence scripts. **Tool dependencies are not bundled.** The target project's .kcode/vendor is provisioned at runtime.

```mermaid
flowchart LR
    A["Reviewed source and resources"] --> B["Native builder"]
    B --> C["build/kcode.phar"]
    C --> D["Help, version, init, migrate dry run"]
    C --> E["Development evidence self-test"]
    D --> F["Verified candidate"]
    E --> F
```

```bash
php -r 'echo (new Phar("build/kcode.phar"))->getSignature()["hash"], PHP_EOL;'
sha256sum build/kcode.phar
php build/kcode.phar init
php build/kcode.phar migrate --dry-run
# Development builds only:
php build/kcode.phar --no-docker secret:scan --self-test
php build/kcode.phar --no-docker evidence self-test
```

The internal PHAR signature checks archive integrity but is not independent publisher authentication. Compare SHA-256 against trusted release metadata. If a tool is missing, provision the target project rather than adding binaries to the archive. If creation fails, use -d phar.readonly=0 for building only.

Version constant: src/Core/Devkit.php. Make's displayed version comes from Git tags; these may differ during development. Follow [release sequencing](RELEASES.md).
