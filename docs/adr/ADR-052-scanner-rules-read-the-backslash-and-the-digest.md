# ADR-052: Scanner rules read a leading backslash and follow a range digest

**Status:** Accepted
**Date:** 2027-01-01

## Context

Semgrep and OpenGrep run the PHP rules of `kcode security:scan`. Issue
[#123](https://github.com/KaririCode-PHP/devkit/issues/123) kept two gaps of these rules open:

- Semgrep does not see `\md5($password)` in the pattern `md5($PASSWORD)`, and OpenGrep does. Style fixers write that
  backslash before each native function of a project. Of the 21 insecure lines that the corpus now holds in this form,
  Semgrep reported one.
- The exception of [ADR-043](ADR-043-pwned-passwords-range-query.md) left out the digest of a salted password, which the
  service does not know, and a digest that the method also stores, returns or compares with a stored one.

## Decision

**The backslash.** A rule names a native function or constant with a metavariable and a regular expression in which the
backslash is optional. Both engines read that alike, in any combination, and a function of another namespace does not
match.

**The range query.** The exception keeps the conditions of ADR-043 and gets three more. They narrow it, so what fails one
is reported, on the line of `sha1()`:

- The password stands alone: a variable, a property, an array element or a method call whose arguments hold no variable,
  perhaps cast to a string. A concatenation, an interpolated string and the result of a function are no password that the
  service knows.
- `substr($hash, 0, 5)` follows in the block that holds the statement.
- No later statement of that block uses the variable for anything else. It may read `substr($hash, 0, 5)` and
  `substr($hash, 5)`, compare the variable with a concatenation such as `$prefix . $rest`, also with `hash_equals()`, and
  clear it with `unset()` or `sodium_memzero()`. After `[$hash, $count] = …;` the variable holds a line of the answer, and
  its uses are not read.

The maintainer approved this change of the scanner on 2027-01-01.

## Consequences

- Semgrep 1.188.0 and OpenGrep 2.2.0 report the same 79 lines of the corpus; the rules of 2.0.0 gave 51 with Semgrep.
- On 12,768 PHP files of DevKit, Authenticator and the dependencies of DevKit and Logging, both engines kept every
  finding, took no longer and gave no new error. Semgrep found one call more, an `\unserialize()` that OpenGrep reported
  before.
- A project that writes the backslash can get findings that `semgrep` did not report. `kariricode/authenticator`, which
  makes the range query, stays without a finding.
- Known misses: the rest of the digest when the method stores `substr($hash, 5)`, a use after the block that holds the
  statement, and a name in a string, such as `compact('hash')`. The corpus pins the first two.
- Known false alarms: a query in another form. Neither engine reads `list($hash, $count) = …;` in a pattern, and a
  comparison with `"{$prefix}{$rest}"` is no concatenation. Write `[$hash, $count] = …;` and `$prefix . $rest`.
- A sequence of statements with a metavariable in place of `sha1`, or with the function around it, compares the statements
  of a method with each other. A method of 300 blocks then reached the time limit, which makes a scan incomplete.
  `tests/security-opengrep-real.php` scans such a method.

## Alternatives considered

- **Write each pattern twice, with and without the backslash:** a call in a call needs four, and Semgrep skips a file when
  the only name that a rule looks for carries the backslash.
- **Report the statement that uses the digest:** it names the place, but one digest would give several findings, and the
  rule is about the digest.
- **Drop the exception:** it would report the check that ASVS 5.0 V6.2.12 asks for.
