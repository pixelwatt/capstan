# Design notes

The specs and the contract decide what the plugins do. Turning them into PHP interfaces took some choices they do not make. Each one is listed here so that it can be confirmed or changed before much code rests on it. All of them were made when the repository was scaffolded on 3 December 2026.

## Choices

1. **Services act for a current caller.** A REST request sets the caller once (`Callers`), and no service method takes a caller as a parameter. The spec's example, `capstan()->orgs()->get( $uuid )`, has no caller parameter, and this is how it can work. The alternative, a caller argument on all 118 methods, makes it possible to pass the wrong one.
2. **Three kinds of caller.** Anonymous, an account, and the system. The system caller passes every check and exists for scheduled jobs and upgrade steps.
3. **Errors are exceptions.** A service raises one of six classes, and each maps to the contract's single error shape. The REST layer needs no table of cases.
4. **Error codes.** The contract says a `code` is stable and gives one example, `not_found`. It lists no others. The six used here are `sign_in_needed`, `forbidden`, `not_found`, `invalid`, `conflict` and `rate_limited`. Clients will branch on these, so they belong in the contract's registry. **This is a gap in the contract.**
5. **Records are immutable and generated.** One `final` class for each schema, with `from_array()` and `to_array()`. A field that was never sent is left out of the output and not written as null, so a public answer cannot gain a private field by passing through a record.
6. **One interface for each group of routes.** Every route is one method. Method names follow one pattern: `find` for a list, `get` for one record, then `create`, `update` and `delete`, and for anything else the word the route is about, such as `approve`, `invite` or `history`.
7. **Registration is data where it can be.** A capability, role, notification type, email template, document, credential slot, activity type and consent service are value objects. A request type, dashboard section, wizard step, install step, org-state handler and history subject are interfaces, because they run code.
8. **Two registrations the spec's table does not list.** `OrgStateHandler`, so that every addon follows the same rule when an org is suspended, archived, restored or deleted. `HistorySubject`, so that an addon's records can appear in the edit history and be reverted. The spec describes both behaviours and names no way for an addon to take part.
9. **The contract is copied in, with a manifest.** Not a submodule and not a package. See `docs/README.md`.
10. **Each plugin loads its own classes.** A small PSR-4 autoloader in each main file. The root `vendor/` folder holds development tools only. How a bundled library such as Action Scheduler ships in a release zip is not decided.
11. **API version.** `CAPSTAN_API_VERSION` is the string `'1'`, and each addon defines the lowest version it needs. The comparison and the admin notice are not built.
12. **Entry points.** The interfaces `Capstan`, `Helm` and `CapstanEvents` describe what `capstan()`, `helm()` and `capstan_events()` return. The functions themselves are not defined yet.
13. **Coding standard exceptions.** Short array syntax is allowed. Files are named after their class, for PSR-4, so the WordPress file-name rule is off. A record's fields keep the contract's names even where one is a reserved word.
14. **Sign-in routes.** Rule 17 keeps sign-up and sign-in out of the shared contract, so their shapes live in `openapi/auth-v1.yaml` in this repository (decision 68). It was approved on 6 December 2026, with the rule that sign-up starts no session (decision 69). It adds three error codes to the six in note 4: `sign_in_failed`, `use_wordpress_login` and `signup_closed`. `bin/check-contract.mjs` does not read it yet.
15. **A logo before the org exists.** `POST /uploads` needs an org, and a new org does not exist until its request is approved (decision 65). The wizard's logo step has no route it can use. Not decided: the likely answer is to hold the upload against the draft request, as decision 59 does for keys.

## Not checked when the scaffold was made

The workspace that made the scaffold could not reach Packagist and had no Docker. These ran: PHP syntax on every file, WordPress Coding Standards and PHPCompatibilityWP through PHPCS, PHPStan at level 8, both contract checks, and the unit tests through a stand-in for PHPUnit. These did not, and their first real run is in CI or on a developer's machine:

- `composer install`, and so the exact versions in `composer.json`. There is no `composer.lock` yet. Run `composer install` once and commit the lock file.
- PHPUnit itself, and PHPStan's WordPress extension.
- `wp-env`, and so `.wp-env.json` and whether the four plugins activate.
- The CI workflow.
