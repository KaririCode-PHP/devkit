# SPEC-013: Security regression and vulnerability disclosure

Version: draft 0.2. Essential P0 disclosure guidance and regression.

| ID | Requirement | Acceptance |
|---|---|---|
| RG-01 | Dependency-free Linux PHP 8.4+ integration preflight | Run tests/security-regression.php; nonzero on failure |
| RG-02 | Synthetic provider traverses admission, execution, finding, policy and evidence | Clean and blocking cases |
| RG-03 | Missing, denied, malformed, incomplete or duplicate report never passes | Negative fixture matrix |
| RG-04 | Wrong digest, forged decision and changed run are rejected | Evidence negative fixtures |
| RG-05 | Existing CI runs preflight before dependency install; no new workflow | Inspect workflow and actual run |
| VD-01 | Public security policy and private-report guidance | Root SECURITY.md and README link |
| VD-02 | Triage, remediation, coordinated disclosure and regression process | Maintainer review of process |
| VD-03 | Confirm private reporting, confidential fallback and staffing | Maintainer operational responsibility; not a software gate |
| RG-06 | Full P0 closure with measured evidence and compatibility | See security regression closure gates |

See [Security regression](../security/SECURITY-REGRESSION.md), [Vulnerability response](../security/VULNERABILITY-RESPONSE.md) and [Security policy](../../SECURITY.md). No scanner, reporting-channel activation, release or signature is implied. Revised P0 acceptance follows the closing CI gates.
