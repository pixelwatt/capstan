---
title: "CAP-09 The event dispatcher and the audit log"
label: model:opus
---

<!-- A draft. It becomes a GitHub issue once a person has read it. See README.md in this folder. -->

## Build

`Dispatcher`, the one place services emit events, and the audit log that subscribes to it. Every event becomes an audit entry that says who, which org, which record and when. Events wait until their change is saved.

## Read first

- `docs/specs/capstan-core.md`, section "Architecture rules"
- `docs/specs/capstan-core.md`, section "Data model"
- `docs/specs/capstan-core.md`, section "Decisions to confirm"
- `docs/specs/capstan-core.md`, section "Cross-cutting requirements"
- `contract/registry/events.json`
- `contract/schemas/common/event.json`
- `contract/schemas/capstan/audit-entry.json`
- `plugins/capstan/src/Contracts/Dispatcher.php`

## Rules this brief is responsible for

Each one gets a test.

- [ ] Services emit only events named in `contract/registry/events.json`.
- [ ] The dispatcher refuses a name that is not there. *(Added in drafting. Not in the spec.)*
- [ ] An event has its own id, a name, a version number, the time, the acting account, the org and the record it concerns.
- [ ] Every event carries the caller that was current when it was emitted.
- [ ] Every event writes one audit entry.
- [ ] An audit entry never holds a secret, a token or a message body.
- [ ] An event is held until the change that caused it is saved. A change that is undone releases no event.
- [ ] The audit entry is written with the change. If it cannot be written, the change fails.
- [ ] Every other listener runs after the change is saved. One that throws is logged with the event's id, the rest still run, and the change stands.

## Not in this brief

- The `GET /audit` route and the audit screen.
- Notifications and activity, which subscribe later.

## Depends on

- CAP-01
