# Configurator pilot

A read-only check that `kariricode/configurator` keeps a sealed configuration isolated. The maintainer can
have its observations signed and assessed. An admission here covers the one obligation below; it is not an
ARFA level and not a release approval.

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
- `admit.php` assesses one signed observation: exit 0 admitted, 1 rejected, 2 inconclusive.
- `component-catalog.json` and `policy-proposal.json` are the inputs of the
  [policy preflight](../../../docs/spec/EXPERIMENT-ARCHITECTURE-PREFLIGHT.md).
- `pins.sha256` and `<revision>.locks.sha256` hold the digests the workflow checks before it runs anything.
- `baseline.local.json` and `candidate.local.json` are receipts of a local run, the fixtures of
  `ConfiguratorPilotTest`.

A change to the oracle needs a new verifier digest in the policy and new pins.

## Run

The workflow `.github/workflows/configurator-pilot.yml` runs by hand on `main`:

1. `observe` runs the oracle in containers and uploads the receipts and the observations.
2. `attest` signs the digests that `observe` computed. It is the only job with a token that may sign, and it
   runs no code of either project.
3. `assess` verifies the signature with the pinned GitHub CLI and runs the gate. It also checks that changed
   bytes, another signer and another policy are held back.

Without the `policy-sha256` input only the first job runs, and nothing is signed. In an observation,
`environmentSha256` is the digest of the PHP image and `lockSha256` the digest of the Configurator's
`composer.lock`.

## Approve and sign

1. Once, create the environment `configurator-attestation` in the repository settings and add the required
   reviewers. If it does not exist, GitHub creates it without reviewers and the job does not wait.
2. Review the policy, the oracle and the pins, and compute the digest from your own checkout:

   ```sh
   sha256sum tests/experiments/configurator-pilot/policy-proposal.json
   ```

3. Start the workflow on `main` with that digest as `policy-sha256`, and approve the `attest` job.

## Limits

- The oracle runs in the process of the candidate. A candidate that prints a passing receipt and exits 0 is
  reported as `observed`, and a signature does not change that. The result is evidence only for a revision
  whose code was reviewed.
- The signature proves which workflow and commit produced the observation, not that the observation is right.
- Whoever can start the workflow can compute the policy digest. The approval by a person comes from the
  reviewers of the environment.
