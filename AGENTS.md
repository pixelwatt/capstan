# Capstan

This repository holds four WordPress plugins: **Capstan** (the core), **HELM** (a public directory of organizations), **Capstan Events** (pulls each organization's events into the site's calendar plugin) and a **test addon** used only by tests. HELM and Capstan Events run on Capstan and reach it only through its public services.

This is the base of a long-lived product. Prefer the correct change to the quick one, and prefer stopping to guessing.

## What decides a question

Three sources, in this order. When two disagree, the higher one wins and you report the disagreement.

1. **The contract**, in `contract/`. It fixes every route, record, capability, role, request type and event. `contract/VERSION` names the pinned version and `contract/RULES.md` holds the 17 rules every route follows.
2. **The specs**, in `docs/specs/`. They say what each plugin does and why. Each ends with a table of numbered decisions.
3. **The brief**, which is the GitHub issue you were given. It says which part to build now. Drafts of the first briefs are in `docs/briefs/`.

## When to stop and report

Stop, and say what you found in the issue or the pull request, when:

- The spec and the brief do not say what should happen, and the choice would be visible to a person using the site, to another plugin, or in the contract. Do not pick an answer and move on. Choices that stay inside one class are yours to make.
- The contract seems wrong, or lacks something the brief needs. Never work around it in PHP.
- A check fails for a reason outside the brief.
- The brief needs a tool this session does not have, such as Docker. Say which checks you could not run. Never report a check as passed when it did not run.

## Layout

```
contract/                     pinned copy of the capstan-contract repository (never edit)
docs/specs/                   snapshots of the three specs (never edit)
docs/                         how the repository works, and the log of misses
bin/                          generate-records, check-contract, sync-contract, reset-site, integration-tests, contract-tests, ci-matrix
plugins/capstan/              the core plugin              namespace Capstan\
plugins/helm/                 the directory addon          namespace Helm\
plugins/capstan-events/       the events addon             namespace Capstan\Events\
plugins/capstan-test-addon/   registers one of everything  namespace Capstan\TestAddon\
tests/php/Unit/               tests that need no WordPress
tests/php/Integration/        tests that run inside WordPress, on a single site and on multisite
tests/contract/               the contract test files the site cannot pass yet
```

Inside each plugin, `src/` follows PSR-4 and `src/Contracts/` holds what other code may depend on:

- `Contracts/Records/` has one class for each record schema. These are **generated** by `bin/generate-records.mjs`.
- `Contracts/Services/` has one interface for each group of routes, with one method for each route. Each method's docblock carries a `Route:` line, and `bin/check-contract.mjs` holds the methods to the contract.
- In the core only: `Contracts/Registration/` (what an addon registers), `Contracts/Exceptions/` (the errors a service raises), and `Access`, `Callers`, `Dispatcher`, `ListQuery` and `Page`.

## Commands

| Command | What it does | Needs |
| --- | --- | --- |
| `composer install` and `npm ci` | Install the tools | Network |
| `composer lint` | WordPress Coding Standards and PHP compatibility. `composer lint:fix` repairs what it can. | |
| `composer analyse` | PHPStan at level 8 | |
| `composer test` | Unit tests | |
| `npm run check:contract` | Records match the schemas, service methods match the routes, `contract/` matches its manifest | |
| `npm run test:bin` | The tests of the scripts in `bin/`, of the `package.json` scripts and of the CI workflow. The ones that need a running site skip | |
| `npm run ci:refresh-compatibility` | Writes `bin/php-compatibility.json` again from WordPress's PHP compatibility page. Run it in a pull request, never in CI | Network |
| `npm run records` | Regenerate the record classes | |
| `npm run contract:verify` | The contract's own checks | Network, the first time |
| `npm run env:start` | A local WordPress with the four plugins active | Docker |
| `npm run test:integration` | The integration suite, inside that WordPress: once on a single site, once on multisite | A running site |
| `npm run env:reset` | Empties the site's database and adds the known callers and records again | A running site |
| `npm run test:site` | Resets the site three times and checks it is back to the known set, runs the integration runner against it, and checks that the site refuses `tests/` and `vendor/` over HTTP. CI runs it in the WordPress job. It runs its files one at a time, because wp-env cannot run two commands at once in one folder | A running site |
| `npm run contract:test` | Resets the site, then runs the contract tests against it, held to `tests/contract/not-yet-served.txt` | A running site |

Run `composer check`, `npm run check:contract` and `npm run test:bin` before you say a change is finished.

## Files you never edit by hand

- `contract/**` changes only through `node bin/sync-contract.mjs <checkout>`. If the contract needs to change, that is a change to the `capstan-contract` repository first, and its rule 16 allows only additive changes within a version.
- `plugins/*/src/Contracts/Records/**` is generated. Run `npm run records` after a contract sync.
- `docs/specs/**` is replaced as a whole when a spec changes.
- `plugins/*/src/Contracts/Services/**` is written by hand, but it changes only when the contract's routes change.

## Architecture rules

Each of these comes from the Architecture rules, Permissions or Multisite sections of `docs/specs/capstan-core.md`.

1. **Service layer.** Addons, dashboard sections and admin screens call services, such as `capstan()->orgs()->get( $id )`. Only the class that implements a service touches that service's tables.
2. **REST is the dashboard's only interface.** Nothing posts to `admin-ajax.php` or `admin-post.php`. A REST route does three things: sets the caller, calls one service method, and turns the result or the exception into a response.
3. **UUIDs outside storage.** No WordPress post, user or row id appears in a URL, a payload, an event or another plugin's data.
4. **One permission check.** Every access decision is `capstan()->access()->can( $account, $capability, $org, $record )`. `map_meta_cap` and every `permission_callback` call it and nothing else. A nonce is never authorization. `capstan_manage` is the one site-level capability.
5. **The current caller.** Services act for `capstan()->callers()->current()` and never take a caller as a parameter. `Caller::system()` passes every check, so use it only in scheduled jobs, through `run_as()`. An upgrade step calls no service, so it needs no caller.
6. **Errors are exceptions.** A service raises a class from `Contracts/Exceptions/`. Raise `NotFound`, not `Forbidden`, where "forbidden" would reveal that a hidden record exists (rule 4 of the contract).
7. **One event dispatcher.** Services emit events named in `contract/registry/events.json`. Notifications, the audit log and activity subscribe. Nothing else writes to them.
8. **Core never names an addon.** An addon reaches Capstan through `Contracts/Registration/` only. If the core needs to know something about an addon, the registration API gains a field.
9. **Portable data.** Structured values are stored as JSON, never as serialized PHP. Times are stored in UTC, except a location's opening hours, which are local clock times.
10. **Multisite.** Tables use the site's prefix, settings are site options, and nothing calls `switch_to_blog()`.
11. **Local and remote.** Nothing above a service knows whether the data lives in WordPress or in the hosted system. Do not read the data mode outside the code that picks a driver.

## WordPress rules

- PHP 8.1 and WordPress 7.0 are the floors. Use nothing newer without a guard.
- Validate and sanitize on the way in, escape on the way out, and use `$wpdb->prepare()` for every query with a value in it.
- Every string a person reads is translatable, with the plugin's own text domain.
- All markup meets WCAG 2.2 AA.
- Secrets, tokens and message bodies never reach a log, an event or an error message.
- Each plugin loads its own classes with the small PSR-4 autoloader in its main file. Runtime code must not depend on the root `vendor/` folder, which holds development tools only.
- Background work runs through Action Scheduler.
- An upgrade step changes tables and stored data directly, with the table names it is given. It calls no Capstan service and emits no event, because services expect the schema the code ships (decision 78).

## Styles

**What visitors and members see.** The rules are in Frontend styles in `docs/specs/capstan-core.md`.

- Source is Sass, shipped compiled. Every value a site might change is a CSS custom property, declared in the plugin's token file with a type and a default. Sass variables are for breakpoints and build-time values only.
- Class names are block, element and modifier, with the plugin's prefix (`capstan-`, `helm-`, `capstan-events-`). States use `is-` and `has-`. Never style an ID.
- Every part that might be styled on its own gets its own element and class. A layout container has one inner wrapper, and a leaf component has none. No element exists without a class and a job.
- One class per selector, no `!important`, logical properties, and no raw color or spacing value outside the token files.
- A released class name or token name is never renamed or removed within a major version.
- Public blocks declare block supports. Email templates are exempt and use fixed inline styles.

**wp-admin.** The rules are in Admin styles in the same file.

- Every admin screen is drawn through Mood Ring's PHP helpers. Never write its class names by hand, and write no admin CSS in this repository.
- Violet is the only brand color on buttons, links and focus rings. Lime and Rose never mark a state. A state uses wp-admin's red, amber, green or blue, with an icon or words as well.
- Mood Ring is not in this repository yet. A brief that needs an admin screen before it arrives stops and reports.

## How work is done

- One brief is one issue, one branch (`brief/<issue number>-<short-name>`) and one pull request.
- Keep to the brief. If you find something else that is wrong, open an issue for it.
- **A new CI job goes in the `needs` list of the `CI passed` job.** The branch ruleset requires only that one check, so a job that is not in the list can fail without blocking a merge.
- **A brief adds the callers and records it introduces to the test addon**, as a fixture in `plugins/capstan-test-addon/src/Fixtures/`. A fixture reaches Capstan's records through services. No plugin, the core included, holds code that empties Capstan's records for a test. `npm run env:reset` empties the test site from outside WordPress.
- **A brief that serves a route takes its contract test file off `tests/contract/not-yet-served.txt`** in the same pull request. That list only shrinks. `docs/README.md` says how the tests that need WordPress run.
- **A brief that adds an upgrade step needs the integration suite first.** CAP-02 (issue #2) is merged before any step ships, and each step is tested there: run twice, and from every earlier schema.
- **A pull request's description is true at its head commit.** The session that pushes last brings its checks, and what it says is tested, up to date.
- Each issue carries a label that says which model does it: `model:fable`, `model:opus` or `model:sonnet`.

| Tier | Work |
| --- | --- |
| Fable | The permission check, sign-in and tokens, credentials, upgrade steps, feed reconciliation, anything that touches the contract, and every review |
| Opus | Most briefs, and the tests for code Fable wrote |
| Sonnet | Mechanical work with an exact description: renames, moving files, formatting, updating a list |

- **Tests are written by a different session from the code.** The test writer works from the brief, the spec and the contract, and does not read the implementation first. A test that was fitted to the code proves nothing. In a later round the test writer works from the review and the builder's account of the change, and still reads the changed code only after its tests are written. A request for a later round asks for no more than that.
- **Every pull request is reviewed by the `reviewer` agent** before a person looks at it.
- Never push to `main`, never force-push, never tag and never publish a release. Commit only what the brief covers.
- The roles are defined in `.claude/agents/`.

## Finished means

- The behaviour in the brief exists, and each rule the brief cites from the spec has a test.
- For every route touched, tests show the refusals: nobody signed in, a member without the capability, and a member of another org, including an id swapped inside the request body. The Denial tests table in the core spec lists the cases, and rule 4 of the contract says when the answer is 401, 403 or 404.
- `composer check`, `npm run check:contract` and `npm run test:bin` pass, and you ran them. So do the integration and contract tests, where the session can run them.
- No file from the never-edit list changed, unless the brief is a contract sync.
- The pull request says what was built, what was not, which checks ran and which could not, and every choice you made that the spec did not make. It also says how to use what changed: the commands, names and arguments, so that the test writer can work from it without reading the code.

## When something goes wrong

When a review, a later test, CI or a person finds a defect that got past the session that wrote it, add a line to `docs/misses.md` with its cause. When the pull request is still open, the line goes in that pull request. The causes are counted, and the commonest ones change this file.
