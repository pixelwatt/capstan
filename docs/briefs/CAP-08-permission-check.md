---
title: "CAP-08 The permission check, capabilities and roles"
label: model:fable
---

<!-- A draft. It becomes a GitHub issue once a person has read it. See README.md in this folder. -->

## Build

`Access::can()`, the one function that decides every access question. Capabilities and built-in roles are registered as data, and Capstan registers its own from the contract's registry. `capstan_manage` is the site-level capability, and `map_meta_cap` calls the same function.

## Read first

- `docs/specs/capstan-core.md`, section "Permissions"
- `docs/specs/capstan-core.md`, section "The model"
- `docs/specs/capstan-core.md`, section "Rules"
- `docs/specs/capstan-core.md`, section "Built-in roles"
- `docs/specs/capstan-core.md`, section "In WordPress"
- `docs/specs/capstan-core.md`, section "Denial tests"
- `contract/registry/capabilities.json`
- `contract/registry/roles.json`
- `contract/RULES.md`
- `plugins/capstan/src/Contracts/Access.php`
- `plugins/capstan/src/Contracts/Registration/Capability.php`
- `plugins/capstan/src/Contracts/Registration/Role.php`

## Rules this brief is responsible for

Each one gets a test.

- [ ] Every access decision goes through `can()`. `map_meta_cap` and every permission callback call it and nothing else.
- [ ] A pending or suspended membership grants nothing.
- [ ] An unverified or locked account is refused everything except its own status screens.
- [ ] A binding scoped to one record grants nothing on the org's other records.
- [ ] An expired binding, or a removed or suspended membership, is refused on the very next request.
- [ ] A member of org A is refused on org B, including when org B's id is inside the request body.
- [ ] An account with `capstan_manage` passes every org check. Administrators have it by default, and it can be granted to other WordPress roles.
- [ ] Access only adds up. There are no deny rules, and no hook or callback can grant access.
- [ ] A new capability reaches nobody until a built-in role includes it.
- [ ] Capstan's registered capabilities and roles match `contract/registry/` exactly. A test compares them.
- [ ] A deactivated addon's capabilities stay stored and grant nothing.

## Not in this brief

- Assigning roles to members. That is in the members briefs.
- The generated denial tests for routes that do not exist yet. Each later brief adds its own.

## Depends on

- CAP-05
- CAP-07
