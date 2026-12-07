# Contract tests

One suite checks every implementation of the contract over HTTP. It never reaches into a database or a plugin, so the same tests run against WordPress in local mode and against the hosted system.

## Running it

```sh
CAPSTAN_DISCOVERY_URL=https://example.test/wp-json/capstan/v1/discovery \
CAPSTAN_SAMPLE_ORG=<the id of an active org anyone may read> \
CAPSTAN_HIDDEN_ORG=<the id of a suspended, archived or deleted org> \
npm test
```

With `CAPSTAN_DISCOVERY_URL` unset, every test is skipped.

## What is here

This is the scaffold and the first tests. They need no signed-in caller.

| File | Checks |
| --- | --- |
| `support/client.ts` | Starts at discovery and calls routes relative to the base it returns (rule 1) |
| `support/schemas.ts` | Validates an answer against a file in `schemas/`, and lists the fields an anonymous caller must not be sent |
| `rules/discovery.test.ts` | Rule 1 |
| `rules/paging.test.ts` | Rule 10, on a public list |
| `rules/errors.test.ts` | Rules 4 and 11, for 401 and 404 |
| `rules/public-fields.test.ts` | Rule 14, on an org and its locations |
| `rules/hidden-orgs.test.ts` | Rule 4, for an org that is not active, as nobody signed in |

## What is still to write

Most of the contract needs callers with different access, and known records to act on. Those tests wait for two things that the `capstan-test-addon` plugin will supply for WordPress, and that the hosted system will supply in its own way:

- **Callers.** A token for each of: a site admin, an org manager of org A, a listing editor of org A, a member of org A with no roles, a member of org B, and an account with no org.
- **A reset.** A way to put the server back to a known set of records before a run.

With those in place the suite grows to cover, at least:

- the denial tests in the Capstan spec, generated from `registry/capabilities.json` and `registry/roles.json`
- every route's answer against its schema, for each kind of caller
- rules 7, 8 and 9: competing updates, safe retries and syncing
- each request type's path from draft to approval
