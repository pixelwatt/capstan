# Capstan

Capstan is a set of WordPress plugins for sites that serve organizations:

| Plugin | Folder | What it does |
| --- | --- | --- |
| **Capstan** | `plugins/capstan` | Accounts, organizations, members, permissions, approvals, notifications and the frontend dashboard. Every addon runs on it. |
| **HELM** | `plugins/helm` | A public directory of organizations, which each organization maintains from the frontend. |
| **Capstan Events** | `plugins/capstan-events` | Pulls each organization's events from outside calendars and writes them into the site's calendar plugin. |
| Capstan Test Addon | `plugins/capstan-test-addon` | Used by the tests only. Never install it on a real site. |

**Status: scaffold.** The repository holds the layout, the tooling and the PHP interfaces that the plugins will implement. No feature is built yet, and the plugins do nothing when activated.

## Requirements

PHP 8.1 or newer and WordPress 7.0 or newer.

## Working on it

```sh
composer install          # coding standards, static analysis, unit tests
npm ci                    # the contract checks and the local WordPress
composer check            # lint, analyse, test
npm run check:contract    # hold the PHP to the pinned contract
npm run env:start         # a local WordPress with the plugins active (needs Docker)
npm run test:integration  # the tests that need WordPress, on a single site and on multisite
npm run contract:test     # reset the site, then run the contract tests against it
```

- [`AGENTS.md`](AGENTS.md) has the rules every change follows. It is written for the coding agents that do most of the work, and it applies to people too.
- [`docs/`](docs/README.md) explains how the repository works: the contract, the specs, briefs and reviews.
- [`contract/`](contract/README.md) is a pinned copy of the [capstan-contract](https://github.com/pixelwatt/capstan-contract) repository, which fixes every route, record, capability and event.

## Licence

The plugins are released under the GPL, version 2 or later. See [`LICENSE`](LICENSE). The contract in `contract/` is under the MIT licence, so that other clients can use it without taking on the GPL.
