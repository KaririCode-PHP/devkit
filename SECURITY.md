# Security policy

## Supported versions

Security fixes target the latest stable release and the current development branch. Older releases are not guaranteed fixes; upgrade to the latest supported release. Check [Releases](https://github.com/KaririCode-PHP/devkit/releases) for the current stable version. Unreleased development builds are not supported production distributions.

## Reporting a vulnerability

Do not open a public issue containing vulnerability details, credentials, exploit material or affected customer data.

Use [private vulnerability reporting](https://github.com/KaririCode-PHP/devkit/security/advisories/new) if enabled. If the private form is unavailable, contact a repository maintainer privately through an independently verified channel and request a confidential reporting route before transmitting details. Never post sensitive information publicly to obtain a response. Availability and staffing of the private channel must be confirmed by maintainers before treating this policy as operational.

Include affected version or commit, affected component, impact, reproduction in an authorized isolated environment, prerequisites and any suggested remediation. Redact credentials, personal data and unrelated system details. Do not send live secrets or test systems without authorization.

## Coordinated response

The proposed maintainer process is documented in [Vulnerability response](docs/security/VULNERABILITY-RESPONSE.md). The objectives are acknowledgement within 7 calendar days and initial triage within 14 calendar days, subject to maintainer capacity; these are targets, not guaranteed service levels. Coordinate publication with the reporter, prioritizing active exploitation and user safety. Do not disclose identifying information without consent.

Security fixes should include regression tests and affected/fixed version guidance. Advisory publication and CVE assignment are conditional on applicability and maintainer review. No bounty, legal safe-harbor promise or blanket authorization to test third-party systems is offered.

Devkit checks reduce specific risks; neither a clean report nor a passing pipeline constitutes a security certification.
