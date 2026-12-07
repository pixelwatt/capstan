---
title: "CAP-07 Organizations, memberships and role bindings: storage"
label: model:opus
---

<!-- A draft. It becomes a GitHub issue once a person has read it. See README.md in this folder. -->

## Build

The tables and the storage classes for organizations, memberships, roles and role bindings. No route and no permission decision is here: this is what CAP-08 and CAP-10 read and write.

## Read first

- `docs/specs/capstan-core.md`, section "Data model"
- `docs/specs/capstan-core.md`, section "The model"
- `docs/specs/capstan-core.md`, section "Rules"
- `docs/specs/capstan-core.md`, section "Built-in roles"
- `docs/specs/capstan-core.md`, section "Multisite"
- `contract/schemas/capstan/organization.json`
- `contract/schemas/capstan/membership.json`
- `contract/schemas/capstan/role-binding.json`
- `contract/registry/roles.json`

## Rules this brief is responsible for

Each one gets a test.

- [ ] An org's status is one of active, suspended, archived or deleted. There is no pending org: a proposed org is a request.
- [ ] A membership's status is one of pending, active, suspended or removed.
- [ ] A role binding belongs to a membership and is scoped to an org or to one record, with an optional expiry.
- [ ] Structured values are stored as JSON, never as serialized PHP, and times are stored in UTC.
- [ ] Only these storage classes touch these tables.
- [ ] The tables are created by a numbered upgrade step from CAP-01, per site.

## Not in this brief

- Locations, social accounts and the EIN's rules.
- Any route.

## Depends on

- CAP-01
