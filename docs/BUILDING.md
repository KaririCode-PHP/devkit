# Building `kcode.phar`

[Handbook](README.md) · [Releases](RELEASES.md)

PHP 8.4+ with Phar and zlib, Composer 2.x for builds and contributor tests, optional `make`. PHAR creation requires `phar.readonly=0`; reading a PHAR at run time does not.

```bash
composer install --no-interaction --prefer-dist --optimize-autoloader --no-scripts
php bin/kcode init
php bin/kcode quality
php -d phar.readonly=0 bin/build-phar.php
php build/kcode.phar --version
php build/kcode.phar --help
```

Alternatively use `make install`, `make quality`, `make build`, `make verify` and `make self-test`. `make release` prepares and verifies a local artifact; it does not publish it.

## Update a lock

Both locks are committed since 1.16.1 ([ADR-046](adr/ADR-046-committed-locks.md)). Update one in a change of its own, and run the gates with it. For `composer.lock`, run `composer update`. For `devkit.lock`, set the new exact versions in `devkit.php`, then:

```bash
rm devkit.lock
php bin/kcode init --lock
```

Without the file, `kcode init` resolves the dependencies of the tools again; with it, they stay the ones it names.

## Archive contents

The native builder (`bin/build-phar.php`) adds the PHP classes under `src/`, `bin/kcode`, `LICENSE` and an inline PSR-4 autoloader, and compresses the files with GZ. Since 1.3.0 it also adds the allowlisted files of `resources/quality`, which are the scripts of the shared checks and, since 1.14.0, the first-party PHPStan extension for cognitive complexity, and every Python script of `resources/evidence`. Since 1.4.0 it also adds the two Semgrep rule files of `resources/security`, which `kcode security:scan` uses, and since 1.14.2 the provenance record of [ADR-041](adr/ADR-041-public-valkey-catalog-provenance.md). Since 1.5.0 it also adds the Agent Skill `resources/agents/kcode/SKILL.md`, which `kcode agent:skill` prints. Since 1.6.0 it also adds the specification manifest and its pin from `resources/specification`, which `kcode complexity` and `kcode spec:check` read. The build packages only the required official Contract exception interfaces and their license; running the finished PHAR does not require Composer or a neighboring vendor directory. Tool dependencies are not bundled: the `.kcode/vendor` of the target project is provisioned at run time. `box.json` is left from the Box-based build that the native builder replaced; no script or workflow reads it.

```mermaid
flowchart LR
    A["Reviewed source and resources"] --> B["Native builder"]
    B --> C["build/kcode.phar"]
    C --> D["Help, version, init, migrate dry run"]
    C --> E["Secret scan and evidence self-tests"]
    D --> F["Verified candidate"]
    E --> F
```

```bash
php -r 'echo (new Phar("build/kcode.phar"))->getSignature()["hash"], PHP_EOL;'
sha256sum build/kcode.phar
php build/kcode.phar init
php build/kcode.phar migrate --dry-run
php build/kcode.phar --no-docker secret:scan --self-test
php build/kcode.phar --no-docker evidence self-test
```

The PHAR job of [CI](CI.md#workflows-of-this-repository) compiles the archive with the same command and smoke-tests it.

The internal PHAR signature checks archive integrity but is not independent publisher authentication. Compare the SHA-256 of a downloaded PHAR against trusted release metadata. That digest belongs to the bytes the release workflow built: no reproducible build is claimed, so a local build of the same tag can have another digest. If a tool is missing, provision the target project rather than adding binaries to the archive. If creation fails, use `-d phar.readonly=0` for building only.

Version constant: `src/Core/Devkit.php`. The version `make` displays comes from Git tags; the two may differ during development. Follow [release sequencing](RELEASES.md).
