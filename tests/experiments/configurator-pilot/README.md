# Configurator pilot

A read-only check that `kariricode/configurator` keeps a sealed configuration isolated. It produces an
unsigned observation. It is not an admission or an ARFA level assessment.

The only obligation is `KC-CFG-SEALED-ALIASES-01`: the caller cannot change a sealed value through the input
it passed or through a value a getter returned. Processors, validators, custom merges, Fibers, arbitrary
objects and writes after the seal are out of scope.

| Role | Revision of the Configurator | Expected |
|---|---|---|
| Baseline | `d2faf3275c6a1c7b2213aa1fb21c45cda8914f1d` | fails the 10 checks: `disproven` |
| Candidate | `2332b664bcbbbba85c5d290a7209ca00f81725d5`, the merge of #18 | passes the 10 checks: `observed` |

## Files

- `sealed-snapshot.php` is the oracle, verifier `configurator-sealed-snapshot-2`.
- `build-observation.sh` turns the receipt of a run into an
  [observation of schema 0.1](../../../docs/schema/architecture-observation-0.1.schema.json). A timeout, a
  crash or an unexpected receipt gives `unknown`.
- `component-catalog.json` and `policy-proposal.json` are the inputs of the
  [policy preflight](../../../docs/spec/EXPERIMENT-ARCHITECTURE-PREFLIGHT.md).
- `pins.sha256` and `<revision>.locks.sha256` hold the digests the workflow checks before it runs anything.
- `baseline.local.json` and `candidate.local.json` are receipts of a local run, the fixtures of
  `ConfiguratorPilotTest`.

A change to the oracle needs a new verifier digest in the policy and new pins.

## Run

The workflow `.github/workflows/configurator-pilot.yml` runs by hand on `main`. It uploads the receipts and
the observations, and signs nothing. In an observation, `environmentSha256` is the digest of the PHP image
and `lockSha256` the digest of the Configurator's `composer.lock`.

## Limits

- The oracle runs in the process of the candidate. A candidate that prints a passing receipt and exits 0 is
  reported as `observed`. The result is evidence only for a revision whose code was reviewed.
- No job attests the observations. Before one does, the maintainer has to approve the pins and the workflow
  that signs. That job must not run the candidate.
