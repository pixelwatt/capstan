---
title: "CAP-05 Accounts and contacts"
label: model:opus
---

<!-- A draft. It becomes a GitHub issue once a person has read it. See README.md in this folder. -->

## Build

The account and contact records, their tables, and the `Accounts` service behind `GET /me` and `PATCH /me`. An account maps to one WordPress user, and every account has a contact that holds its name and email.

## Read first

- `docs/specs/capstan-core.md`, section "Data model"
- `docs/specs/capstan-core.md`, section "Signup"
- `docs/specs/capstan-core.md`, section "Account states"
- `docs/specs/capstan-core.md`, section "Security requirements"
- `docs/specs/capstan-core.md`, section "Shared user accounts"
- `docs/specs/capstan-core.md`, section "Contacts"
- `contract/openapi/`, the route `capstan/v1 GET /me`
- `contract/openapi/`, the route `capstan/v1 PATCH /me`
- `contract/schemas/capstan/account.json`
- `contract/schemas/capstan/contact.json`
- `plugins/capstan/src/Contracts/Services/Accounts.php`

## Rules this brief is responsible for

Each one gets a test.

- [ ] Every record has a UUID, and no WordPress user ID appears in an answer.
- [ ] The generated login name is random, is never the email address and is never shown.
- [ ] The contact's name and email stay in step with the WordPress user.
- [ ] A frontend-only account has the `capstan_member` role, which has no `edit_posts` and no `upload_files`. It is sent away from wp-admin and never sees the admin bar.
- [ ] No account or profile route accepts a role or a capability.
- [ ] On multisite an account is a record on one site that points at a network user. Any user meta key carries the site's prefix.
- [ ] `PATCH /me` follows the contract's rule on versions: a change to a field someone else changed gets a 409 with both values.

## Not in this brief

- Signing up and signing in (CAP-06).
- Closing an account, `DELETE /me`.
- Changing an email address.

## Depends on

- CAP-03
