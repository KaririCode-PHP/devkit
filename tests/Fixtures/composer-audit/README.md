# Composer audit reference locks

Locks written by Composer 2.8.12 (`composer update --no-install`) on 2026-12-08. They are stored as
`manifest.json` and `lock.json` so dependency scanners do not read them as this repository's own
dependencies; a test copies them to `composer.json` and `composer.lock` in a temporary project.

| Fixture | Locked packages | Expected audit result |
|---|---|---|
| clean | psr/log 3.0.2 | no finding |
| vulnerable | erusev/parsedown 1.6.4, paragonie/random_compat v1.4.3 | advisories for both packages, including CVE-2019-10905 and CVE-2018-1000162 |
| abandoned | fzaninotto/faker v1.9.2 | abandoned package, no advisory |
| mixed | erusev/parsedown 1.6.4, fzaninotto/faker v1.9.2 | advisories and one abandoned package |
| empty | none | no package to audit |

The abandoned flag is read from the lock. Advisories come from packagist.org when the test runs, so the
tests assert the advisories above are present and tolerate later ones.
