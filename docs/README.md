# How this repository works

## What is here

| Path | What it is |
| --- | --- |
| [`specs/`](specs/) | Snapshots of the three specs: [Capstan core](specs/capstan-core.md), [HELM](specs/helm.md) and [Capstan Events](specs/capstan-events.md) |
| [`briefs/`](briefs/README.md) | Drafts of the first fourteen briefs, with the order they run in |
| [`../openapi/auth-v1.yaml`](../openapi/auth-v1.yaml) | The sign-in routes of local mode, which the shared contract leaves out. Approved on 6 December 2026 |
| [`design-notes.md`](design-notes.md) | Choices the scaffold made that the specs do not make |
| [`misses.md`](misses.md) | The log of defects that got past the session that wrote them |
| `../contract/` | The pinned contract |
| `../AGENTS.md` | The rules every change follows |

## The contract

`contract/` is a copy of the `capstan-contract` repository at the version named in `contract/VERSION`. It is copied in, not linked as a submodule, so that a session that clones this one repository has everything.

Three checks hold the PHP to it, and all three run in `npm run check:contract`:

1. `contract/MANIFEST.sha256` lists a hash for every file under `contract/`. A file edited by hand no longer matches.
2. The record classes under `plugins/*/src/Contracts/Records/` are generated from `contract/schemas/`. The check generates them again and compares.
3. Every route in `contract/openapi/` must have exactly one service method whose docblock names it on a `Route:` line, with the same capability.

To move to a new version of the contract:

```sh
git -C ../capstan-contract checkout v0.2.0
node bin/sync-contract.mjs ../capstan-contract v0.2.0
npm run records
npm run check:contract     # lists every route that now lacks a method
```

Then add or change the service methods by hand until the check passes. A contract sync is its own brief and its own pull request.

The same command also checks that every path in `tests/contract/not-yet-served.txt` is a contract test file. A sync that brings a new test file adds it to that list, unless the site already passes it. See "The contract tests" below.

A version that ends in `-draft` was copied from a checkout that was not at a clean tag. Replace it with a tagged version before any release.

## The specs

The specs are living documents, and `docs/specs/` holds a snapshot of each. The note at the top of each file names the revision and the date. When a spec changes, export it as Markdown, replace the file as a whole, and keep the note with the new revision and date. Never edit a snapshot to match the code.

Mood Ring, the admin interface library, has its own spec and its own repository. The Admin styles section of the core spec carries what this repository needs from it.

## Briefs

A brief is a GitHub issue that one session can finish. `.github/ISSUE_TEMPLATE/brief.md` is its form. A good brief:

- names the spec sections and contract files to read,
- lists the rules the work is responsible for, each of which gets a test,
- says what is left for later briefs,
- carries one label: `model:fable`, `model:opus` or `model:sonnet`.

`AGENTS.md` says which work belongs to which model.

## From brief to merge

1. **Build.** A session takes the brief and builds it on its own branch, as `core-builder` (Fable) or `builder` (Opus).
2. **Test.** A different session writes the tests, as `test-writer`, from the brief and the spec. It reports where the code and the spec disagree and does not change the code.
3. **Review.** A session reviews the pull request as `reviewer` (Fable). It changes nothing.
4. **Merge.** A person reads the pull request and the review, and merges.

The agent definitions are in `.claude/agents/`. Each sets its model, and the two Fable roles and the test writer set `effort: high`. Raise that value in the files to spend more on a role.

Sessions that run in the cloud have no Docker, so they cannot start WordPress. They run `composer check` and `npm run check:contract`, and CI runs the rest. A brief that needs WordPress running while it is being built is better done in a local session.

## Tests that need WordPress

`npm run env:start` starts one WordPress with the four plugins active, through wp-env. `.wp-env.json` sets it up, and a `.wp-env.override.json`, which git ignores, changes the WordPress version, the PHP version or `multisite` for one machine. Everything below runs against that WordPress. After `multisite` changes in an override, make the site again with `npx wp-env cleanup` and `npm run env:start`: wp-env does not turn a network back into a single site.

### The integration suite

`npm run test:integration` runs the tests under `tests/php/Integration/` inside the WordPress container, once on a single site and once on multisite. `npm run test:integration:single` and `npm run test:integration:multisite` run one of the two.

- **It has a database of its own**, on the site's database server: `capstan_tests`, and `capstan_tests_multisite` for the multisite run. Each run drops it and makes it again, so WordPress is installed and Capstan upgrades from nothing every time. The site's own database is never touched.
- **WordPress loads the four plugins itself**, from its plugins folder, and each plugin loads its own classes. The bootstrap stops the run if that is not so.
- **wp-env mounts `tests/` and `vendor/` in the container, and nothing else of the repository.** They sit below `wp-content/capstan-tests/`, where `tests/wp-env/htaccess` refuses every request from a browser. So the suite's PHPUnit configuration is `tests/php/Integration/phpunit.xml.dist`.
- **A run in which no test ran fails.** When something ends the request while WordPress loads, PHP stops with status 0 before PHPUnit has run a test. So `bin/integration-tests.mjs` asks PHPUnit for a report, and the run passes only when the report says that at least one test ran and was not skipped.
- **The multisite run adds a second site** before the first test. `Sites::second()` gives its id, and `TestCase::second_site()` skips a test on a single site.
- **`TestCase`** is the base of every test. WordPress's own test case wraps each test in a transaction and rolls it back.
- **`CommittingTestCase`** is the base of a test about two requests at once. It commits what it writes, and puts the options of Capstan and its addons back afterwards. `as_another_request()` runs a callback on a second database connection with an object cache of its own, which is what a second request has. Code that reads the global `$wpdb` uses that connection while the callback runs.

### The test addon

`plugins/capstan-test-addon` supplies what `contract/tests/README.md` asks for: callers, and the known records a run starts from. It creates users and records, so it must never run on a live site. Four things hold that (settled on issue #2):

1. **It loads only where WordPress reports a `local` environment.** Anywhere else it is switched off, as decision 77 means it: the plugin stays active and does nothing, and people who can manage plugins see a notice that says to delete it.
2. **Nothing it does has an address on the web.** It adds two WP-CLI commands and no route, screen or form. It adds no way to sign in.
3. **It deletes nothing, and adds only to a site that holds none of the records it makes.** `wp capstan-test seed` refuses on a site that holds records it did not make, and on a site it has seeded already.
4. **It is never part of a release.**

| Command | What it does |
| --- | --- |
| `wp capstan-test seed` | Creates each caller's WordPress user and the known records, through Capstan's services, and prints the callers' names and the records' ids as JSON |
| `wp capstan-test callers` | Starts a real WordPress session for each caller and prints its request headers as JSON: the logged-in cookie and the REST nonce. The output signs in as each caller, so it stays out of logs. |

A fixture is a class under `src/Fixtures/` that makes some callers and records, and `Fixtures::all()` lists them in order. **Each brief adds a fixture for the callers and records it introduces.** Of the six callers the contract tests ask for, only the site admin exists so far.

### The reset

No plugin, the core included, holds code that empties Capstan's records for a test. `npm run env:reset` puts the site back to the known set from outside WordPress: `wp-env reset` empties the database, installs WordPress again and activates the plugins, Capstan upgrades from nothing on its first load, and then the seed adds the known callers and records.

`npm run test:site` tests the reset, the integration runner and the refusal of `tests/` and `vendor/` against the running site. It resets the site three times: twice in one test, which checks that the second reset gives the same callers and records and removes a user and an option a run left behind, and once more before it checks that the seed refuses on a site that was not reset. It also checks that `bin/integration-tests.mjs` fails a run in which no test ran, and that the site answers 403 to a request for anything below `wp-content/capstan-tests/`. CI runs it in the WordPress job, as the step "The site tests". Outside that script these tests skip, because each one resets or uses the site.

**wp-env cannot run two commands at once in one folder.** Each command rewrites the folder's `wp-env-cache.json`, and a second command that reads it mid-write fails with "Environment not initialized", or leaves the site needing `npm run env:start` again. So `npm run test:site` runs its test files one at a time (`node --test --test-concurrency=1`), and `tests/bin/ci.test.mjs` fails if they could run together again. `npm run test:bin` runs that test, with the other tests of `bin/`, the `package.json` scripts and the workflow, so run it after you change any of them. `AGENTS.md` asks for it before a change is called finished. Run nothing else with wp-env in the same folder while a command runs.

### The contract tests

`npm run contract:test` resets the site, checks that WordPress accepts each caller's session, and runs the contract's own suite over HTTP, starting at the site's discovery address. It needs the contract's tools once: `npm --prefix contract ci`. The id of each known record reaches the suite in a variable named for it, so the record `sample_org` is `CAPSTAN_SAMPLE_ORG`.

The site cannot pass every contract test until every route is built. `tests/contract/not-yet-served.txt` lists the test files it cannot pass yet. The files that are not on the list run on their own, and Vitest has to end that run with status 0, so anything Vitest counts against a run fails the build, such as an error outside a test. The files on the list run apart. The run fails when:

- a file that is not on the list fails,
- a file on the list passes, so **the brief that serves a route takes its test file off the list in the same pull request**,
- a file that is not on the list ran no test at all.

The list only shrinks. A path is added only when a contract sync brings a test file that is new to the contract, and CI holds a pull request to that with `node bin/check-not-yet-served.mjs <base>`.

`node bin/contract-tests.mjs --list <file>` holds a run to another list. It is there so that a test can reach the script's exit, and CI gives no list.

The contract's test client sends a bearer token and cannot send a session yet. That changes in the `capstan-contract` repository first. Until then no contract test signs in.

## Checks in CI

| Job | What it runs |
| --- | --- |
| Contract | `npm run check:contract`, `npm run test:bin` and the contract's own checks. On a pull request, also that nothing was added to `tests/contract/not-yet-served.txt` |
| Coding standards and static analysis | `composer lint` and `composer analyse` on PHP 8.1 |
| Unit tests | `composer test` on every PHP version from 8.1 to the newest, as the Versions to test job found them |
| Versions to test | Works out the PHP versions for the unit tests and the pairs of WordPress and PHP for the WordPress job, with `bin/ci-matrix.mjs`. It reads WordPress's releases and its PHP compatibility table from WordPress.org. It fails when the releases cannot be read. When the table cannot be read, the copy in the repository stands in, as below |
| WordPress | For each pair, on a single site and on multisite: starts WordPress with the four plugins, checks that they activate, runs the integration suite, runs `npm run test:site`, resets the site and runs the contract tests, and checks that nothing was written to the debug log |
| CI passed | Passes only when every job above succeeded. A new job must be added to its `needs` list |

The pairs are WordPress 7.0 and the two newest releases, and PHP 8.1 to the newest. Not every pair runs. Every PHP version runs on the newest WordPress, and each older WordPress runs on PHP 8.1 and on the newest PHP that WordPress lists as compatible with it. The PHP versions are those from 8.1 up that WordPress's compatibility table lists as compatible with some WordPress, so a new PHP release is tested from the day the table says Y for it, with no edit here. A column alone is not enough, because WordPress may add one before the release. The page has more than one table, each with its own columns. A PHP version that is not a column of the table that holds a WordPress version's row was never listed for that version, and counts as N. A row with more or fewer cells than its table has columns cannot be read.

The WordPress releases and the table are looked up when CI runs, so `main` can fail on the day a release breaks something, with no commit of ours to blame.

**When the compatibility page cannot be used.** If the handbook page does not answer, or its table cannot be read or does not give what the matrix needs, the job works out the versions from the copy of the table in `bin/php-compatibility.json`. It says so in a warning on the run, with the reason and the day the copy was read, and opens an issue titled "CI could not read WordPress's compatibility page" unless one is open already. Where the job's token cannot open an issue, as on a pull request from a fork, the warning is all. A copy that lacks a row the matrix needs still fails the job: nothing is guessed. The copy is refreshed with `npm run ci:refresh-compatibility`, in a pull request, and never by CI. The command refuses to write a copy that today's matrix cannot be made from, so when the page's table has changed shape, `bin/ci-matrix.mjs` follows it first. `--copy=<path>` reads or writes the copy somewhere else, so that a test never touches the tracked file. There is no copy of WordPress's releases, so the job still fails when the version check cannot be read.

## Branch rules

Set one ruleset on the default branch, in the repository's settings under Rules. A ruleset, not a classic branch protection rule: a classic rule leaves admins unrestricted by default.

- Bypass list: empty, so that the rules bind the maintainer and any session that uses the maintainer's credentials.
- Restrict deletions, and block force pushes.
- Require a pull request before merging, with no required approvals. GitHub does not let an author approve their own pull request, and the sessions open pull requests under the maintainer's account. Raise it to one approval when another account opens them. `CODEOWNERS` still requests the review.
- Require one status check: `CI passed`. That job passes only when every other job succeeded, so the ruleset never has to list job names.

With the ruleset active, nobody pushes to `main` directly. Use a branch and a pull request, or switch the ruleset to Disabled for the push and back again.

## What the scaffold does not have yet

Each of these arrives with the first brief that needs it.

| Missing | Arrives with |
| --- | --- |
| A build for scripts and styles (`@wordpress/scripts`, TypeScript) | The first brief with a dashboard screen |
| Browser tests with accessibility checks (Playwright and axe) | The same brief |
| Plugin Check, and each plugin's `readme.txt` | The release packaging brief |
| A release build, with a check that the test addon is in no release | The same brief |
| Contract tests that sign in. The contract's test client has to send a session first | A change to `capstan-contract`, then a contract sync |
| Bundled libraries, such as Action Scheduler, and how they ship in a release zip | The first brief with background work |
| Mood Ring, the admin interface library, as a pinned copy | Before the first brief with an admin screen. It is built in its own repository first. |
| Stylelint, with the rules in Frontend styles | The first brief with a stylesheet |
