# Changelog

Every change to the contract is recorded here. Within v1, changes only add (rule 16).

## 0.1.0 (unreleased)

The first draft, written from the Capstan Contract document as agreed on 3 December 2026.

- The 17 rules, in `RULES.md`
- 118 routes across `capstan/v1`, `helm/v1` and `capstan-events/v1`
- 59 schemas: 43 records and shared shapes, 5 common shapes and 11 request payloads
- 12 capabilities, 4 built-in roles, 11 request types and 62 events

Added while turning the document into files:

- `GET /roles` in `capstan/v1`, so that the invitation form can list the roles
- `PATCH /feeds/{id}` in `capstan-events/v1`, so that a feed can be edited
- The shapes of discovery, the session, a form token and a feed test result
- The request and answer bodies of the action routes, such as approve, reject, suspend and resolve
- Role keys: `org_manager`, `listing_editor`, `events_editor` and `feed_manager`
- `capability` on a credential slot, naming the capability that may set it
- Three fields renamed to end in `_html`, as rule 12 requires: `content_html` on a document, and `description_html` on a listing and on an event
