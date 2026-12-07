---
title: "CAP-06 Sign-up, email verification and sign-in"
label: model:fable
---

<!-- A draft. It becomes a GitHub issue once a person has read it. See README.md in this folder. -->

## Build

The five local-mode routes in `openapi/auth-v1.yaml`: sign up, verify an email address, send the verification email again, sign in and sign out. With them come the captcha interface, with Cloudflare Turnstile as its first provider, the password rule, and the acceptance records that sign-up writes.

## Read first

- `docs/specs/capstan-core.md`, section "Signup"
- `docs/specs/capstan-core.md`, section "Account states"
- `docs/specs/capstan-core.md`, section "Security requirements"
- `docs/specs/capstan-core.md`, section "Passwords"
- `docs/specs/capstan-core.md`, section "Shared user accounts"
- `docs/specs/capstan-core.md`, section "Cached pages"
- `docs/specs/capstan-core.md`, section "Cross-cutting requirements"
- `docs/specs/capstan-core.md`, section "Acceptance points"
- `docs/specs/capstan-core.md`, section "Acceptance rules"
- `openapi/auth-v1.yaml`
- `contract/RULES.md`
- `contract/schemas/capstan/discovery.json`

## Rules this brief is responsible for

Each one gets a test.

- [ ] Each route takes and answers what `openapi/auth-v1.yaml` says, and a test checks every answer against that file.
- [ ] Signing up creates an unverified account with no organization access and sends a verification email. It starts no session.
- [ ] Sign-up and the resend answer in the same way for a new address and for one that already has an account.
- [ ] For a new account, sign-up writes an acceptance record for the site terms and for the privacy policy, with the version shown and the context signup.
- [ ] Sign-up is refused unless the versions sent are the current published ones, and stays closed while either document has no published version.
- [ ] An unverified account is refused everything except its own status and the resend.
- [ ] Following the emailed link makes the account active and starts its session.
- [ ] The resend works for a signed-in account that is unverified, and for anyone who sends the address with a form token.
- [ ] A failed sign-in answers 401 with `sign_in_failed`. An account that can reach wp-admin answers 403 with `use_wordpress_login` once its password is right, and no session starts. Sign-up answers 403 with `signup_closed` while a document is unpublished.
- [ ] A verification token is random, single-use, short-lived and stored hashed.
- [ ] The resend is limited to one an hour. Sign-up, sign-in and the resend are limited by address and by account.
- [ ] A failed sign-in gives the same answer for a known and an unknown address.
- [ ] Signing up with an address already on a multisite network creates no second user and does not reveal that the address exists.
- [ ] The sign-up and sign-in forms carry the captcha, and it is checked on the server.
- [ ] A password is at least 12 characters, with no other rule.
- [ ] No token, password or captcha response reaches a log, an event or an error message.
- [ ] Only a short-lived form token from `POST /form-tokens` lets a public form through.

## Settle before building

- The mail layer is not built. Send the verification email through one function that the mail brief later replaces, and say so in the pull request.

## Not in this brief

- Password reset, email change and two-step sign-in.
- Joining this site as a person who already has a user on the same network.
- The breached-password check.
- Google reCAPTCHA, which the spec also wants at launch.
- The pages themselves. The wizard's screens are in CAP-12.

## Depends on

- CAP-04
- CAP-05
- CAP-14
