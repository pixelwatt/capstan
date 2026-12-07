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

## Checks in CI

| Job | What it runs |
| --- | --- |
| Contract | `npm run check:contract` and the contract's own checks |
| Coding standards and static analysis | `composer lint` and `composer analyse` on PHP 8.1 |
| Unit tests | `composer test` on every PHP version from 8.1 to 8.6 |
| WordPress | Starts WordPress with the four plugins and checks that they activate, on the oldest supported pair (PHP 8.1, WordPress 7.0) and the newest |
| CI passed | Passes only when every job above succeeded. A new job must be added to its `needs` list |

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
| The integration test suite, run on a single site and on multisite, across PHP and WordPress versions | The first brief that stores data |
| The contract tests in CI, run against the WordPress that CI starts | The first brief that serves a route |
| A build for scripts and styles (`@wordpress/scripts`, TypeScript) | The first brief with a dashboard screen |
| Browser tests with accessibility checks (Playwright and axe) | The same brief |
| Plugin Check, and each plugin's `readme.txt` | The release packaging brief |
| Bundled libraries, such as Action Scheduler, and how they ship in a release zip | The first brief with background work |
| Mood Ring, the admin interface library, as a pinned copy | Before the first brief with an admin screen. It is built in its own repository first. |
| Stylelint, with the rules in Frontend styles | The first brief with a stylesheet |
