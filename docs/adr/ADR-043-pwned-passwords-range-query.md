# ADR-043: A Pwned Passwords range query is not a stored password hash

**Status:** Accepted — amended by [ADR-052](ADR-052-scanner-rules-read-the-backslash-and-the-digest.md): the password stands alone, and the block uses the digest for nothing else
**Date:** 2026-12-28

## Context

The `kcode.php.weak-password-hash` rule reports `md5()`, `sha1()` and `hash()` with a fast algorithm when the
name of their argument says that it is a password. A password stored that way is quickly guessed.

ASVS 5.0 V6.2.12 asks an application to check a new password against a set of breached passwords. The range
API of [Pwned Passwords](https://haveibeenpwned.com/API/v3#PwnedPasswords) does that without the password:
the caller sends the first five hexadecimal digits of its SHA-1 and compares the rest with the answer. The API
takes the first digits of a SHA-1 or an NTLM digest, so a stronger one is not a choice, and the digest is not
stored. The rule reports this call too, at severity `high`, so
`kariricode/authenticator`, which implements the check, cannot pass the security gate. The policy of
[ADR-017](ADR-017-fail-closed-security-policy.md) has no exception by design, and renaming the variable would
hide the call instead of deciding on it. The defect is in the rule.

## Decision

The rule leaves out `sha1()` when all of these hold:

- the class declares a constant, typed or not, whose value is exactly `https://api.pwnedpasswords.com/range/`;
- the method assigns `strtoupper(sha1($password))` to a variable, in a statement that does nothing else, and
  no later statement `$variable = …;` replaces the digest;
- the same method then cuts the first five digits of that variable with `substr($variable, 0, 5)`.

Here `$password` stands for any expression that the rule reads as a password. A salted one, such as
`sha1($salt . $password)`, is left out too when the rest holds, although it is no range query.

The exception is that statement, not the class or the method around it: a `sha1()` of the same password in
any other form is treated there as in any other class, and so is a digest that the statement also gives to a
property, an array element or a call. Everything else about the rule stays: `md5()` and `hash()` are reported
in that class as well, and so is a `sha1()` whose digest is not cut.

## Consequences

- `kariricode/authenticator` keeps the check of ASVS V6.2.12, and no finding is waived.
- The labeled corpus pins both sides, with Semgrep and with OpenGrep: five range queries that are silent, and
  eleven other uses that are still reported, nine of them in a class that declares the address.
- A real query in another form stays reported: a method that assigns the variable again, for example to keep only
  the rest of the digest, or that fills it in two branches.
- The remaining risk is a method that cuts the five digits of a variable and also stores the whole digest from
  it, whether or not the digits reach the API. The rule does not follow where the value goes; the corpus
  records that case as a known miss. For the same reason the rule does not see that the variable gets another
  value by destructuring, by `.=`, by reference, or inside a condition or another assignment. Reading
  destructuring would report the usual `[$hash, $count] = explode(':', $line)` of the answer.
- The maintainer approved this change of the scanner on 2026-12-28. Another protocol that fixes a fast digest
  needs its own decision.
