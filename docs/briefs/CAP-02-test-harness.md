---
title: "CAP-02 Test harness: WordPress tests, the test addon and the contract tests in CI"
label: model:opus
---

<!-- A draft. It becomes a GitHub issue once a person has read it. See README.md in this folder. -->

## Build

The integration suite that runs inside WordPress, on a single site and on multisite. The test addon gains the two things `contract/tests/README.md` asks for: callers and a reset. CI runs the integration suite across PHP and WordPress versions, and runs the contract tests against the WordPress it starts.

## Read first

- `docs/specs/capstan-core.md`, section "Testing on multisite"
- `docs/specs/capstan-core.md`, section "Licence, distribution and requirements"
- `docs/specs/capstan-core.md`, section "Denial tests"
- `contract/tests/README.md`
- `docs/README.md`
- `.wp-env.json`

## Rules this brief is responsible for

Each one gets a test.

- [ ] The suite runs once on a single site and once on multisite, where a second site exists.
- [ ] CI runs it on every PHP version from 8.1 to the newest, and on WordPress 7.0 and the two newest releases.
- [ ] The reset puts the site back to a known set of records before a run.
- [ ] The contract tests run in CI against the same WordPress, and a failure fails the build.
- [ ] Each later brief adds the callers and records it introduces. This brief builds the mechanism and whatever exists so far.

## Settle before building

- The test addon creates callers and resets records, so it must never run on a live site. Neither the spec nor the contract says how that is prevented. Propose a guard, such as refusing to load unless WordPress reports a local or development environment.

## Not in this brief

- Browser tests. They arrive with CAP-12.

## Depends on

- CAP-01
