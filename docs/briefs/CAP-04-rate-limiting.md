---
title: "CAP-04 Rate limiting"
label: model:fable
---

<!-- A draft. It becomes a GitHub issue once a person has read it. See README.md in this folder. -->

## Build

The one service that applies every limit in Capstan and its addons. A caller names the action and what it is counted against, and a refused request gets a 429 that says how long to wait.

## Read first

- `docs/specs/capstan-core.md`, section "Rate limiting"
- `contract/RULES.md`
- `plugins/capstan/src/Contracts/Exceptions/RateLimited.php`

## Rules this brief is responsible for

Each one gets a test.

- [ ] A limit is counted against one of: the visitor's address, the account, the org, or the email address being written to.
- [ ] A refused request gets status 429 and the number of seconds to wait.
- [ ] The visitor's address is the connection's address, unless the connection comes from a proxy the admin has listed as trusted.
- [ ] From a trusted proxy, the address used is the nearest one in the forwarded header that is not itself a trusted proxy. A forwarded header from anyone else is ignored.
- [ ] Counters are kept in the object cache when the site has a persistent one, and in a Capstan table otherwise.
- [ ] On multisite, one site's counters never affect another's.

## Not in this brief

- The settings screen for trusted proxies, and the Site Health warning. They arrive with the settings briefs.

## Depends on

- CAP-03
