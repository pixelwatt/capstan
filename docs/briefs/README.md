# Briefs

These fourteen briefs are one thin path through Capstan: a visitor signs up, verifies their email, adds an organization, and a site admin approves it. Everything else in the specs comes after, and is listed at the end without drafts.

## Order

| Brief | Model | Depends on |
| --- | --- | --- |
| [CAP-01 Core: capstan(), the driver and the upgrade runner](CAP-01-core-driver-and-upgrades.md) | Fable | Nothing |
| [CAP-02 Test harness: WordPress tests, the test addon and the contract tests in CI](CAP-02-test-harness.md) | Opus | CAP-01 |
| [CAP-03 Callers, the REST layer and the three start routes](CAP-03-callers-and-rest-layer.md) | Fable | CAP-01 |
| [CAP-04 Rate limiting](CAP-04-rate-limiting.md) | Fable | CAP-03 |
| [CAP-05 Accounts and contacts](CAP-05-accounts-and-contacts.md) | Opus | CAP-03 |
| [CAP-06 Sign-up, email verification and sign-in](CAP-06-sign-up-and-sign-in.md) | Fable | CAP-04, CAP-05, CAP-14 |
| [CAP-07 Organizations, memberships and role bindings: storage](CAP-07-orgs-memberships-bindings-storage.md) | Opus | CAP-01 |
| [CAP-08 The permission check, capabilities and roles](CAP-08-permission-check.md) | Fable | CAP-05, CAP-07 |
| [CAP-09 The event dispatcher and the audit log](CAP-09-dispatcher-and-audit-log.md) | Opus | CAP-01 |
| [CAP-10 Reading organizations, and the orgs on GET /me](CAP-10-org-read-routes.md) | Opus | CAP-08, CAP-09 |
| [CAP-11 Requests: the approval queue and the new organization request](CAP-11-requests-and-new-org.md) | Fable | CAP-10 |
| [CAP-12 The frontend toolchain and the wizard's first steps](CAP-12-frontend-toolchain-and-wizard.md) | Opus | CAP-06, CAP-11 |
| [CAP-13 The Approvals screen in wp-admin](CAP-13-approvals-screen.md) | Opus | CAP-11, Mood Ring 0.1.0 |
| [CAP-14 Documents and acceptance records](CAP-14-documents-and-acceptance.md) | Opus | CAP-05, CAP-08 |

```mermaid
flowchart LR
  CAP01["CAP-01<br>Core"]
  CAP02["CAP-02<br>Test harness"]
  CAP03["CAP-03<br>Callers, the REST layer and the three start routes"]
  CAP04["CAP-04<br>Rate limiting"]
  CAP05["CAP-05<br>Accounts and contacts"]
  CAP06["CAP-06<br>Sign-up, email verification and sign-in"]
  CAP07["CAP-07<br>Organizations, memberships and role bindings"]
  CAP08["CAP-08<br>The permission check, capabilities and roles"]
  CAP09["CAP-09<br>The event dispatcher and the audit log"]
  CAP10["CAP-10<br>Reading organizations, and the orgs on GET /me"]
  CAP11["CAP-11<br>Requests"]
  CAP12["CAP-12<br>The frontend toolchain and the wizard's first steps"]
  CAP13["CAP-13<br>The Approvals screen in wp-admin"]
  CAP14["CAP-14<br>Documents and acceptance records"]
  MoodRing010(["Mood Ring 0.1.0"])
  CAP01 --> CAP02
  CAP01 --> CAP03
  CAP03 --> CAP04
  CAP03 --> CAP05
  CAP04 --> CAP06
  CAP05 --> CAP06
  CAP14 --> CAP06
  CAP01 --> CAP07
  CAP05 --> CAP08
  CAP07 --> CAP08
  CAP01 --> CAP09
  CAP08 --> CAP10
  CAP09 --> CAP10
  CAP10 --> CAP11
  CAP06 --> CAP12
  CAP11 --> CAP12
  CAP11 --> CAP13
  MoodRing010 --> CAP13
  CAP05 --> CAP14
  CAP08 --> CAP14
```

An arrow runs from a brief to one that needs it. Briefs with no arrow between them can run at the same time.

## What a draft is

Each file here is a draft of one GitHub issue, in the form of `.github/ISSUE_TEMPLATE/brief.md`. Read a draft, change what is wrong, then create its issue. Two things in a draft are not in the issue form. A section named "Settle before building" lists what the spec leaves open: the session asks about it first and does not decide it. A rule marked "Added in drafting" is in neither the spec nor the contract: confirm it or strike it.

To create the issues once the drafts are right:

```sh
for tier in fable opus sonnet; do gh label create "model:$tier" --force; done
for f in docs/briefs/[A-Z]*-[0-9]*.md; do
  gh issue create \
    --title "$(sed -n 's/^title: "\(.*\)"$/\1/p' "$f")" \
    --label "$(sed -n 's/^label: //p' "$f")" \
    --body "$(tail -n +8 "$f")"
done
```

This loop has not been run. Try it on one file first.

## Notes

- A brief's number is its name, not its place in line. CAP-14 was added after the others and runs before CAP-06. The table and the graph give the order.
- The contract is pinned at 0.2.0, which CAP-07, CAP-10 and CAP-11 assume.
- `openapi/auth-v1.yaml` was approved on 6 December 2026. CAP-06 builds exactly what it says.
- No brief waits on CAP-02 to be built, but the tests for every later brief run in the harness it adds. Merge it before the tests for CAP-03 are written.
- The path leaves three things out on purpose, and each brief says so. The verification email goes out through one stand-in function, because the mail layer comes later. Nobody is told about a new request or its decision until notifications exist. Turnstile is the only captcha provider at first, though the spec wants Google reCAPTCHA at launch as well.
- Six briefs carry `model:fable`: CAP-01, 03, 04, 06, 08 and 11. Each is on the list in `AGENTS.md`: upgrade steps, the caller and the session, sign-in and tokens, the permission check, or work where a half-applied change loses data.

## After these, not drafted yet

Later briefs depend on what the first ones settle, so they are listed and not written.

| Area | Work |
| --- | --- |
| Accounts | Password reset, email change, two-step sign-in, closing an account, the breached-password check, Google reCAPTCHA |
| Organizations | Editing an org, locations and hours, geocoding, social accounts, uploads, edit history and revert, suspend, archive, delete and purge |
| Members | Invitations, claims, removal requests, roles on a member, leaving an org, admin tools |
| Messages | Notification types and inboxes, the mail queue, email templates, opt-outs and the mail log |
| Legal | Versioned documents and acceptance records |
| Platform | Credentials, contacts and activity, privacy exporters and erasers, cookie consent, analytics through Backplane, translation |
| Dashboard | The dashboard shell, status screens, the rest of the wizard, addon sections and steps |
| Admin | Organizations, Contacts, Inbox, Settings, Tools, the install wizard |
| HELM | Directories and listings, taxonomies and proposed terms, the duplicate check, imports, public blocks, the listing metaboxes |
| Capstan Events | Sources and keys, feeds, sync and reconciliation, the calendar adapter, the content wrapper, duplicates |
| Later still | Remote mode's driver, which needs its own spec first |
