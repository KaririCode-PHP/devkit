# ADR-036: Owner-governed Composer audit transport

**Status:** Accepted
**Date:** 2026-12-25

## Context

An isolated Composer audit cannot rely on ambient proxy configuration. A
network failure is not a successful dependency audit. The owner needs a
declarative, authenticated transport without weakening provider admission.

## Decision

Extend SPEC-008 with security configuration 1.1. Keep 1.0 and its evidence
encoding unchanged. An explicit direct or narrowly validated proxy endpoint
is required in 1.1. Bind it into the configuration digest under SPEC-011.
Only the official Composer audit adapters receive the explicit network
transport under SPEC-014; no ambient credentials or TLS overrides are
inherited. Direct-only standalone SCA remains unchanged.

## Consequences

The same owner configuration is required to verify release and assurance
evidence. Transport configuration is not a network authorization grant.
A proxy-only integration test must use an authorized reachable endpoint;
mock checks cannot establish successful advisory retrieval.

## Alternatives

Ambient environment inheritance is rejected because it is neither owner-bound
nor reproducible. Unverified advisory caches cannot replace live security
provider evidence.
