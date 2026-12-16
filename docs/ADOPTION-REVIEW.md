# Adoption exercise pilot (unreleased)

Use an adoption exercise to find friction in a project's README, examples and
first change. The three profiles set different tasks, not different estimates
of intelligence. Run each in a fresh session, with the same pinned checkout,
prerequisites and time budget. Agents are proxies for early feedback, not
substitutes for observing developers.

## Try it with checkout

Keep [the scenario](../examples/adoption-review/checkout.json) with the reviewer.
Print a task packet and pass **only its output** to the participant. The
packet omits expected output. Repeat with `mid` and `senior`.

```sh
kcode adoption:review plan examples/adoption-review/checkout.json junior
```

The participant starts at the README. Ask them to record each command and
its result, where they needed help, and file/line references for conclusions.
Ask the mid-level participant to make changes only in a disposable checkout.
Take the baseline capture before editing. Save the observed command, exit
code and stdout as JSON with the packet's identity:

```json
{
  "version": 1,
  "scenario": "kariricode-checkout",
  "revision": "cdbcc39d25588a6c0cce8c560ab9204ea4628695",
  "profile": "junior",
  "run": {
    "command": ["php", "demo/checkout.php"],
    "exit": 0,
    "stdout": "paid 2500\nreplayed 2500\nconflict -\n"
  }
}
```

```sh
kcode adoption:review check examples/adoption-review/checkout.json junior evidence.json
```

The command returns 0 on a match, 1 on a command/exit/stdout mismatch, and
2 on invalid inputs or mismatched identity. It reads local JSON, prints JSON,
and never runs a submitted command or calls a model. It does not attest that
the observation came from the stated commit, grade explanations, or confer
release approval. Capture stdout and the exit code independently of the agent
when provenance matters. Review qualitative findings against source and
tests. Do not submit environment variables, secrets, or raw production data.

To calibrate a scenario, compare a known-good observation and a deliberately
wrong expectation. A control that cannot tell them apart should not be used.
For checkout, match the normal three decisions, then expect a second
`paid` where the demo reports `replayed`. The baseline should match and
the negative control should report a stdout mismatch. Separately, repeat a
purchase above a subsequently lowered limit in the same SQLite database:
the current input validation may block receipt recovery without duplicating
a debit. Record the state before and after rather than treating a printed
status as proof of committed writes.

### Pilot observations

On the pinned checkout, the CLI comparison matched the three recorded
decisions. Replacing the expected replay with a second `paid` produced
`mismatches: ["stdout"]`. A separate probe in a disposable copy bought four
units at 1,000 cents each under a ceiling of 100. The retry returned
`replayed 4000`. In a second process using the same SQLite file, lowering
the ceiling to three caused both the historical retry and a new four-unit
request to be rejected before settlement. A new three-unit request reached
the business rule and returned `out_of_stock`. The state remained one unit
of stock, 1,000 cents of wallet balance, and one receipt. This tests a local
validation-order issue, not remote payment or recovery under production load.

This is an opt-in review aid, not a new CI gate. A project supplies its own
scenario and human review criteria. The existing [DevKit agent interfaces](AI-AGENTS.md)
can run trusted, project-owned checks; there is no new agent runner or provider.
