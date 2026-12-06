---
title: "CAP-13 The Approvals screen in wp-admin"
label: model:opus
---

<!-- A draft. It becomes a GitHub issue once a person has read it. See README.md in this folder. -->

## Build

Capstan takes its first pinned copy of Mood Ring, with a check like the contract's. Capstan's admin menu appears, with the Approvals screen: the pending requests, one request's proposed content against what exists now, and approve and reject with a note.

## Read first

- `docs/specs/capstan-core.md`, section "Admin screens and install wizard"
- `docs/specs/capstan-core.md`, section "Approvals"
- `docs/specs/capstan-core.md`, section "Admin styles"
- `docs/specs/capstan-core.md`, section "In WordPress"
- `AGENTS.md`
- `bin/sync-contract.mjs`
- `bin/check-contract.mjs`

## Rules this brief is responsible for

Each one gets a test.

- [ ] Only an account with `capstan_manage` reaches the screen.
- [ ] Approve and reject go through the `Requests` service. The screen touches no table.
- [ ] The screen lists every pending request. Each shows its type, org, requester, date and proposed content, with what would change against what exists now.
- [ ] Every part of the screen is drawn through Mood Ring's helpers, in the Violet scheme. Nothing writes Mood Ring's class names by hand.
- [ ] Reject is a destructive action and uses the error red. No state is shown by color alone.
- [ ] The copy of Mood Ring is pinned to a tagged version, in the way the contract is pinned. It carries its version and a manifest, and a check fails when a file differs.
- [ ] HELM and Capstan Events use Capstan's copy.
- [ ] The screen passes an automated WCAG 2.2 AA check.

## Not in this brief

- The other admin screens.
- HELM's and Events' request types.

## Depends on

- CAP-11
- Mood Ring 0.1.0
