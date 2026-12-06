---
title: "CAP-03 Callers, the REST layer and the three start routes"
label: model:fable
---

<!-- A draft. It becomes a GitHub issue once a person has read it. See README.md in this folder. -->

## Build

`Callers` is implemented. A base for every REST route sets the caller from the WordPress session, calls one service method and turns the result or the exception into a response. On it sit the three routes every client starts with: discovery, the session and form tokens.

## Read first

- `contract/RULES.md`
- `contract/openapi/`, the route `capstan/v1 GET /discovery`
- `contract/openapi/`, the route `capstan/v1 GET /session`
- `contract/openapi/`, the route `capstan/v1 POST /form-tokens`
- `contract/schemas/common/error.json`
- `docs/specs/capstan-core.md`, section "Architecture rules"
- `docs/specs/capstan-core.md`, section "In WordPress"
- `docs/specs/capstan-core.md`, section "Cached pages"
- `plugins/capstan/src/Contracts/Callers.php`
- `plugins/capstan/src/Contracts/Services/Site.php`
- `plugins/capstan/src/Contracts/Exceptions/ContractException.php`

## Rules this brief is responsible for

Each one gets a test.

- [ ] Every registered route has a permission callback. A test walks the route table.
- [ ] A nonce is never treated as authorization.
- [ ] Each exception class becomes the contract's one error shape, with its status.
- [ ] `run_as()` restores the caller it replaced.
- [ ] It restores that caller when the callback throws, too. *(Added in drafting. Not in the spec.)*
- [ ] Discovery returns the mode, the base address, the contract version, the sign-in addresses, and the active addons with their API versions.
- [ ] A form token is short-lived, and a public page's HTML never holds one.
- [ ] An answer to a signed-in caller is sent with no-cache headers, as signed-in screens are. *(Added in drafting. Not in the spec.)*
- [ ] An answer to an anonymous caller carries no field the schema marks as private.

## Settle before building

- The error codes are not in the contract (`docs/design-notes.md`, note 4). Use the six in `Contracts/Exceptions/`, and say in the pull request that the contract's registry still needs them.

## Not in this brief

- Rate limits (CAP-04).
- Any route beyond the three.

## Depends on

- CAP-01
