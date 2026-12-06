---
title: "CAP-06 Sign-up, email verification and sign-in"
label: model:fable
---

<!-- A draft. It becomes a GitHub issue once a person has read it. See README.md in this folder. -->

## Build

The local-mode routes under `capstan/v1/auth` for signing up, verifying an email address, asking for the verification email again, signing in and signing out. With them come the captcha interface, with Cloudflare Turnstile as its first provider, and the password rule.

## Read first

- `docs/specs/capstan-core.md`, section "Signup"
- `docs/specs/capstan-core.md`, section "Account states"
- `docs/specs/capstan-core.md`, section "Security requirements"
- `docs/specs/capstan-core.md`, section "Passwords"
- `docs/specs/capstan-core.md`, section "Shared user accounts"
- `docs/specs/capstan-core.md`, section "Cached pages"
- `docs/specs/capstan-core.md`, section "Cross-cutting requirements"
- `contract/RULES.md`
- `contract/schemas/capstan/discovery.json`

## Rules this brief is responsible for

Each one gets a test.

- [ ] Signing up creates an unverified account with no organization access, signs the visitor in and sends a verification email.
- [ ] An unverified account is refused everything except its own status and the resend.
- [ ] Following the emailed link makes the account active.
- [ ] A verification token is random, single-use, short-lived and stored hashed.
- [ ] The resend is limited to one an hour. Sign-up, sign-in and the resend are limited by address and by account.
- [ ] A failed sign-in gives the same answer for a known and an unknown address.
- [ ] Signing up with an address already on a multisite network creates no second user and does not reveal that the address exists.
- [ ] The sign-up and sign-in forms carry the captcha, and it is checked on the server.
- [ ] A password is at least 12 characters, with no other rule.
- [ ] No token, password or captcha response reaches a log, an event or an error message.
- [ ] Only a short-lived form token from `POST /form-tokens` lets a public form through.

## Settle before building

- Rule 17 of the contract puts these routes under `capstan/v1/auth` and leaves their shapes open. Propose each route's request and answer in the pull request, and wait for a person to approve them before building.
- The mail layer is not built. Send the verification email through one function that the mail brief later replaces, and say so in the pull request.

## Not in this brief

- Recording which version of the site terms and privacy policy was accepted, and keeping sign-up closed until both are published. Both need the documents brief, and sign-up is not finished until it lands.
- Password reset, email change and two-step sign-in.
- The breached-password check.
- Google reCAPTCHA, which the spec also wants at launch.
- The pages themselves. The wizard's screens are in CAP-12.

## Depends on

- CAP-04
- CAP-05
