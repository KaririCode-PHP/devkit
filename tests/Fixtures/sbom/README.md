# SBOM reference project

A hand-written Composer project for the dependency inventory (`kcode sbom`) and the dependency and
license review (`kcode security:dependencies`). The files are stored as `manifest.json`, `lock.json`,
`toolchain-manifest.json` and `toolchain-lock.json` so dependency scanners do not read them as this
repository's own dependencies; a test copies them to `composer.json`, `composer.lock`,
`.kcode/composer.json` and `.kcode/composer.lock` of a temporary project. No package exists: every
name is in the `fixture/` namespace and every reference is the SHA-1 of `name@version`.

| Package | Lock section | Declared license | What it exercises |
|---|---|---|---|
| fixture/http v2.1.0 | packages | MIT | Dist SHA-1; requirements on a platform package, a replaced name, a branch version and a name in another spelling |
| fixture/uri 1.4.2 | packages | MIT, Apache-2.0 | Two licenses; replaces `fixture/legacy-uri` |
| fixture/logger 1.0.0 | packages | BSD-3-Clause | Provides `fixture/log-implementation`; requires `fixture/missing`, which no package satisfies |
| fixture/branch dev-feature/login | packages | none | Branch version that needs encoding; missing license |
| fixture/closed 3.0.0 | packages | proprietary | License text that is not an SPDX identifier |
| Fixture/Legacy 1.0.0 | packages | mit | Name and license in another letter case |
| fixture/test-kit 1.2.0 | packages-dev | MIT | Development package requiring a runtime package |
| fixture/assert 1.0.1 | packages-dev and toolchain | GPL-3.0-or-later | One version in two locks: one component, two scopes |
| fixture/analyser 1.0.0 | toolchain | MIT | Tool requiring `fixture/uri ^2.0` |
| fixture/uri 2.0.0 | toolchain | MIT | One name at two versions in two locks: two components |

The project `fixture/shop` declares the license `proprietary` and requires `php`, `ext-json`,
`fixture/http`, `fixture/log-implementation` and, for development, `fixture/test-kit`. The expected
inventory is 10 components (6 runtime, 2 development, 3 toolchain), 12 dependency edges and one
unresolved requirement.
