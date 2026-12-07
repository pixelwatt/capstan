---
title: "CAP-11 Requests: the approval queue and the new organization request"
label: model:fable
---

<!-- A draft. It becomes a GitHub issue once a person has read it. See README.md in this folder. -->

## Build

The request record and the `Requests` service: save a draft, change it, submit it, cancel it, and approve or reject it. Request types are registered, and Capstan registers the first, `capstan.new_org`. No org exists until approval. Approval creates it as active, makes the requester its first member and gives that member the org manager role.

## Read first

- `docs/specs/capstan-core.md`, section "Approvals"
- `docs/specs/capstan-core.md`, section "How an organization is created"
- `docs/specs/capstan-core.md`, section "How a person becomes a member"
- `docs/specs/capstan-core.md`, section "Built-in roles"
- `contract/RULES.md`
- `contract/openapi/`, the route `capstan/v1 POST /requests`
- `contract/openapi/`, the route `capstan/v1 GET /requests`
- `contract/openapi/`, the route `capstan/v1 GET /requests/{id}`
- `contract/openapi/`, the route `capstan/v1 PATCH /requests/{id}`
- `contract/openapi/`, the route `capstan/v1 POST /requests/{id}/submit`
- `contract/openapi/`, the route `capstan/v1 POST /requests/{id}/cancel`
- `contract/openapi/`, the route `capstan/v1 POST /requests/{id}/approve`
- `contract/openapi/`, the route `capstan/v1 POST /requests/{id}/reject`
- `contract/registry/request-types.json`
- `contract/schemas/requests/capstan.new_org.json`
- `plugins/capstan/src/Contracts/Services/Requests.php`
- `plugins/capstan/src/Contracts/Registration/RequestType.php`

## Rules this brief is responsible for

Each one gets a test.

- [ ] A request is a proposal. Nothing it describes changes live data until an admin approves it.
- [ ] Only a verified account starts a request.
- [ ] Before approval no org, membership or role binding exists for the request, and its `org` is null.
- [ ] Approving applies everything in the request or nothing. After a failure part-way, nothing from the request is applied and no event is released.
- [ ] Only its author reads a request, changes it while it is a draft, submits it or cancels it. Only a site admin approves or rejects.
- [ ] A request that is already decided cannot be decided again, and approving twice creates one org. *(Added in drafting. Not in the spec.)*
- [ ] A `POST` sent again with the same idempotency key within 24 hours returns the first result and creates nothing.
- [ ] A request shows what would change against what exists now.
- [ ] An admin's note is kept with the decision, where the requester can read it.
- [ ] Each step emits its event, with a name from the contract's registry.
- [ ] A draft may be incomplete. Submit refuses a payload that does not match its type's schema, and names each field that fails.

## Not in this brief

- Telling admins and the requester. Notifications come later.
- Claims, invitations, removals and archive requests.
- Keys held against a draft request.
- An addon's part of the payload.

## Depends on

- CAP-10
