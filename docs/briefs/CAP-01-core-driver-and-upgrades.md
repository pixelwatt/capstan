---
title: "CAP-01 Core: capstan(), the driver and the upgrade runner"
label: model:fable
---

<!-- A draft. It becomes a GitHub issue once a person has read it. See README.md in this folder. -->

## Build

The plugin boots. `capstan()` returns an object that implements `Contracts\Capstan`, built by the local driver. The mode setting chooses the driver, and only this code reads it. A schema version is stored for each site, and numbered upgrade steps run in order. An addon announces itself, and one that needs a newer API version is switched off with an admin notice.

## Read first

- `docs/specs/capstan-core.md`, section "Architecture rules"
- `docs/specs/capstan-core.md`, section "Dependencies and versions"
- `docs/specs/capstan-core.md`, section "Schema versions and upgrades"
- `docs/specs/capstan-core.md`, section "Multisite"
- `docs/specs/capstan-core.md`, section "Identifiers"
- `docs/design-notes.md`
- `plugins/capstan/src/Contracts/Capstan.php`
- `plugins/capstan/src/Contracts/Registration/Addon.php`
- `plugins/capstan/src/Contracts/Registration/Registry.php`

## Rules this brief is responsible for

Each one gets a test.

- [ ] Upgrade steps run in order, each once. A step that fails stops the run, leaves the stored version where it was and shows an admin notice.
- [ ] Running a step a second time is safe.
- [ ] On multisite each site has its own schema version and upgrades the first time it loads. Tables use the site's prefix, and nothing calls `switch_to_blog()`.
- [ ] An addon that needs a newer API version than Capstan has disables itself with an admin notice.
- [ ] The core names no addon.
- [ ] No code outside the choice of driver reads the mode.
- [ ] A service that is not built yet fails loudly and says so. It never returns an empty answer. *(Added in drafting. Not in the spec.)*
- [ ] Nothing at run time needs the root `vendor/` folder.

## Not in this brief

- Any table beyond what the upgrade runner itself needs.
- Upgrade steps that run in batches through Action Scheduler. They arrive with the first step that needs them.

## Depends on

- Nothing.
