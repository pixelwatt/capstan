---
title: "CAP-12 The frontend toolchain and the wizard's first steps"
label: model:opus
---

<!-- A draft. It becomes a GitHub issue once a person has read it. See README.md in this folder. -->

## Build

The build for scripts and styles, with the linter and the browser tests the frontend rules call for. On it, the Add my organization wizard from account creation to submit: create account, verify email, about you, organization details, and review and submit. It reads and writes through REST only.

## Read first

- `docs/specs/capstan-core.md`, section "Add my organization wizard"
- `docs/specs/capstan-core.md`, section "Signup"
- `docs/specs/capstan-core.md`, section "Account states"
- `docs/specs/capstan-core.md`, section "Frontend styles"
- `docs/specs/capstan-core.md`, section "Cached pages"
- `docs/specs/capstan-core.md`, section "Cross-cutting requirements"
- `docs/specs/capstan-core.md`, section "What WCAG 2.2 adds in practice"
- `docs/specs/capstan-core.md`, section "Designated pages"
- `AGENTS.md`
- `docs/README.md`

## Rules this brief is responsible for

Each one gets a test.

- [ ] Progress is saved as a draft request, so a person can leave and come back.
- [ ] Editing a step from the review screen returns to the review screen.
- [ ] Submit creates one request, and no step asks again for something an earlier step collected.
- [ ] Nothing posts to `admin-ajax.php` or `admin-post.php`.
- [ ] The page's HTML holds no token and nothing about the visitor, so a page cache can store it.
- [ ] Organization details asks for the name, which is required, and for the website, the primary phone, the EIN and the contact email with its switch to show it publicly, which are not.
- [ ] The EIN is marked optional, with a line that says what it is used for and that it is not shown publicly.
- [ ] The review screen shows every answer grouped by step, each with an Edit link.
- [ ] After sign-up the wizard shows the check-your-email step with a resend, and needs no session for it.
- [ ] Following the emailed link signs the person in and returns them to the wizard where they left it.
- [ ] The wizard is a block.
- [ ] Styles follow Frontend styles: Sass source, custom properties declared in a token file, and block, element and modifier class names. Stylelint passes.
- [ ] Every screen passes an automated WCAG 2.2 AA check, and every control can be used with the keyboard alone.

## Settle before building

- The spec does not name the token file's format. Propose it in the pull request before writing tokens.

## Not in this brief

- The read-first step, locations, social accounts and addon steps.
- The logo and its background color. `POST /uploads` needs an org, and none exists before approval, so the contract has to change first.
- The agreement checkbox on the review screen, which needs the documents brief.
- The setting that says which page holds the wizard.
- The dashboard shell and the status screens beyond the verify screen.

## Depends on

- CAP-06
- CAP-11
