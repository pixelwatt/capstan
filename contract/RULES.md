# Rules for every route

Every route in all three namespaces follows these rules. The OpenAPI files and the schemas assume them and do not repeat them.

## 1. Discovery

`GET {site}/wp-json/capstan/v1/discovery` returns the mode, the base address, the sign-in endpoints and the active addons with their API versions. Every client starts there and builds addresses from the base it returns.

## 2. Identifiers

Every record has an `id` that is a UUID. No WordPress post, user, attachment or term ID appears in an address, a request or a response. A taxonomy term has a UUID and a slug.

## 3. The caller

A request comes from nobody or from one account. How the account proved itself is outside the contract: the site's session in local mode, a token from the external system in remote mode. Routes, fields and errors are the same in both.

## 4. Permissions

The server decides every request with the one permission check. It answers 401 when sign-in is needed, 403 when the account is not allowed, and 404 where "forbidden" would reveal that a hidden record exists.

An org that is not active is hidden, and so is everything that belongs to it. Each route about the org or its content answers 404 to a caller who may not read it, and leaves it out of lists.

| Org status | Nobody signed in, or not a member | A member | A site admin |
| --- | --- | --- | --- |
| Active | Reads the public fields | Reads, and acts as their roles allow | Reads and acts |
| Suspended | 404 | Reads, and changes nothing | Reads and acts |
| Archived or deleted | 404 | 404 | Reads and acts |

## 5. What the caller may do

Every record returned to a signed-in caller carries a `can` object that lists the actions that caller may take on it. `GET /me` lists the caller's orgs with their roles and capabilities. Clients use these only to choose what to show.

## 6. Versions

Every record carries `created_at`, `updated_at` and a `version` number that rises on each change.

## 7. Competing updates

An update sends only the fields being changed and the `version` it started from. The server applies it unless one of those same fields has changed since. Then it refuses with 409 and returns both values for each field in conflict, so the member can choose. Two people who edit different fields never collide.

## 8. Safe retries

A request that creates something accepts an `Idempotency-Key` header. Sent again with the same key within 24 hours, it returns the first result and creates nothing.

## 9. Syncing

Every list route accepts `updated_since` and returns records in the order they changed. A deleted record stays visible to that query for 30 days as a stub with its `id` and `deleted_at`. Local copies in remote mode are kept current this way.

## 10. Paging

A list returns `items` and `next_cursor`. `limit` defaults to 20 and is at most 100. There are no page numbers and no totals, except the filter counts HELM returns.

## 11. Errors

Every error has one shape: a stable `code`, a `message` for people, the HTTP `status`, and for a rejected field its name and the reason. A rate-limited request gets 429 and the time to wait.

## 12. Dates and text

Timestamps are UTC in ISO 8601. A local time, such as opening hours or an event's start, travels with the name of its time zone. A field that holds HTML ends in `_html`, and the server has already cleaned it.

## 13. Uploads

A file goes to the uploads route first and comes back as a record with an `id` and an address. Other records refer to it by `id` when written, and carry the upload record when read.

## 14. Public and private fields

A route answers an anonymous caller with public fields only, and may return more to a member. Each field's `x-audience` in the schemas says who gets it.

## 15. Events

Every change emits one named event, such as `org.approved`. An event has its own `id`, a name, a version number, the time, the acting account, the org and the record it concerns. Names and payloads are part of the contract, because they become webhooks.

## 16. Changing the contract

Within v1, fields and routes may be added. Nothing is removed or changed in meaning, and clients ignore fields they do not know. Anything else is v2.

## 17. Sign-in is separate

Sign-up, sign-in, password reset, email change and two-step setup are not part of the shared contract. In local mode Capstan serves them under `capstan/v1/auth`. In remote mode the external system's own pages do this work, and discovery says where they are.
