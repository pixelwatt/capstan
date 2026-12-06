# Capstan contract

The contract between Capstan's WordPress plugins, the hosted system and their clients. It fixes what travels over HTTP: the rules every route follows, the routes, the records they return, and the names of capabilities, request types and events.

Two implementations answer it. WordPress answers it in local mode. The hosted system answers the same contract in remote mode, and one test suite checks both.

## What is here

| Path | Holds |
| --- | --- |
| [`RULES.md`](RULES.md) | The 17 rules every route follows. The other files assume them |
| `openapi/` | One OpenAPI 3.1 file for each namespace: `capstan/v1`, `helm/v1` and `capstan-events/v1` |
| `schemas/` | One JSON Schema (2020-12) file for each record, by namespace. `schemas/requests/` holds the payload of each request type |
| `registry/` | The capabilities, the built-in roles, the request types and the events |
| `tests/` | The contract tests. See [`tests/README.md`](tests/README.md) |
| `scripts/check.mjs` | Checks that all of the above agree with each other |

## Reading the files

- **Who may call a route.** Each operation has `x-who` in words, and `x-audience` as one of `public`, `signed_in`, `signed_link`, `member`, `author`, `capability`, `slot` and `admin`. A `capability` route names it in `x-capability`. A `slot` route checks the capability that the credential slot names.
- **Who gets a field.** Each property has `x-audience`. A field marked `public` is in every answer. Any other field is left out for a caller who may not see it (rule 14).
- **What a client may send.** A property marked `readOnly` is set by the server. An update sends only the fields being changed, with the `version` it started from (rule 7).
- **Uploads.** A field that holds an image carries the upload record when read, and takes the upload's `id` when written (rule 13).
- **HTML.** A field that holds HTML ends in `_html` (rule 12).

## Checking

```sh
npm ci
npm run verify
```

`verify` runs three checks:

- `npm run check` compiles every schema, resolves every reference, and checks the registry against the routes
- `npm run lint` lints the OpenAPI files
- `npm run typecheck` type-checks the tests

## Changing the contract

Once agreed, the contract is frozen, and a change to it is a decision. Within v1, fields and routes may be added. Nothing is removed or changed in meaning (rule 16). A capability's name never changes once it has shipped.

Each plugin pins a tagged release of this repository, so a change reaches a plugin only when that plugin moves to the new tag. Record every change in [`CHANGELOG.md`](CHANGELOG.md).

## What is not here

- **Sign-in.** Sign-up, sign-in, password reset, email change and two-step setup are not part of the shared contract (rule 17). In local mode Capstan serves them under `capstan/v1/auth`.
- **Settings of one WordPress site.** The designated pages, captcha keys, the maps token, trusted proxies, the analytics switches, the calendar plugin and the event wrapper stay in WordPress in both modes.
- **Analytics.** Reporting to Google Analytics and Tag Manager runs in WordPress in both modes, through the Backplane plugin. No route or record carries analytics data, and the events in `registry/events.json` are never passed to analytics.
- **PHP interfaces.** The service interfaces and the addon registration interfaces live with the plugins, in the `capstan` repository.

## Licence

MIT. The plugins that implement this contract are licensed separately, under the GPL.
