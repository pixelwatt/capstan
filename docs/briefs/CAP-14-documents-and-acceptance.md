---
title: "CAP-14 Documents and acceptance records"
label: model:opus
---

<!-- A draft. It becomes a GitHub issue once a person has read it. See README.md in this folder. -->

## Build

Versioned documents and the records of who accepted which version. Capstan registers its four documents, and the five document routes in the contract work. A version is published through the route or the service, because the admin screen comes later.

## Read first

- `docs/specs/capstan-core.md`, section "Versioned documents and acceptance"
- `docs/specs/capstan-core.md`, section "The six documents"
- `docs/specs/capstan-core.md`, section "Version rules"
- `docs/specs/capstan-core.md`, section "Acceptance rules"
- `docs/specs/capstan-core.md`, section "Acceptance points"
- `contract/openapi/`, the route `capstan/v1 GET /documents`
- `contract/openapi/`, the route `capstan/v1 GET /documents/{key}`
- `contract/openapi/`, the route `capstan/v1 POST /documents/{key}/acceptances`
- `contract/openapi/`, the route `capstan/v1 POST /documents/{key}/versions`
- `contract/openapi/`, the route `capstan/v1 GET /me/acceptances`
- `contract/schemas/capstan/document.json`
- `contract/schemas/capstan/acceptance.json`
- `plugins/capstan/src/Contracts/Services/Documents.php`
- `plugins/capstan/src/Contracts/Registration/Document.php`

## Rules this brief is responsible for

Each one gets a test.

- [ ] Each version is one post in a non-public post type, with the document key, a whole-number version, the material flag, a change summary and a UUID.
- [ ] A published version cannot be edited or deleted. The server rejects both.
- [ ] Publishing stores a SHA-256 hash of the content.
- [ ] Only a site admin publishes a version.
- [ ] An acceptance record holds the account, the org where relevant, the document version's id, the context and the time.
- [ ] A person is current when the version they accepted is at or above the latest material version, and a signed-in caller's answer says so.
- [ ] A document's content is made safe by Capstan's own function, not by `the_content` filters.
- [ ] Capstan registers the site terms, the privacy policy, the code of conduct and the key-handling notice, and ships no legal text for them.
- [ ] Publishing and accepting each emit their event, with a name from the contract's registry.

## Not in this brief

- The Terms and Disclosures screen, drafts in the editor, and snapshotting an existing page.
- The document block.
- Blocking dashboard edits after a material change.
- What an agreement that includes the code of conduct stores, which arrives with HELM's listing agreement.
- The personal data exporter and eraser.

## Depends on

- CAP-05
- CAP-08
