---
title: "CAP-10 Reading organizations, and the orgs on GET /me"
label: model:opus
---

<!-- A draft. It becomes a GitHub issue once a person has read it. See README.md in this folder. -->

## Build

The read side of `Orgs`: one org, and the list of the caller's orgs. `GET /me` gains the caller's orgs with their roles and capabilities, and every org sent to a signed-in caller carries its `can` object.

## Read first

- `contract/RULES.md`
- `contract/openapi/`, the route `capstan/v1 GET /orgs/{id}`
- `contract/openapi/`, the route `capstan/v1 GET /orgs`
- `contract/openapi/`, the route `capstan/v1 GET /me`
- `contract/schemas/capstan/organization.json`
- `docs/specs/capstan-core.md`, section "Organizations and membership"
- `docs/specs/capstan-core.md`, section "Suspending, archiving and deleting an org"
- `docs/specs/capstan-core.md`, section "EIN"
- `docs/specs/capstan-core.md`, section "Contact email"
- `plugins/capstan/src/Contracts/Services/Orgs.php`

## Rules this brief is responsible for

Each one gets a test.

- [ ] An anonymous caller gets only the fields the schema marks as public. The EIN is never among them.
- [ ] An org that is not active answers 404 to nobody signed in and to a signed-in person who is not a member.
- [ ] A member of a suspended org reads it, and its `can` object allows nothing. A member of an archived or deleted org gets 404.
- [ ] A site admin reads every org.
- [ ] `GET /orgs` and `GET /me` list the caller's active and suspended orgs, and leave out archived and deleted ones.
- [ ] A record sent to a signed-in caller lists what that caller may do with it.
- [ ] `GET /me` lists the caller's orgs with their roles and capabilities.
- [ ] Lists answer with items and a cursor, take at most 100 at a time, and support syncing with deleted stubs.
- [ ] A contact email that is not shown publicly is left out of a public answer, not sent as null.

## Not in this brief

- Changing an org, and its locations.
- Creating an org as an admin, `POST /orgs`.

## Depends on

- CAP-08
- CAP-09
