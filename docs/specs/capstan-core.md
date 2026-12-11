# Capstan Core Spec

> **Snapshot.** This is a copy of the living document [Capstan Core Spec](https://claude.ai/artifact/9EJwPCnbKKUgEPrUQ8KkQv) at revision 188, taken on 11 December 2026. The living document is the original. Never edit this file: when a spec changes, the copy is replaced as a whole (see docs/README.md).

Nov 15, 2026 · @Rob

Capstan is the required core plugin that every addon runs on, starting with HELM. It owns people, organizations, permissions, the frontend dashboard, notifications, legal documents and the API contract. Addons own their own features and reach everything else only through Capstan's public services.

## How the parts fit together

_Diagram in the living document: architecture · two clients, the WordPress site, the external system._

The dashboard only ever calls the REST contract. In local mode Capstan answers it from the site's database, and in remote mode it passes the call to the external system. Admin screens and addons call Capstan's services directly. Branded mobile apps, built for select customers of the hosted system, call the same contract on the external system.

## Scope

Capstan owns what more than one addon needs, and nothing else. A feature moves into Capstan only when HELM needs it now.

| Area | Capstan provides | An addon supplies |
| --- | --- | --- |
| People | Contacts, accounts, sign-in, email verification, profile, activity log | Activity types |
| Organizations | Org record, locations, membership, links from content to orgs | Content that belongs to an org |
| Access | One permission check, roles and bindings, the approval queue | Its capabilities, roles and request types |
| Frontend | Dashboard shell, onboarding wizard, sign-in pages | Dashboard sections and wizard steps |
| Messaging | Notification store, inboxes, mail queue | Notification types and email templates |
| Legal | Versioned documents, acceptance records | Its own documents and acceptance points |
| Secrets | Encrypted credential storage | The credential slots it needs |
| Platform | REST contract, discovery, remote mode, captcha, cookie consent, audit log | REST resources under its own namespace |

The organization is the center of the model. A person signs in, lands in an organization (or picks one), and every addon's content for that organization appears as sections of one dashboard.

## Site modes and the primary org

Capstan runs in multi-org mode or single-org mode. The mode changes only which screens and options appear. Data is stored the same way in both, so a site can switch at any time.

| Area | Multi-org mode | Single-org mode |
| --- | --- | --- |
| Organizations | Many, added through the wizard, claims or by admins | One in use: the primary org, created during setup |
| Add my organization and claims | Offered | Hidden, and their routes refuse requests |
| Public signup | Leads to adding or claiming an org | Creates a personal account, for addons such as Participation. Members join by invitation. |
| After sign-in | The org dashboard, the org list or a status screen | Members go to the primary org's dashboard. Everyone else goes to their personal dashboard. |
| Org switcher and org list | Shown when a person has several orgs | Hidden |
| Admin Organizations screen | A list of orgs | One Organization screen for the primary org |
| Addon content | Belongs to an org chosen when it is created | Belongs to the primary org automatically, and org pickers are hidden |

- Single-org mode is still org-scoped data with one org in it. The permission check, the tables and the API are identical in both modes, and no access decision reads the mode.
- Moving from single to multi needs no migration. The primary org stays primary and new orgs can be added.
- Moving from multi to single needs a primary org. Other orgs are hidden, not deleted, and come back if the site returns to multi-org mode (decision 16).

### Primary org

- One org can be marked as the primary org. The choice is a site setting that holds the org's UUID.
- In multi-org mode marking one is optional. In single-org mode the one org is always primary.
- The primary org supplies the logo and name in the default email layout, is the default org for content admins create, and is the identity the site reports through API discovery.

## Multisite

Capstan supports WordPress multisite, with each site running its own independent copy. Sites share nothing in Capstan: each has its own tables, settings, site mode, data mode, orgs and documents. This is unrelated to multi-org mode, which is about several orgs on one site. The usual case is a network where one site uses Capstan.

| Area | Rule |
| --- | --- |
| Activation | Works when activated on one site or across the network. Tables are created per site the first time Capstan loads there, so a site added later needs no extra step. |
| Storage | Tables use the site's own table prefix. Settings are site options, never network options. Caches and transients are per site. |
| Isolation | Capstan never reads another site's data and never switches site context. |
| Addons | Addons follow every rule in this table for their own tables, settings and jobs. Each addon checks for Capstan on the current site and does nothing when it is absent, which covers an addon activated across the network while Capstan is active on only some sites. |
| Super admins | WordPress gives super admins every capability on every site, so they pass `capstan_manage` everywhere. |
| Scheduled work | Action Scheduler runs per site, and a site's queue only advances when that site's cron runs. The documentation recommends a system cron that calls the site using Capstan. |
| Uploads | Logos and photos count against the network's storage quota and file type rules for that site. |
| Uninstall | Deleting the plugin removes data only on sites that chose removal. Deleting a site drops that site's Capstan tables. |
| Remote mode | Set per site. Two sites on one network can use different modes or different external systems. |

### Shared user accounts

WordPress keeps one user table for the whole network, so this is the one place where sites are not independent.

- A Capstan account is a per-site record that points at a network user. The same person can hold Capstan accounts on two sites, each with its own orgs, roles and document acceptances.
- Signup with an email that is already on the network does not create a second user and does not reveal that the address exists. The person sees the usual "check your email" screen, and the email asks them to sign in with their existing password. Signing in and accepting this site's terms creates their Capstan account here.
- Being signed in to the network is not the same as having an account on this site. Capstan checks for its own account record, and a signed-in person without one is treated as a visitor who can join.
- Passwords and email addresses belong to the network user, so a reset or an email change on one site applies on every site.
- Closing or erasing an account removes the person from this site and erases their Capstan data here. The network user is deleted only when Capstan created it and it belongs to no other site (decision 24).
- When a network admin removes a user from the site or deletes the user, Capstan ends that account's memberships and role bindings on this site.
- User meta is shared across the network, so Capstan keeps account data in its own tables and gives any user meta key the site's prefix.
- Generated login names follow the network's rules, which are stricter than a single site's.
- Contacts and activity are per site, like everything else in Capstan. The same person on two sites has a contact on each.

### Testing on multisite

The test suite runs once on a single site and once on multisite. The multisite run adds a second site and checks three things: a member on one site cannot read or change anything on the other while signed in, signup with an existing network email follows the rules above, and removing a user from a site ends their access.

## Architecture rules

These rules let the same addons run whether the data lives in WordPress or in the external system.

1. **Service layer.** Addons, dashboard sections and admin screens call Capstan services, such as `capstan()->orgs()->get( $uuid )`. They never query Capstan's tables, post meta or users directly.
2. **REST is the dashboard's only interface.** The frontend dashboard and onboarding wizard read and write through versioned REST routes with published schemas. Nothing posts to `admin-post.php` or `admin-ajax.php`.
3. **Stable IDs.** Every Capstan record has a UUID. URLs, REST payloads and addon references use the UUID, never a WordPress post, user or row ID.
4. **Accounts are mapped.** Records point at a Capstan account, and in local mode each account maps to one WordPress user.
5. **One event dispatcher.** Services emit domain events such as `org.approved` and `member.invited`. Notifications and the audit log subscribe to them, and webhooks can later. An event is held until the change that caused it is saved, so nothing reacts to a change that was undone. The audit entry is written with the change, and the change fails if the entry cannot be written. Every other listener runs afterwards on its own: one that fails is logged, the rest still run, and the change stands (decision 67).
6. **Portable data.** Structured values are stored as JSON, never serialized PHP. Timestamps are UTC.
7. **Core never references an addon.** Addons reach Capstan only through the registration API below.

### Addon registration API

| An addon registers | What it does |
| --- | --- |
| Itself | Declares its name, version and the minimum Capstan API version it needs |
| Dashboard section | Adds a section to the organization or personal dashboard |
| Onboarding step | Adds a step to the Add my organization wizard |
| Request type | Adds a kind of request to the approval queue, with its approve and reject handlers |
| Notification type | Declares channels, delivery stream and who can trigger it |
| Document | Registers a versioned document and where it is accepted |
| Capability | A namespaced permission string, with the built-in roles that include it |
| Credential slot | Declares an API key the addon needs, for the site or per organization |
| Install step | Adds a step to the setup wizard |
| Consent service | Declares a third-party service that needs cookie consent |
| Role | A built-in bundle of capabilities for one job |
| Email template | A message's default subject and HTML, with the variables it can use |
| Activity type | Turns one of its domain events into a line in a person's activity, with the wording shown for it |

### Dependencies and versions

- Each addon declares `Requires Plugins: capstan`, which blocks activation when Capstan is missing.
- That header does no version check. Each addon compares its minimum against Capstan's API version on load and disables itself with an admin notice if the core is too old.
- The test suite includes a minimal test addon that registers one of each item above. It proves the API works without HELM's internals.
- **The test addon is for tests only.** It also supplies the callers and the known records that the contract tests ask for, through WP-CLI commands and nothing else. It runs only where WordPress reports a local environment, it is switched off anywhere else, and it is never part of a release (decision 81). It adds no way to sign in (decision 82). No plugin, the core included, holds code that empties Capstan's records for a test: the test site is reset from outside WordPress (decision 83).
- **The API version is a whole number**, such as 1. It only ever means a minimum, so an addon that asks for 1 runs on 2. It rises by one each time the registration API or a service gains something an addon can depend on. A change that would break addons is a new major version of Capstan, and this check does not cover it (decision 70).
- A declaration that is not a whole number from 1 up, written without leading zeros, switches the addon off with a notice that says the declaration cannot be read. So 1.0, 01 and 0 are all refused (decision 80).
- **Addon names are unique.** A second addon that announces a name already taken is switched off with a notice (decision 71). The name belongs to the first addon that announces it, even when that addon is itself switched off, and the notice names the second addon's plugin folder (decision 80).
- **How an addon announces itself.** Capstan fires the action `capstan_register_addons` once, when plugins have loaded, and the addon adds itself there. On a site where Capstan is not active the action never fires, so the addon does nothing (decision 77).
- **Switched off** means the addon stays active as a plugin and does nothing: Capstan never calls its registration, and it does not deactivate the plugin. These notices go to people who can manage plugins on the site (decision 77).

### Licence, distribution and requirements

- **Licence.** Capstan, HELM and Capstan Events are released under the GPL, version 2 or later. That is WordPress's own licence and the one WordPress.org recommends for plugins, and "or later" keeps libraries under GPL version 3 or Apache 2.0 usable. The hosted system and the mobile apps are separate products and are not covered by it.
- **Bundled code.** Every library shipped inside a plugin must have a GPL-compatible licence. Code under any other licence is loaded from its provider as a documented service, or not used (see Maps token).
- **Distribution.** The plugins are published on WordPress.org and as GitHub releases, built from the same tags. Sites receive updates through WordPress.org.
- **Repositories.** Two public repositories under the pixelwatt account. The first, capstan-contract, holds the contract: the OpenAPI files, the record schemas, the capability list and the contract tests. It is under the MIT licence, so that the hosted system and the apps can use it without taking on the GPL. The second, capstan, holds Capstan, HELM, Capstan Events and the test addon under the GPL, with the contract pinned to a tagged release. Each plugin is released from its own tag, such as helm-1.0.0 (decision 55). The test addon is never part of a release (decision 81).
- **PHP.** PHP 8.1 or newer, declared in each plugin's header so that WordPress refuses to install or update on anything older. Tests run on every PHP version from 8.1 up that WordPress lists as compatible with at least one of its versions. A new PHP release joins the tests when WordPress first lists it, not on the day it comes out (decision 84).
- **WordPress.** WordPress 7.0 or newer, declared in each plugin's header. Tests run on 7.0 and on the two newest releases. The newest runs on every tested PHP version, and each older one runs on PHP 8.1 and on the newest PHP that WordPress lists for it (decision 84). The specs themselves need only 6.5, for the Requires Plugins header, so the floor is a support choice.
- **Outside services.** Each plugin's readme names every outside service it can contact, what is sent and when, with links to that service's terms and privacy policy (decision 43).

### Schema versions and upgrades

- Capstan and each addon store a schema version in a site option, separate from the plugin's version number.
- Every change to a table or to stored data is a numbered upgrade step. On load, a plugin compares its stored schema version with the one it ships and runs the missing steps in order, each once.
- A step that fails stops the run, leaves the stored version where it was and shows an admin notice. Steps are written so that running one again is safe.
- A step that touches many rows runs in batches through Action Scheduler, and the admin sees its progress.
- On multisite each site has its own schema version and upgrades the first time it loads after an update.
- An addon's step can require a minimum Capstan schema version. The version check under Dependencies already stops an addon from loading against an older core.
- Downgrades are not supported. The upgrade tests start from every earlier released schema (decision 45).
- **The stored version only moves forward**, one step at a time, and only one request at a time upgrades a site. A request that arrives while another is upgrading runs nothing.
- **A failed step is remembered**: its number and the time, never the error's message. Capstan tries again no sooner than 15 minutes after a failed attempt, and the notice stays until the step succeeds. A run that died before it finished counts as failed, from the last moment it was known to be alive, so its step is tried again once that moment is 15 minutes old (decision 72).
- **A downgrade** leaves a site with a schema newer than the code. Capstan shows a notice that says to update it, and runs no step (decision 73).
- **While a site's schema is not current**, every Capstan service refuses with one error, and nothing reads or writes Capstan's tables. Addons still register. This covers a failed step, an upgrade under way in another request, and a downgrade (decision 74).
- **Steps run only where the data is local.** On a site whose data mode is not local, no step runs and the stored version stays where it is. The missing steps run once the site's mode is local (decision 75).
- **A step changes tables and stored data directly.** It calls no Capstan service and emits no event, because services expect the schema the code ships. The permission check, the callers and the dispatcher refuse during an upgrade, as every other service does (decision 78).
- **While another request is upgrading**, people who can manage plugins see a notice that says Capstan is updating its data and that its features are unavailable until the update finishes (decision 79). When a failed step is remembered, only its notice shows, because it already says so.

### Identifiers

- PHP namespace `Capstan\`, and the `capstan_` prefix for functions, hooks, options and tables.
- REST namespace `capstan/v1`. Addons use their own, such as `helm/v1`.
- A site setting holds the mode: `local` or `remote`.

## Data model

Capstan keeps its records in custom tables behind the service layer. The one exception is document versions, which are posts so admins get the native editor.

| Record | Key fields | Notes |
| --- | --- | --- |
| Account | UUID, contact, WordPress user, attribution preference, status | Status is unverified, active or locked. An account does not need an organization. Its name and email are held on its contact and kept in step with the WordPress user. |
| Contact | UUID, email, first name, last name, account (optional), how it was created, created at, do not email (with who set it, when and why) | The base record for a person. Every account has one, and a contact may have no account. See Contacts. |
| Contact and org link | Contact, org, how the link began, mailing consent (never asked, subscribed or unsubscribed), consent source, consent time | One per contact per org. Everything an org knows about a contact hangs from it. See Contacts. |
| Organization | UUID, name, slug, logo, logo background color, website, primary phone, EIN, contact email and whether it is shown, status, parent org (unused in v1). Social media accounts are separate rows, described under Social media accounts | Status is active, suspended, archived or deleted. An org exists only once its request is approved or an admin creates it (decision 65). An org can have no members (unclaimed) and no listing. |
| Location | UUID, org, name, address line 1, address line 2, city, state or province, postal code, country, latitude, longitude, phone, time zone, hours note. Opening hours are stored as separate rows, described under Hours of operation | Belongs to the org. Latitude and longitude are filled only when a geocoding option that allows storage is selected, along with where the coordinates came from (see Geocoding modes). Country is a two-letter code that defaults to the site's default country. An org can have none, one or many. |
| Membership | UUID, org, account, status, added by | Status is pending, active, suspended or removed. Access comes from the membership's role bindings. |
| Ownership link | Object type, object UUID, org, primary flag | Ties addon content to one or more orgs. v1 writes one primary org per object. |
| Request | UUID, type, org, requester, payload, status, decided by, decision note | One row per item in the approval queue. |
| Credential | UUID, scope (site or org), slot, encrypted value, last four characters, set by | See Credentials. |
| Notification | UUID, type, recipient (a contact, or a bare address for an invitation), org, object reference, data, created, read at |  |
| Notification preference | Contact, type, channel, on or off |  |
| Document version | UUID, document key, version number, content, content hash, material flag, change summary, published at | A post in a non-public post type. |
| Acceptance | UUID, contact, account (when signed in), org (optional), document version UUID, context, timestamp | Also records versions that were displayed without a checkbox. |
| Audit entry | UUID, event, actor, org, object, data, timestamp | Written from domain events. Never holds secrets or message bodies. |
| Activity | UUID, contact, org (optional), type, object reference, source, actor (optional), occurred at | Written from domain events through registered types. Holds references only. See Activity. |
| Mail log | Notification UUID, type, org, status, timestamps | Metadata only. |
| Role | UUID, key, name, list of capabilities, built-in flag, org (unused in v1) | Built-in roles are defined in code by Capstan and addons. Capabilities are registered in code and stored only as strings. |
| Role binding | UUID, membership, role, scope type (org or object in v1), scope UUID, expires at, granted by | The only record that grants access inside an org. See Permissions. |
| Email template | Key, subject, HTML body, customized flag, updated at | One per message type, plus the global layout. Only customized templates are stored, and defaults live in code. |
| Site settings | Org mode (single or multi), primary org UUID, data mode (local or remote), activity retention, default country | Changing the org mode changes no other record. |

### Hours of operation

Each location has structured opening hours and a free-text note (decision 13).

| Part | Rule |
| --- | --- |
| Opening periods | One row per period: location, day of the week, opening time and closing time. A day can have up to three periods, such as a morning and an afternoon. |
| Closed days and unknown hours | A day with no periods is closed. A location with no periods at all has no stated hours, and only its note is shown. |
| Past midnight | A closing time earlier than the opening time means the period ends the next day. The period belongs to the day it opens. |
| Open all day | Stored as 00:00 to 24:00. |
| Time zone | Each location has a time zone, which defaults to the site's. Times are stored as local clock times and never converted to UTC, so they stay correct when daylight saving changes. If the site uses a fixed UTC offset instead of a named zone, the editor asks for a zone. |
| Note | Plain text up to 200 characters, for things like "Closed on federal holidays" or "By appointment only". |
| Holidays and one-off dates | Not in v1. The note covers them, and a table of dated exceptions can be added later without changing the weekly rows. |

- **Storage.** Periods are rows in their own table and not a serialized array, so a query for locations that are open now is possible later.
- **Editor.** One row per day with a Closed switch, opening and closing time inputs, an "Add hours" control for another period, and "Copy to weekdays". It refuses periods that overlap on the same day.
- **Open now.** This is never stored. It is worked out when needed from the current time in the location's time zone. On public pages it is worked out in the browser from the hours in the page, because a cached page would otherwise keep showing an old answer.
- **API.** Hours are returned as a time zone, a list of periods and the note. The shape maps directly to schema.org's opening hours format, so an addon can publish it for search engines.

### Social media accounts

An org can hold a list of social media accounts. They sit on the org so that any addon, an email layout or a site without a directory can use them.

| Subfield | Input | Rules |
| --- | --- | --- |
| Platform | Select | Facebook, Instagram, Bluesky, Threads, X (Twitter), Mastodon, TikTok, YouTube, LinkedIn and Other |
| Profile URL | URL | Required, and must start with `https`. For a named platform the address must be on that platform's own domain. Mastodon and Other accept any domain. |
| Label | Text, up to 40 characters | Optional, and required when the platform is Other. It tells apart several accounts on one platform, such as "Volunteers" and "Press". |

- **Entries.** An org can have up to 10. The member sets the order, and reordering has a keyboard alternative to drag and drop.
- **Why the domain is checked.** Changes to an approved org's details are not reviewed, so without the check an entry labelled Facebook could point anywhere.
- **Platform list.** Each platform is registered with its name, its allowed domains and its icon. A site or an addon can add or remove platforms with a filter.
- **Storage.** One row per account in its own table: org, platform, URL, label and position. Rows let the duplicate check match on a profile URL later.
- **Where it is edited.** The organization details step of the wizard, where it is optional, and the organization details section of the dashboard. It uses the same capability as the other org details and needs no approval.
- **Block.** Capstan provides a social links block that shows an org's accounts as icons with visible text: the label when there is one, and the platform name otherwise. An Other entry shows its label with a generic link icon. The block takes the org from its context, such as a listing in HELM, and falls back to the primary org, so it also works in a site footer. It is hidden when the org has no accounts.
- **Links.** Each link carries `rel="nofollow ugc noopener"`. Its accessible name is the visible text followed by the org's name.
- **Icons.** Icons ship with the plugin and are not loaded from a third party, so the block needs no consent.
- **API.** The org resource includes its accounts as a list of platform, URL and label.

### Contact email

An org can have one contact email, which is optional (decision 51).

- **Shown or hidden.** A switch on the org decides whether the address is shown publicly, for example on a HELM listing. It is off by default. When shown, the address is written through WordPress's obfuscation, so that simple harvesters cannot read it.
- **What Capstan sends to it.** Only notices about the org's own record, and only while the org has no members to tell: a claim was filed, a problem was reported, or the org is scheduled for deletion.
- **Stopping.** Each of those emails carries a link that stops further notices to the address, and the do-not-email flag applies to it.
- **Who can change it.** The org's managers and site admins. A person claiming the org cannot see a hidden address.
- **Where it comes from.** An admin enters it when adding an org, or it arrives as a column in HELM's bulk import. A member can add or change it later in the dashboard.

### EIN

An org can record its EIN (Employer Identification Number, the tax ID that the IRS issues). Many groups have none, and Capstan never depends on it (decision 57).

- **Optional.** No form, import or route requires an EIN. An org without one is treated the same in every way.
- **How it is asked for.** The field is marked optional wherever it appears: the wizard, the dashboard and an import. A line under it says what it is used for and that it is not shown publicly.
- **Who sees it.** The org's members and site admins. It never appears on a public page or in a public API answer.
- **What it is used for.** It is one of the signals HELM compares when it checks a submission for duplicates, and it counts only when both orgs have one. A shared EIN is a hint and not proof, because a fiscally sponsored project can use its sponsor's number.

The attribution preference is the person's choice between being named on edits ("Last updated by Jane Doe") and a generic line. The generic wording is a site setting that only admins can change.

## Accounts and sign-in

Organization users never see the WordPress login or admin, and nothing should tell them the site runs on WordPress. Capstan provides frontend signup, login, password reset and account settings, each rendered by a block on a designated page.

### Signup

1. The visitor enters an email address and a password, passes the captcha, and ticks an unchecked box accepting the site terms and privacy policy.
2. Capstan creates the account as unverified with no organization access and sends a verification email. It does not sign the visitor in, and it answers in the same way when the address already has an account (decision 69).
3. The visitor then sees a "Verify your account" screen, which offers a resend, limited to one per hour. Until the address is verified, a person who signs in sees that screen on every signed-in page.
4. Clicking the emailed link makes the account active, signs the person in and resumes whatever flow the visitor started.
5. The first screen after verification asks for first name, last name and the attribution preference.

There are no usernames. People sign in with their email address and password. WordPress still needs a login name for each user, so Capstan generates a random one that is never the email address and is never shown. A login name cannot be changed after it is created and an email address can, so the two are kept separate (decision 3).

### Account states

| State | What the person sees after signing in |
| --- | --- |
| Unverified | The verify screen |
| Active, no organizations or requests | A prompt to add or claim an organization |
| Active, only pending requests | The awaiting approval screen |
| Active, with organizations | The dashboard (see Dashboard and onboarding) |
| Locked | An account locked screen with a way to contact the site |

### Security requirements

- Login, signup, password reset and verification resend are rate limited by IP address and by account.
- Login failures and password reset requests give the same response for known and unknown addresses. Signup and the verification resend do too.
- Verification, reset and invitation tokens are random, single-use, short-lived and stored hashed.
- A link whose token is not used up at once, such as an invitation or a password reset, is swapped on arrival. Capstan checks the token, keeps it in a short-lived cookie that scripts cannot read, and redirects to the same page without it, as WordPress's own password reset does. The token then stays out of browser history, referrers and analytics (decision 62).
- Changing an email address requires confirming the new address and notifies the old one.
- Frontend-only accounts get the `capstan_member` role, which has no native WordPress capabilities. They are redirected away from wp-admin and never see the admin bar.
- No account or profile route accepts a role or capability parameter.
- Every unauthenticated form carries the captcha: signup, login, password reset and claim.

### Passwords

- A password must be at least 12 characters long, and there are no other composition rules. The rule applies at signup, at a reset and when a password is changed. Existing passwords are not affected until they are changed (decision 50).
- **Breached passwords.** A site setting, off by default, checks each new password against the Pwned Passwords list of passwords found in data breaches, and refuses a match. Only the first five characters of the password's hash leave the site. If the service cannot be reached, the password is accepted. The plugin's readme names the service.

### Two-step sign-in

Capstan supports a second step at sign-in. It is a site setting and is off by default (decision 50).

- **Setting.** Off, optional for each person, or required for chosen roles such as site admins and org managers.
- **Methods.** An authenticator app, or a code sent by email. A person can set up both. Email codes are required mail, so an opt-out never blocks them.
- **Recovery.** Setting up a second step issues one-time recovery codes. A site admin can reset a person's second step, which is written to the audit log and reported to the person by email.
- **Where it applies.** On Capstan's own sign-in page. A further option extends it to the WordPress login screen, for sites that run no other two-factor plugin.
- **Accounts with wp-admin access.** An account that can reach wp-admin cannot sign in at Capstan's page and is sent to the WordPress login screen. Another plugin's second step then always applies to that account, and Capstan's page cannot be used to get around it.
- **Other two-factor plugins.** When Capstan detects a known one, it shows a notice asking the admin to exclude the Capstan member role from that plugin's enforcement, because members cannot reach its setup screens in wp-admin.
- **Limits.** Code attempts are rate limited for each account, and the second step applies to every route that signs a person in.
- **What email codes cover.** They guard against a stolen or reused password. They do not guard against a compromised mailbox, because password resets go to the same address.
- **Remote mode.** People sign in at the external system, which offers the same choices. These settings apply in local mode.

## Contacts

A contact is the base record for a person. An account is a contact who can sign in. Every account has exactly one contact, and a contact may have no account (decision 28).

Version 1 creates a contact with every account and shows contacts to site admins. Contacts without accounts arrive later, from guest RSVPs in Capstan Participation and from imports in Capstan CRM. The record exists now so that activity, registrations and lists all point at the same person from the start.

| Record | Holds | Rules |
| --- | --- | --- |
| Contact | UUID, email, first name, last name, linked account (optional), how it was created, when, do not email | One per email address on a site. The email is stored in a normalized form. |
| Contact and org link | Contact, org, how the link began, mailing consent (never asked, subscribed or unsubscribed) with its source and time | One per contact per org, created the first time a contact does something with that org. Everything an org knows about a contact hangs from this row (decision 29). |

- **Which record points where.** Records about taking part point at the contact: activity, registrations, mailing consent, email preferences and acceptances. Records about operating the system point at the account: memberships, role bindings and audit entries.
- **Linking an account to an existing contact.** When someone signs up with an email that already belongs to a contact with no account, the two are linked only after the email is verified. Until then the new account cannot see the contact's history, so nobody can claim another person's record by typing their address.
- **What an org can see.** Wherever org-level access is granted, a member sees a contact only when that contact has a link to their org, and then sees only that link and that org's activity. They are never shown that the contact is linked to another org. Site admins see everything.
- **Who can change what.** A person edits their own name and email through their account. A site admin can correct any contact. An org changes only its own link.
- **Consent.** The link records whether the person agreed to that org's mailings, in three states: never asked, subscribed and unsubscribed. It also records how and when. A site-wide do not email on the contact overrides it (see Email opt-outs). An unsubscribe is kept as a hashed entry after the contact is deleted, so the address is not mailed again by mistake.
- **Capabilities.** `capstan.contact.view`, `capstan.contact.edit` and `capstan.contact.export` are registered in v1 and scoped to an org. No built-in role includes them in v1, so only site admins see contacts until Capstan CRM adds an org-level view.
- **Single-org mode.** Each contact has at most one link, so the two records read as one.
- **Privacy requests.** WordPress's export and erase tools include a person's contact, links and activity. Erasing removes them and keeps only the hashed unsubscribe.
- **Merging.** Merging two contacts is not in v1. Contact UUIDs are never reused, so a later merge can redirect the old one.
- **Admin screen.** Capstan, Contacts lists contacts with search. A contact's screen shows their details, their orgs and their activity.

## Activity

Activity is the record of what a person has done with the site and its orgs, such as signing up, joining an org, sending an RSVP or attending an event. It is stored from v1 because history cannot be filled in afterwards (decision 30).

|  | Audit log | Activity |
| --- | --- | --- |
| Question it answers | Who changed what | What has this person done with this org |
| Centered on | The person who acted | The person it is about |
| Who reads it | Site admins | Site admins in v1, and later org members with the capability |
| Scope | The site | An org, or the site for things like signing up |
| How long it is kept | As long as the site keeps it | The retention period |
| Privacy requests | Kept | Exported and erased with the contact |

- **What a row holds.** The contact, the org when there is one, the type, the object it refers to, the source, the person who did it when that was someone else, and the time. It holds references only, never free text or message bodies.
- **Source.** The source says how it happened: which form, an import, an invitation or an admin's action. "Signed up through the volunteer form" and "Added by an admin" are one type with different sources.
- **How rows are written.** Capstan and addons register activity types. Each type names the domain event it comes from and the wording shown for it, and the dispatcher writes the row when that event fires. Addons therefore add data and no code. An addon can also record an activity directly through Capstan's service, for cases such as a form plugin.
- **Types in v1.** Account created, email verified, joined an org, left an org, invitation accepted, document accepted, and organization claim filed and decided. HELM and Capstan Events add their own, and Capstan Participation will add RSVP, cancellation and attendance.
- **View in v1.** A contact's screen in wp-admin shows their activity as a timeline, newest first, with filters for org and type. It is for people with `capstan_manage`.
- **Org-level view.** `capstan.activity.view` is registered in v1 and scoped to an org, and no built-in role includes it in v1. Capstan CRM adds the dashboard view, where a member sees only their own org's rows.
- **Retention.** A site setting removes activity older than a chosen age: 6, 12 or 24 months, or never. The default is 24 months, and the install wizard asks for it (decision 31).
- **Why retention matters here.** A history of who attended what is the most sensitive data Capstan holds. Keeping less of it limits what a breach or a legal demand can expose.
- **Exports.** Exporting activity needs `capstan.contact.export`, and every export writes an audit entry.

## Organizations and membership

The organization is the unit everything else hangs from. Listings, event feeds, events and future volunteer opportunities belong to an org, and people get access by being members of it.

### How an organization is created

| Path | Who | Result |
| --- | --- | --- |
| Add my organization | A verified account, through the onboarding wizard | The org, the membership and the addon content are all held in one request, and none of them exists until an admin approves it |
| Created by an admin | A site admin in wp-admin, directly or while creating addon content such as a listing | Org is active with no members (unclaimed) |

Addon content always needs an org. When an admin creates a listing, they pick an existing org or create one on the spot, so event feeds and later members have a home.

### How a person becomes a member

| Path | Steps | Approval |
| --- | --- | --- |
| Add my organization | The submitter becomes the first member when the request is approved | Admin |
| Claim | A "Claim this organization" link appears for orgs with no active members. The person gives first name, last name, their role at the organization, a work email address and attribution preference, and an account is created if they have none. The work email is verified with a link, like the account's email, before the claim reaches an admin. The admin sees the role and whether the work email's domain matches the org's website. When the claim is filed, Capstan emails the org's contact email, where one is on record, so the organization hears about it. The email carries a signed link to say the claim is not theirs, which flags it for the admin without needing an account. Access starts only after the email is verified and an admin approves (decision 11). | Admin |
| Invitation by a member | A member enters the invitee's email. The request goes to an admin first, and no account is created or changed until it is approved. The invitee then gets an email, signs in or creates an account, and accepts. | Admin |
| Added by an admin | The admin picks an existing user or enters a new email. A new account gets the `capstan_member` role and an email pointing to the login and password reset pages. | None |

- Existing members can add another organization or claim one. Both still need admin approval, but skip account creation and email verification.
- An admin can add an existing member to more organizations without approval.
- An existing WordPress user with another role keeps that role. Access comes from the membership's role bindings, so no WordPress role is added or changed.
- When a member invites someone, the screen warns that the new member will share access to the org's event feeds and their API keys (see Credentials).

### Removing access

- A member can request another member's removal. The form asks for more information and the request goes to the approval queue.
- Admins can remove or suspend any member from the org's Manage members screen.
- Every permission check reads the membership table, so access ends on the next request after removal or suspension.
- An org whose last member is removed becomes unclaimed again.

### Admin tools

- An Organizations screen lists every org with its status, member count and linked addon content.
- Each org has "Add member" and "Manage members" actions. Addons can show the same actions on their own list tables.
- Manage members lists an org's members, with remove and suspend controls. Clicking a member opens the WordPress user editor.
- The user editor gains a section listing that user's organizations. Each one links to that org's Manage members screen.

### Suspending, archiving and deleting an org

Each state has one rule, and every addon follows it (decision 49).

| State | Set by | Public content | Members | Feeds and keys |
| --- | --- | --- | --- | --- |
| Suspended | A site admin, for example while a reported problem is looked into | Unpublished | Can sign in and read their dashboard, but cannot edit or publish | Feeds pause. Keys are kept |
| Archived | A site admin, or an org manager's request that an admin approves, for an org that has closed or left | Unpublished | Lose dashboard access to the org | Feeds stop and stored keys are deleted |
| Deleted | A site admin | Unpublished | Lose dashboard access to the org | Feeds stop and stored keys are deleted |

- **Undoing.** A site admin can lift a suspension or restore an archived org. Its content returns in the state it had. Keys deleted on archiving have to be entered again.
- **Deleting is soft for 30 days.** The org disappears at once for everyone but site admins, who can restore it during that time. After 30 days Capstan permanently removes the org, its locations, memberships, role bindings, contact links, edit history, uploads and everything addons hold for it.
- **What is kept.** Acceptance records and audit log entries are evidence, so they stay and refer to the org by its UUID and its name at deletion. A contact stays if they have an account or a link to another org, and a contact left with neither is deleted.
- **Addons.** Capstan fires one event for each change: suspended, archived, restored, deleted and purged. Each addon registers what it does with its content. HELM unpublishes or removes the listing, and Capstan Events pauses or removes feeds and events.
- **Notices.** The org's members are told when it is suspended, archived or scheduled for deletion, with the date the deletion becomes permanent.
- An unclaimed org follows the same rules.

**Who can read an org that is not active** (decision 66). It is hidden, and so is everything that belongs to it. Every page and route answers "not found" to a person who may not read it, and lists leave it out.

| State | A visitor, or a signed-in person who is not a member | A member | A site admin |
| --- | --- | --- | --- |
| Active | Reads the public fields | Reads, and acts as their roles allow | Reads and acts |
| Suspended | Not found | Reads, and changes nothing | Reads and acts |
| Archived or deleted | Not found | Not found | Reads and acts |

A public answer that said "suspended" would announce an unresolved report against a named organization.

### Collaborations

The ownership link lets one piece of content belong to several orgs, which is how a co-hosted event or shared listing would work. v1 writes one primary org per object and the dashboard shows content under that org only. The schema and the permission check are written for several, so enabling it later needs no migration.

## Permissions

Every access decision goes through one function. Addons add data to it, in the form of capabilities and roles, and never add code. The logic that can grant access therefore stays the same size however many addons exist.

### The model

A person holds a role, on a scope, through a membership.

| Piece | What it is | Example |
| --- | --- | --- |
| Capability | A namespaced string that an addon registers. Its name never changes once shipped. | `helm.listing.edit`, `events.feed.manage` |
| Role | A named list of capabilities. Capstan and addons ship built-in roles. | Org manager, Listing editor |
| Binding | One row: this membership holds this role on this scope, optionally until a date | Listing editor across Org A, or Event coordinator on one event |

- The scope is the whole org or one object inside it. An org-wide binding covers everything the org owns.
- The scope type is an open list. A third type, an org together with the orgs beneath it, is reserved for customers of the hosted system that have a parent org and sub-orgs. Version 1 stores the parent on the org and does not use it (decision 36).
- A person's access in an org is the union of their active bindings there.
- A person in two orgs has two memberships, each with its own bindings, so their access can differ by org.

### Rules

- **Bindings hang off the membership, never the user.** Suspending or removing a membership switches off everything that person can do in that org.
- **Additive only.** There are no deny rules, and nothing subtracts from the union.
- **Rows, not code.** Addons cannot register callbacks that grant access. That keeps the logic in one place, and it is the only form the external system can reproduce in remote mode.
- **Nobody can grant what they don't hold.** Assigning a role needs every capability in it, on the same scope or a wider one.
- **New capabilities reach nobody by default.** An addon declares which built-in roles include them. Custom roles are never changed automatically.
- **A deactivated addon's capabilities stay stored and do nothing.** Reactivating it restores them.
- **Bindings can expire.** An optional end date covers seasonal coordinators without leaving stale access behind.
- Every change to a binding writes an audit entry, and an org's Members screen shows who can do what.
- **What members see of each other.** A member who may manage members sees each member's name, email and roles. Other members see names only (decision 58).

### Built-in roles

| Role | Shipped by | Holds |
| --- | --- | --- |
| Org manager | Capstan | Every org-level capability: Capstan's own three, listed below, and the ones each addon declares for it. New members get this role by default, which matches your original design where all delegated users are equal. |
| Narrower roles | Each addon | A subset for one job, such as HELM's Listing editor or the Events addon's Events editor |

Capstan registers three org-level capabilities of its own (decision 61). The contact and activity capabilities are described under Contacts and Activity.

| Capability | Allows |
| --- | --- |
| `capstan.org.edit` | Change the org's fields, social accounts and contact email, manage its locations, and read its edit history |
| `capstan.members.manage` | See each member's email, status and roles, invite a person, withdraw an invitation, ask for a member's removal, and assign roles |
| `capstan.org.archive` | Ask for the org to be archived |

A credential slot names the capability that may set it, so each addon decides who may handle its keys. Capstan Events uses `events.feed.key`.

- Site admins can assign any role. Org managers can assign roles inside their org, within the grant rule above and the approval steps under Organizations and membership.
- Roles defined by a site or by an org are left for later. The role table has room for both.

### In WordPress

- One function decides: `capstan()->access()->can( $account, $capability, $org, $object )`. The `map_meta_cap` filter and every REST `permission_callback` call it and nothing else. A nonce is never treated as authorization.
- `capstan_manage` is the site-level capability for settings, approvals and every org. Administrators have it by default, and it can be granted to other WordPress roles.
- The `capstan_member` WordPress role has no `edit_posts` and no `upload_files`. Uploads go through Capstan's own route, which checks the org, the file type and the size.
- A pending or suspended membership grants nothing. An unverified or locked account is denied everything except its own status screens.

### Denial tests

Roles and bindings are data, so the test suite can generate a case for every capability, role and scope. Each row below is a failure that would not show up in normal use.

| Risk | What the test proves |
| --- | --- |
| Cross-org edits | A member of org A is refused on every write route for org B, including when a UUID is swapped inside the request body |
| Scope leaks | A binding on one event grants nothing on the org's other events |
| Escalation by granting | A member cannot assign a role that holds a capability they lack |
| Missing checks | Every registered route has a permission callback. A test walks the route table. |
| Role escalation | No route lets a user change a WordPress role, or their own membership status or bindings |
| Expired or orphaned access | An expired binding, or a removed or suspended membership, is refused on the very next request |
| Pending states | Unverified accounts and pending members are refused on every org write |
| Stored scripts | Org-submitted text is filtered through KSES. Uploads are limited to an allowlist of image types, and SVG is refused. |
| Account takeover | Tokens cannot be reused or used after expiry. An email change does nothing until the new address is confirmed. |
| Admin overrides | A member cannot undo a state an admin set, such as a paused feed |
| Credentials | No route returns a stored credential value |

## Approvals

One queue holds every request that needs an admin, so admins work from a single "Awaiting approval" screen whatever addons are active.

| Core request type | Raised when |
| --- | --- |
| New organization | Someone finishes the Add my organization wizard. Addon content from the wizard travels in the same request. |
| Claim | Someone claims an unclaimed org |
| Member invitation | A member invites another person |
| Member removal | A member asks for another member to be removed |

Addons register their own types. HELM adds proposed taxonomy terms and duplicate merges. The Events addon adds new event feeds and requests to resume an admin-paused feed.

- A request is a proposal. Nothing it describes changes live data until an admin approves it. A new organization does not exist until then: approval creates it as active, makes the requester its first member and gives them the Org manager role (decision 65).
- Approving runs the type's handler as one unit: everything in the request applies, or nothing does.
- The requester can cancel a pending request.
- An admin can attach a note to a decision. The requester sees it in the decision notification.
- A site setting names which admins are notified of new requests.
- Each request shows its type, org, requester, date and the proposed content, with what would change against what exists now.

### Edits after approval

Once an org and its content are approved, later edits by its members publish at once. Four things keep that safe (decision 6).

- **Edit history.** Capstan records every change to an org's fields and locations: who made it, when, and the values before and after. Addons record changes to their own content through one registered interface, so every history reads the same way.
- **Digest.** Designated admins receive a digest of the edits made since the last one, daily by default, with a link to each change. An admin can turn it off like any other notification.
- **Revert.** An admin can restore the version before any change in one action. The revert is recorded in the history and the audit log, and the org's members are told.
- **Hold for review.** A site setting, off by default, sends members' edits to the approvals queue. The approved version stays public until an admin approves the change.

## Dashboard and onboarding

After signing in, a person goes straight to their organization, or to a list when they have more than one.

### Where sign-in leads

| Situation | Destination |
| --- | --- |
| Account unverified | Verify your account |
| One active org and nothing pending | That org's dashboard |
| Only pending requests | Awaiting approval |
| Several orgs, or a mix of active and pending | A list of their orgs. Active ones open their dashboard, pending ones are shown but not clickable. |
| No orgs and no requests | A prompt to add or claim an organization |

### Dashboard shell

- One designated page hosts the dashboard, and each section has its own URL beneath it.
- There are two contexts. The organization context shows one org's sections, and the personal context shows the person's own settings.
- A sidebar lists the current org's sections. With more than one active org, the top of the sidebar is a dropdown for switching orgs or returning to the list.
- Capstan and addons register sections. A section appears only when its addon is active and the person holds its capability for the current org.
- Future addons can add sections to the personal context, such as a volunteer's own dashboard.

| Capstan section | Context | Contents |
| --- | --- | --- |
| Organization | Org | Name, logo, logo background color, website, primary phone, EIN, contact email, social media accounts |
| Locations | Org | Add, edit and remove locations. Changes need no approval. |
| Members | Org | Current members, invite a member, request a removal |
| Agreements | Org | Documents accepted for this org with version and date, and any waiting for re-acceptance |
| Notifications | Personal | Inbox with read state, and per-type preferences |
| Account | Personal | Name, email, password, two-step sign-in, attribution preference |

### Add my organization wizard

A callout block placed around the site leads here. A signed-out visitor starts at step 1. A signed-in person goes to their dashboard or status screen, where "Add an organization" starts the wizard at step 4.

| Step | Owner | Contents |
| --- | --- | --- |
| 1. Create account | Capstan | Email, password, captcha, terms checkbox |
| 2. Verify email | Capstan | Wait for the emailed link |
| 3. About you | Capstan | First name, last name, attribution preference |
| 4. Before you start | Capstan shows documents addons mark as read-first | HELM's listing eligibility criteria. No checkbox, but the version shown is recorded. |
| 5. Organization details | Capstan | Name (required), logo upload, logo background color as a hex value, website, primary phone, EIN (optional), contact email with a switch to show it publicly (optional), social media accounts (optional) |
| 6. Locations | Capstan | Required choice: one location, several locations, or no location to display |
| 7 onward. Addon steps | Addons | HELM adds listing details and categories. The Events addon adds event feeds. |
| Last. Review and submit | Capstan | Every answer grouped by step, each with an Edit link. Agreement checkbox, then Submit. |

- Choosing one location shows the location fields once. Choosing several shows the same fields as a repeatable group. Both are stored the same way.
- Editing a step from the review screen returns to the review screen, not through the remaining steps.
- Progress is saved as a draft, so a person can leave and come back.
- Submit creates one request. The request holds the org, the membership and all addon content, and none of them exists until an admin approves. The admins are notified.
- No step asks again for something an earlier step collected.
- Hours are optional in the wizard and use the editor described under Hours of operation.

## Notifications and mail

A notification is one record that can appear in three places: the frontend inbox, a wp-admin inbox, and email.

### Notification types

Each type is registered with a key, its default channels, its delivery stream, who can trigger it, and its class, which decides whether the recipient can turn it off (see Email opt-outs).

| Core type | Recipient | Stream |
| --- | --- | --- |
| Verify your email | The account | Immediate |
| Password reset | The account | Immediate |
| Email address changed | Old and new address | Immediate |
| Invitation to an organization | The invitee | Immediate |
| New request awaiting approval | Designated admins | Queued |
| Request approved or rejected | The requester | Queued |
| Member added, suspended or removed | The affected member | Queued |
| Document changed, re-acceptance needed | Affected members | Queued |
| Claim filed on an organization | The org's contact email, where one is on record | Queued |
| Digest of edits | Designated admins | Queued |
| A change was reverted | The org's members | Queued |
| Organization suspended, archived or scheduled for deletion | The org's members | Queued |
| Sign-in code | The account | Immediate |
| Second step reset by an admin | The account | Immediate |

- The frontend inbox sits in the personal context and shows an unread count in the dashboard.
- Admins get an inbox screen in wp-admin with a count on the menu item. Capstan does not use `admin_notices` for these, because those have no read state or history.
- Security mail (verification, reset, invitation, email change) cannot be switched off by the recipient.
- A notification is addressed to a contact (decision 46). A type whose recipient is an account, a member or a requester reaches that person's contact record. An invitation to an address that has no contact yet is addressed to the bare address. The dashboard's notification list appears only for contacts who have an account, and a contact without one receives email only.

### Email opt-outs

Some people must not be emailed, or only about certain things. Three records decide what a person receives. All three hang from the contact, so they work for people who have no account (decisions 37 to 40).

| Record | Covers | Set by |
| --- | --- | --- |
| Do not email | The whole site | The person, a site admin, or the hosted system after a hard bounce or a spam complaint |
| Mailing consent | One org | The person, when they sign up or join a list. An import can record consent only together with where it came from. |
| Email preference | One message type | The person |

Every email type belongs to one class:

| Class | Examples | Can the person turn it off | Stopped by do not email |
| --- | --- | --- | --- |
| Required | Verify your email, password reset, email address changed | No | No |
| Service | Request approved or rejected, a membership change, a failing feed, a change to an event they registered for | Yes, one type at a time | Yes |
| Optional | An org's mailings and campaigns | Sent only to people subscribed to that org | Yes |

- **Consent has three states.** Never asked, subscribed and unsubscribed. A contact who was never asked is not subscribed, so an import or a guest RSVP alone puts nobody on a mailing.
- **Unsubscribing without signing in.** Every service and optional email carries an unsubscribe link. The link is signed, so it works for a contact with no account. It turns off that message type or that org's mailings, and the page it opens also offers to stop all optional email from the site, which sets do not email.
- **Do not email.** It records who set it, when and why: the person asked, the address bounced, or a spam complaint came in. A person can lift their own, and an admin cannot lift one the person set.
- **Invitations.** An invitation is not sent to an address marked do not email. The person who sent it is told to reach them another way.
- **Local mode cannot see bounces.** `wp_mail()` reports nothing back, so in local mode only the person or an admin sets the flag. The hosted system also sets it from bounces and complaints.
- **Lists, exports and campaigns** leave out anyone who is unsubscribed or marked do not email, whatever the list says.
- **Inbox notifications are separate.** They are not email and are shown only to people with an account, so none of this changes them.

### Mail layer

This layer applies in local mode. In remote mode Capstan in WordPress sends no mail: the external system sends every Capstan message through its own gateway and holds the templates, and the Email settings screen edits them through the API. Mail from WordPress core and from other plugins still uses the site's own transport.

Addons never send mail directly. They dispatch a notification with a recipient and variables, and Capstan decides how it is delivered, so addon code is the same in both modes. The split is by mode and never by message type (decision 23).

- All Capstan mail goes out through `wp_mail()`, so any SMTP plugin on the site carries it. Capstan ships no gateway connectors.
- There are two streams. Immediate mail sends at once. Queued mail goes through Action Scheduler, so a burst of announcements or sync alerts never delays a password reset.
- The From address is always the site's configured sender. An organization's address may appear in Reply-To and never in From.
- Every service and optional email carries an unsubscribe link, plus `List-Unsubscribe` and `List-Unsubscribe-Post` headers. Unsubscribes take effect within two days.
- Anything that sends mail to an address a user typed in, such as an invitation, is rate limited per account and per org.
- The mail log records the notification, type, org, status and time. It never stores message bodies, because a readable log of reset emails is an account-takeover risk.
- Bounce handling is phase 2: one webhook adapter for the recommended gateway, flagging hard-bounced addresses for admins.
- The documentation recommends FluentSMTP as the transport plugin.

### Email templates

Every message type that can send email has its own editable template, and one global layout wraps them all.

- **Message templates.** Capstan and each addon register a template for each message they send, such as password reset, event registration confirmation, or a registered event being updated or cancelled. A template is a subject and an HTML body, shipped with a default.
- **Global layout.** The layout is the HTML around every message. It ships with a clean default that shows the primary org's logo and name, and a `{{content}}` marker shows where the message body goes.
- **Editing.** Under Settings, Email, an admin can edit the raw HTML of each message and of the layout. Each has Preview, Send test and Reset to default.
- **Variables.** Templates use `{{name}}` placeholders, such as `{{org.name}}` or `{{reset_url}}`. Each template lists the variables it can use. Values are escaped when inserted, and templates run no PHP and no shortcodes.
- **Required variables.** A template can declare variables it must contain. Saving is refused when one is missing, so a password reset email cannot lose its link and subscribable mail cannot lose its unsubscribe link.
- **Plain text.** A plain-text version is generated from the HTML for each message.
- **Updates.** When an addon update changes a default, a template the site has customized is left alone and marked "default updated".
- **Org branding.** A message sent on an org's behalf can use that org's name and logo through variables. In single-org mode those are the primary org's.
- **Who can edit.** Only people with `capstan_manage`. On multisite, WordPress limits unfiltered HTML to super admins, and the template editor follows that rule.

## Versioned documents and acceptance

Capstan stores each legal document as numbered, unchangeable versions and records exactly which version each person accepted. The plugin supplies the mechanism and the site operator supplies the text.

### The six documents

| Document | Registered by | Where it is met |
| --- | --- | --- |
| Site terms | Capstan | Account signup, checkbox |
| Privacy policy | Capstan | Account signup, same checkbox |
| Code of conduct | Capstan | Its own page. Incorporated by reference into addon agreements, with no checkbox of its own. |
| API key-handling notice | Capstan | Inline at every credential field |
| Listing eligibility criteria | HELM | Read-first screen before organization details |
| Listing agreement | HELM | Final submit, claims, and accepting an invitation |

### Acceptance points

| Step | Document | Acceptance | How it is presented |
| --- | --- | --- | --- |
| Account signup | Site terms and privacy policy | Checkbox | Unchecked box with links, next to the submit button, before the verification email is sent |
| Before the organization form | Listing eligibility criteria | None | Read-first screen. The version displayed is recorded. |
| API key entry | Key-handling notice | Notice only | Inline at the field: what the key is used for, how it is stored, who can use it, and a prompt to use a restricted or read-only key |
| Final submit for approval | Listing agreement, with the code of conduct by reference | Checkbox | Unchecked box at the submit button |
| Claim submitted | Listing agreement | Checkbox | Unchecked box at the claim form's submit button |
| Invitation accepted | Listing agreement | Checkbox | Unchecked box on the accept screen |

### Version rules

- Each version is one post in a non-public post type, with the document key, a whole-number version, the material flag, a change summary and a UUID.
- A published version cannot be edited or deleted. The server rejects both.
- Publishing stores a SHA-256 hash of the content, so later tampering by another plugin or a database edit is detectable.
- "New version" copies the current published version into a draft. A draft can be saved any number of times without affecting users.
- Publishing asks whether the change is material and takes a short summary to show users.
- A minor release still creates a version but prompts no one.
- A person is current when the version they accepted is at or above the latest material version.
- A material change to the code of conduct triggers re-acceptance of every agreement that incorporates it.
- A site with an existing policy page can snapshot that page's content into a new version.
- Capstan ships no legal text, or only clearly labelled starter templates.

### Acceptance rules

- Each record holds the account, the org where relevant, the document version UUID, the context and the time.
- A listing-agreement record also stores the code of conduct version in force.
- Enforcement is on the server. Routes refuse a request when the current version has not been accepted, as part of the same permission check as everything else. A required checkbox in a form is not enough.
- After a material change, dashboard edits are blocked until the person accepts. Their published content stays up.
- Acceptance records and contact data are registered with WordPress's personal data export and erase tools.

### Admin

- A Terms and Disclosures tab lists the documents in a table: current version, publish date, and whether a draft is pending. Actions are Create, Draft new version and History.
- A draft opens in the native edit screen for the post type, which is hidden from the admin menu and has a custom publish box.
- The editor allows a limited set of blocks. Documents render through Capstan's own function, not through `the_content` filters, so other plugins cannot inject markup into a signup screen.
- A document block displays the current version of any document on a normal page, which is how the terms and privacy pages are built.

### Notes for the operator's text

- Each operator is the party to the agreement, and jurisdictions differ, so each should have their wording reviewed by a lawyer.
- A listing agreement usually covers the submitter's authority to represent the org, accuracy, a license to display the logo, text and pulled events, and the operator's right to reject or remove a listing.
- Every contact field that will be shown publicly is labelled as public where it is entered. This matters more than usual for activist contacts.
- US operators who want DMCA safe harbor for uploaded images need a takedown procedure, a repeat-infringer policy and a registered agent.

## Credentials

Capstan stores every API key and token in one service, so there is one implementation to audit instead of one per addon.

- Addons declare credential slots, such as an Eventbrite token. A slot is scoped to the whole site or to one org.
- Values are encrypted at rest with a key defined in `wp-config.php`. This protects database dumps and backups. It does not protect against code running on the site.
- Only server-side addon code can read a value, through the service. No REST route returns one.
- Credentials are write-only in every interface. After saving, the field shows the last four characters, and a member or admin can replace or remove the value but not read it. This is decision 5, and it changes your spec.
- The invite screen warns that a new member will be able to use, replace and remove the org's keys.
- The key-handling notice appears inline at every credential field, and the version shown is recorded.
- Setting, replacing, removing and failing a credential each write an audit entry without the value.
- In remote mode a value goes straight to the external system and is never stored in WordPress.
- A key typed in the wizard, before the org exists, is held against the draft request. It moves to the org when the request is approved, and it is deleted when the request is cancelled or rejected (decision 59).

## Cross-cutting requirements

These apply to Capstan and to every addon.

| Area | Requirement |
| --- | --- |
| Accessibility | All markup meets WCAG 2.2 AA. WCAG 2.1 AA is the level the ADA Title II rule cites, and 2.2 is the current W3C version and contains all of it. |
| Captcha | A provider interface with Cloudflare Turnstile and Google reCAPTCHA at launch, and room for others. One provider is active per site and protects every unauthenticated form in Capstan and its addons. |
| Cookie consent | Addons declare the third-party services they load, such as Mapbox, the captcha and embeds. Capstan integrates with Complianz so those scripts load only after consent, with a placeholder shown until then. |
| Privacy tools | Capstan registers exporters and erasers with WordPress's personal data tools for contacts and their org links, activity, accounts, memberships, acceptances, notifications and audit entries. Addons register their own data. |
| Maps | One global Mapbox token, used for geocoding locations and for map display. Mapbox is the only provider at launch, behind an interface so others can be added. Geocoding has two modes, described under Geocoding modes. |
| Audit log | Every domain event writes an entry: who, which org, which object, when. Admins can browse it by org. |
| Analytics | Optional, through the Backplane plugin. Capstan and each addon register their own events and page context with it, and send no personal data and no record ids. See Analytics. |
| Frontend styles | Sass source and CSS custom properties, block, element and modifier class names with each plugin's prefix, and a default look that inherits from the theme. See Frontend styles. |
| Admin screens | Drawn with Mood Ring, the admin interface library shared with Method and Backplane. Capstan and its addons use its Violet scheme. See Admin styles. |

### What WCAG 2.2 adds in practice

- Every drag-and-drop control, such as photo sorting, has a non-drag alternative like move up and move down buttons.
- Multi-step forms do not ask for the same information twice.
- Sign-in must not depend on a memory or puzzle test without an alternative, which limits the captcha choices.
- Focused controls are never hidden behind sticky headers or the dashboard sidebar.
- Buttons and links meet the minimum target size.

### Maps token

The token is looked up in order: Capstan's own setting, then a filter that Method or CMB2 Mapbox can answer with the key already configured there. A site that has set up either one does not enter the key again.

- **Library.** Maps are drawn with Mapbox GL JS version 3. It is loaded from Mapbox's servers at a pinned version and is never bundled, because its licence is not GPL-compatible and ties its use to a Mapbox account (decision 44).
- **When it loads.** Only when a token is set and the visitor has consented to Mapbox in the consent tool. Without both, a map block shows its addresses as text.
- **Created on scroll.** A map is created when it scrolls into view, because Mapbox bills each map that is created, and bots and visitors who leave early would otherwise cost money. The container reserves the map's full size from the start, so nothing on the page shifts when the map appears.
- **Other providers.** Maps stay behind the provider interface, so an open-source library such as MapLibre can be added later.

### Geocoding modes

Mapbox allows coordinates to be stored only when they come from its permanent geocoding option, which is billed from the first request and has no free allowance. Capstan therefore offers three choices: Mapbox in the browser with nothing stored, the free US Census geocoder for sites in the United States, and Mapbox's paid permanent option (decisions 14 and 27).

|  | Mapbox session (default) | US Census (opt-in) | Mapbox permanent (opt-in) |
| --- | --- | --- | --- |
| Cost | Inside Mapbox's free allowance for most sites | Free | Billed by Mapbox for each address. The Mapbox account needs billing set up. |
| Coverage | Worldwide | United States, Puerto Rico and the US island areas | Worldwide |
| When it runs | In the visitor's browser, each time a map is shown | Once, in a queued job, when an address is saved or changed | Once, in a queued job, when an address is saved or changed |
| Coordinates | Never stored, cached or logged by Capstan | Stored on the location | Stored on the location |
| Precision | As Mapbox returns it | Estimated along the street's range of house numbers, so a pin can sit part of a block from the door | As Mapbox returns it |
| Maps | A map of one org's locations | Any map, including one that shows many orgs | Any map, including one that shows many orgs |
| API and app | Locations are returned without coordinates | Locations include coordinates | Locations include coordinates |
| Distance and area queries | Not available | Available to addons | Available to addons |

- **Why session mode is limited to one org.** Nothing can be stored, so every pin is a new request on every visit. A map of 300 locations would use Mapbox's free month in about 333 views, while geocoding the same 300 addresses permanently costs a couple of dollars once.
- **Cap.** A session-mode map geocodes at most 20 locations and lists any others as addresses.
- **Switching permanent on.** The setting shows how many addresses will be geocoded and an estimated cost, with a link to Mapbox's pricing because the rate can change. After confirmation, a queued job geocodes every existing location.
- **Switching it off.** No new permanent requests are made. Coordinates already stored are kept, and a location's coordinates are cleared when its address changes.
- **Server token.** Permanent geocoding runs on the server. A public token restricted to the site's address may be refused there, so the setting accepts a second token, kept in the credentials service.
- **Hand adjustment.** Moving a pin by hand is available with US Census or Mapbox permanent, where the starting result may be stored. It is not available in session mode, because a pin confirmed from a session result would be a stored geocoding result.
- **Addons.** Addons ask Capstan whether the site stores coordinates and whether a given location has them, and hide or skip anything that needs them.
- **Providers.** Each geocoding provider declares whether its results can be stored and which countries it covers. Version 1 ships Mapbox and the US Census geocoder, and others can be added behind the same interface.
- **Remote mode.** The external system does the geocoding, and the mode is set there.

### US Census geocoder

The Census Bureau's geocoder needs no key and no account, and its documentation states no limit on storing results. Maps are still drawn with Mapbox, so the maps token is still needed.

- **Where it runs.** On the server only, in the queued job. The service does not accept cross-site requests from a browser.
- **Pace.** The documentation states no rate limit, so the job sends one request at a time and backs off on errors. Switching the option on geocodes every existing location, and can use the batch endpoint, which takes up to 10,000 addresses per file.
- **No match.** The geocoder needs a street address and will not place a PO box or an address outside its coverage. That location is saved without coordinates: its own listing map falls back to session geocoding, and it is left out of maps of many orgs and of distance queries. The dashboard and admin screens say the address could not be placed.
- **Placing by hand.** A member or admin can place a pin for an unmatched location. The map opens at its default view with no suggested position from Mapbox.
- **Sites with addresses outside the United States.** These should use Mapbox permanent. Using the Census geocoder first and Mapbox for the rest is not in v1.
- **Source.** Each location records whether its coordinates came from the US Census, Mapbox permanent or a pin placed by hand, and when.
- **Outages.** The service is provided as it is, with no guarantee of availability. A failed request leaves the location without coordinates and is retried later.
- **Notice.** The Census Bureau's terms for its data API ask for a notice that a product is not endorsed or certified by the Bureau. Those terms do not name the geocoder, so Capstan shows the notice on the settings screen to be safe. Confirm this before release.
- **Install wizard.** The Maps and privacy step offers the three geocoding choices and suggests US Census when the site's organizations are all in the United States. Skipping it leaves Mapbox session as the default.

### Cookie consent

Where the WP Consent API covers the need, Capstan uses it, so other consent plugins work too. Script blocking and placeholders use Complianz's own integration hooks. Both should be checked against Complianz's current developer documentation before build.

### Analytics

Capstan can report to Google Analytics and Tag Manager through Backplane, a separate plugin that is optional. When Backplane is active, Capstan and each addon register with it. When it is not, nothing loads and nothing changes (decision 62).

- **How a plugin registers.** Capstan, HELM and Capstan Events each hook Backplane's `backplane_register` action from their own code and register one option set: `capstan/core`, `helm/directory` and `capstan_events/events`. Each set is tied to the statistics consent category, so Backplane holds its data until the visitor allows statistics. A plugin only hooks the action, so it needs no check for whether Backplane is installed.
- **Markup.** Every element that an event can match carries a `data-capstan-*` attribute. Event definitions match those attributes and never class names. The attributes are part of each block's markup whether Backplane is active or not.
- **Capstan's own click event.** `social_click`, on a link in the social links block, with the platform.
- **Flow events.** Signup and the wizard are driven by REST, so there is nothing for a selector to match. Capstan's scripts have one `track()` function, which passes an event to Backplane when Backplane is on the page and does nothing otherwise. Addons call `track()` and never call Backplane from the browser themselves.

| Event | Sent when | It carries |
| --- | --- | --- |
| `sign_up` | An account is created |  |
| `org_wizard_step` | A wizard step is completed, including an addon's step | The step's key |
| `org_submit` | The wizard is submitted |  |
| `claim_submit` | A claim is filed |  |

- **No tags where the address carries a token.** Capstan switches Backplane's output off, through the `backplane_should_output` filter, for any request that carries one of its tokens: email verification, password reset, an invitation, a change of email, a work email check, an unsubscribe or email preferences link, and the link that disputes a claim. Analytics records the whole address, so a token in it would reach Google. Such a response is also marked as not to be cached. Capstan also takes the token out of the address on arrival, as Security requirements describes. No event is sent when an invitation is accepted, because Capstan's own invitation records give the exact count.
- **The dashboard is not measured by default.** The Dashboard and account page and everything beneath it prints no tags, because a member's page views would tie a browser to an org. A switch in Capstan's set, off by default, turns measurement on.
- **What is never sent.** No name, email address or form value, and no id of an account, a contact, an org or any other record. This holds when the dashboard is measured too. A search term is sent only where a site has switched that on.
- **Domain events stay inside.** Capstan's own events and its activity record are never passed to analytics. Activity can be limited in age and erased in Capstan, and neither reaches Google. Analytics gets only what a visitor does in the browser, as counts.
- **Settings.** Each set's switches are fields on Backplane's own settings screen, so Capstan adds no analytics screen. They describe the WordPress site and are the same in local and remote mode.
- **Tests.** With Backplane inactive, every page loads with no script error. With it active, the three sets register, a request with a token prints no tags, the dashboard prints none until its switch is on, and no value pushed to the data layer looks like an email address or a UUID.

### Frontend styles

These rules cover every page a visitor or a member sees: the dashboard, the wizard, the sign-in pages and each addon's public blocks (decision 63).

- **Source.** Styles are written in Sass and shipped compiled.
- **Variables.** Every value a site might want to change is a CSS custom property: color, type, spacing, radius and shadow. Sass variables are used only for breakpoints and build-time values. A custom property can be overridden by one printed style block, and a Sass variable cannot.
- **Tokens are declared as data.** Each plugin lists its custom properties in a file, with a type and a default for each. Global tokens come first, and component tokens default to them. The public set is kept small, and component tokens stay private until the styles addon exists.
- **Class names.** Block, element and modifier, with the plugin's prefix. `capstan-menu` is the base, `capstan-menu--sidebar` is a variation added beside it, and `capstan-menu__item`, `capstan-menu__icon` and `capstan-menu__label` are its parts. States use `is-` and `has-`, as WordPress does. An ID exists only where function needs one and is never styled.
- **Parts and wrappers.** Every part that might be styled or reordered on its own gets its own element and class, so text never sits bare beside a sibling element. A layout container, such as a card, a panel or a region of the dashboard shell, has one inner wrapper. A leaf component, such as a button, a link or a badge, has none. No element exists without a class and a job.
- **Stable names.** Once released, a class name or a token name is never renamed or removed within a major version. Themes and the planned styles addon depend on them.
- **Specificity.** One class per selector. No IDs in selectors and no `!important`.
- **Direction.** Logical properties, such as `margin-inline-start`, so right-to-left needs no second stylesheet.
- **Default look.** A fresh install inherits the theme's fonts and text color. Its tokens default to the theme's presets where they exist, with fixed fallbacks.
- **Blocks.** Each addon's public blocks declare block supports, so the Site Editor's Styles panel restyles them without code. Tokens carry the dashboard and the inner parts of each block.
- **Checked by a linter.** Stylelint enforces the class pattern, the specificity limit, and the rule that no raw color or spacing value appears outside the token files.
- **Email is exempt.** Mail clients do not support custom properties reliably, so email templates use fixed inline styles.

A planned addon will let a site change these values from the dashboard, without code. Where it stores them is for that addon's spec. Three limits are known now: tokens change values and not layout, a site owner can choose colors that fail contrast, and each value must be checked against its token's type before it is printed.

### Admin styles

Capstan's admin screens, and its addons', are drawn with Mood Ring, the admin interface library shared with Method and Backplane (decision 64). The Mood Ring spec holds its rules.

- **Scheme.** Violet leads, and Lime and Rose support. Violet is the only one of the three on buttons, links and focus rings. Lime and Rose never mark a state.
- **Status colors** are Mood Ring's four: a red, an amber, a green and a blue with fixed values, the same on every WordPress version. Destructive actions use the red.
- **Helpers.** Every screen is drawn through Mood Ring's PHP helpers. No screen writes Mood Ring's class names by hand.
- **CMB2.** HELM's metaboxes are drawn by CMB2 and styled through Mood Ring's CMB2 adapter.
- **Bundling.** Capstan bundles a copy pinned to a tagged version, in the way the contract is pinned, and its addons use Capstan's copy.
- **Order of work.** Mood Ring is built before Capstan's first admin screen.
- **Notices outside Capstan's screens**, such as one on the Plugins screen, use WordPress's own notice and are not restyled. Mood Ring's notices are for Capstan's own screens (decision 76).

### Translation

- Every string a person can read is translatable from the first commit: PHP, the dashboard's JavaScript, the blocks and the default email templates (decision 42).
- Each plugin has its own text domain, and JavaScript strings load through WordPress's script translations.
- Dates, times and numbers are formatted with WordPress's locale functions.
- Styles are written so that every screen mirrors correctly in right-to-left languages.
- A default email template is translated with the plugin. A template an admin has edited is sent as edited.
- Translating what orgs write, such as a listing in two languages, is not in v1.

### Rate limiting

- One service applies every limit in Capstan and its addons (decision 47). A caller names the action and what it is counted against: the visitor's address, the account, the org or the email address being written to. A refused request gets a 429 response that says how long to wait.
- **Finding the visitor's address.** Capstan uses the address of the connection, unless that connection comes from a proxy the admin has listed as trusted. Only then does it read the forwarded header, and it takes the nearest address that is not itself a trusted proxy. A forwarded header from anyone else is ignored, because the sender can write anything in it.
- The settings screen holds the trusted proxies, as addresses or ranges, and the name of the header to read. Site Health warns when requests all arrive from one proxy address and no proxy is listed.
- Counters are kept in the object cache when the site has a persistent one, and in a Capstan table otherwise.

### Cached pages

- Public pages carry no security token and no per-visitor data in their HTML, so a page cache or CDN can store them.
- A public form asks a REST route for a short-lived token when it is submitted, and sends it with the captcha response. A cached page can then never hold a stale token.
- Signed-in screens send no-cache headers, and the install wizard tells the admin to exclude them from any page cache.
- The dashboard renews its own token in the background, so a tab left open does not fail on the next save.

### Uploaded images

- Capstan re-encodes every uploaded image and keeps only the result. Location, camera and other embedded details are removed, after the image has been turned to its recorded orientation. The colour profile is kept (decision 48).
- An image is scaled down so that its longest side is at most 2,560 pixels, and the original file is discarded.
- Each addon sets how many images its content can hold. HELM allows 10 photos per listing by default.
- The same rules apply to logos, listing photos and event images copied from a source.
- Every image shown publicly has a text alternative. A logo uses the org's name, a listing photo uses its description or a line naming the org, and an event image uses the event's title (decision 60).

## Admin screens and install wizard

Capstan adds one top-level admin menu, and addons add their own screens and settings tabs under it.

| Screen | Purpose |
| --- | --- |
| Inbox | Admin notifications, with an unread count on the menu |
| Approvals | Every pending request from Capstan and its addons |
| Organizations | Orgs, their members and their linked content |
| Contacts | Contacts with search. A contact's screen shows their details, their orgs and their activity |
| Settings, General | Site mode, primary org, designated pages, mail sender, captcha, maps token, geocoding mode, activity retention, data mode |
| Settings, Terms and Disclosures | The versioned documents |
| Settings, Notifications | Which admins are notified, and default channels |
| Tools | Audit log, mail log, data utilities |
| Settings, Email | The global email layout and each message template |

### Designated pages

Each function has a dropdown of pages with an Edit link that opens the page editor in a new window. When nothing is set, the Edit link is replaced by "Create new page", which creates a page containing the right block and assigns it.

| Page | Block it holds |
| --- | --- |
| Login | Login form |
| Password reset | Reset form |
| Account signup | Signup form |
| Add my organization | Onboarding wizard |
| Dashboard and account | Dashboard shell |
| Site terms | Document block |
| Privacy policy | Document block |

### Install wizard

This is a first outline of the guided setup that runs after activation, for you to react to. It can be left and resumed, and every step can be skipped and finished later from Settings.

1. **Mode.** Single-org or multi-org, and local or remote data. Single-org mode creates the primary org in this step. Remote asks for the external system's address and credentials.
2. **Pages.** Create or choose each designated page.
3. **Email.** Sender name and address. The wizard warns when no SMTP plugin is active and offers a test message. In remote mode the external system sends Capstan mail, so this step shows the sender it is configured with and skips the warning.
4. **Captcha.** Provider and keys.
5. **Maps and privacy.** The maps token, the geocoding option, and how long activity is kept.
6. **Documents.** Write or snapshot the site terms and privacy policy. Signup stays closed until both have a published version.
7. **Admins.** Who is notified of new requests.
8. **Addon steps.** Each active addon adds its own, such as HELM's taxonomies or the Events addon's calendar setup.
9. **Summary.** What is configured and what is still missing.

## Public API and mobile apps

Mobile apps are branded apps, built for select customers of the hosted system and tied to that customer's instance (decision 7). Each one is a client of the same REST contract the dashboard uses, so there is no separate app API to build or keep in step. Local-mode sites keep the public read routes for other integrations, and their members use the dashboard in a phone browser.

- **Discovery.** `GET /wp-json/capstan/v1/discovery` returns the mode, the API base address, the sign-in endpoints, and the active addons with their API versions. Clients start here. The base address is the site in local mode and the external system in remote mode.
- **Neutral shapes.** Every resource uses Capstan UUIDs and one documented shape. Responses carry no WordPress IDs and no fields specific to a calendar plugin, so a client is unaffected by a change of events plugin or a move to remote mode.
- **Public reads.** Public data is readable without a key and is rate limited per address. The app key from the first draft is gone, because apps do not call WordPress (decision 21).
- **Published schema.** The contract is published as a versioned schema. Contract tests run against the WordPress implementation now and against the external system later. Each server under test supplies the request headers that make a request count as a given caller: a real session in local mode, a token in remote mode (decision 82).

| Client | Where it works | Sign-in |
| --- | --- | --- |
| Frontend dashboard, including in a phone browser | Local and remote mode | The site's own session |
| Other integrations reading public data | Local and remote mode | None |
| Branded mobile app | Remote mode only, for select customers of the hosted system | OAuth 2.0 authorization code with PKCE, against the external system |

Capstan in WordPress never acts as an authorization server. The external system already is one in remote mode, so an app signs in there and every screen in it can be native. Push notifications also need a central sender, which holds a separate set of push credentials for each app. Sign-up and RSVPs in an app arrive with Capstan Participation.

Version 1 keeps three things in place so that an app is interface work later:

- Every signed-in action goes through the REST contract, so the external system can serve an app the same routes.
- Permission checks stay on the server. An app only decides which controls to show.
- Notification types carry a payload that is not tied to email, so the external system can add push as a channel without changes to addons.

| Core resource | Operations |
| --- | --- |
| Current account | Read, update profile and preferences |
| Organizations | Read, update, list mine |
| Locations | Create, read, update, delete within an org |
| Memberships | List, invite, request removal |
| Requests | Create, read mine, cancel |
| Notifications | List, mark read, set preferences |
| Documents and acceptances | Read current versions, accept, list mine |
| Email opt-outs | Unsubscribe through a signed link with no sign-in, read and set email preferences |

### Branded apps

- **Who gets one.** Select customers of the hosted system. No general Capstan app is published (decision 22).
- **One design.** Every app is built from one codebase with a configuration for each customer: name, icons, colors and the address of that customer's instance. The address is fixed when the app is built, so an app can only ever reach its own customer's data.
- **Publishing.** Each app is published under the customer's own developer account, and you build it and submit it there on their behalf. Apple rejects apps made from a shared template unless the owner of the content submits them.
- **Customers with sub-orgs.** A customer with several orgs gets one app in which people follow the sub-orgs they choose. A customer with one org gets the same app without that step. This mirrors single-org and multi-org mode on a site.
- **An app for one sub-org.** The hosted system registers each app with an org scope, so an app can cover the whole customer or one sub-org. Apple does not accept many versions of one app from a single developer account, so an app for each sub-org needs a developer account for each. The data model supports it, and it is built when a customer asks.
- **Push.** Messages go to the people who follow an org, or to everyone in the customer. Each app has its own push credentials.
- **Everyone else.** Orgs without an app use the dashboard in a phone browser, which is where check-in already runs.

## Remote mode

In remote mode the external system is the source of truth, and WordPress is a client that renders and caches. v1 builds only the seams described under Architecture rules, not the external system.

| Area | Local mode | Remote mode |
| --- | --- | --- |
| Accounts | WordPress users | External accounts. Sign-in uses OpenID Connect, and WordPress users are local shadows created at first login. |
| Orgs, locations, memberships | Capstan tables | Held externally. Capstan services call the API and cache briefly. |
| Permission checks | The `map_meta_cap` filter against Capstan tables | Enforced by the external system on every call. The WordPress check only decides what the interface shows. |
| Approvals, notifications, audit | Capstan tables | Held externally. The WordPress inboxes read them through the API. |
| Mail | `wp_mail()` on the site | Sent by the external system through its own gateway. It also holds the templates, the mail log and the unsubscribe list, and WordPress sends no Capstan mail. |
| Documents and acceptances | Posts and Capstan tables | Held externally. WordPress renders the published versions. |
| Credentials | Encrypted in the site database | Stored only externally |
| Addon content | The addon's own storage | Held externally, with synced local copies for display |
| Scheduled work | Action Scheduler on the site | Runs externally, which is the main reason for remote mode on large sites |
| Dashboard | REST routes on the site | The same interface, pointed at the address from discovery |
| Contacts and activity | Capstan tables | Held externally, once for the whole customer |

- The external system implements the same REST schema and passes the same contract tests.
- The remote driver is part of Capstan and is chosen by the mode setting. Addons do not change. Until that driver exists, a site whose mode is not local still loads: addons register, and every service refuses with an error. Nothing falls back to local data, and a site with no mode set is local (decision 77).
- Authorization and sync in remote mode get their own spec before any work on the external system starts.
- Moving a live site from local to remote is a later migration tool, made possible by the UUIDs.
- That spec also covers mail in remote mode: the sender domain for each site, the one-click unsubscribe endpoint, and bounce and complaint handling. My default is a shared domain for notifications, with a site's own verified domain as an option. Campaign email requires the customer's own domain (decision 34).

### What remote mode requires of the contract

The external system answers the same contract, so anything it needs has to be in the contract before the contract is frozen. Six requirements are settled here, and the [Capstan Contract](https://claude.ai/artifact/UDtGvmZXM3bWwVWFhErgQt) carries them as rules (decision 52).

- **No WordPress IDs.** No post, user, attachment or term ID appears in an address, a request or a response.
- **Sign-in is abstract.** A request comes from nobody or from one account. How the account proved itself differs by mode and is outside the contract.
- **Every record can be synced.** Each record has a version, every list can return what changed since a given time, and a deleted record stays visible to that query for 30 days.
- **Writes survive retries.** A create accepts a key, so that a repeated request does not create twice. An update based on an out-of-date copy is merged field by field, and is refused only where someone else has changed the same field.
- **The client can ask what it may do.** Each record tells a signed-in caller which actions are open to them, because in remote mode WordPress only decides what the interface shows.
- **Events are named and versioned.** They become webhooks.

The rest of remote mode still gets its own spec before work on the external system starts: the sign-in flows, token lifetimes, customer databases, sync jobs, the mail gateway and the migration tool.

### Several sites on one instance

A customer of the hosted system can connect several WordPress sites to one instance, so that a parent org and its sub-orgs share accounts, contacts and mailings (decision 35). This is a design for the hosted system. Version 1 only has to avoid ruling it out.

| Level | What it is |
| --- | --- |
| Customer | One organization or network that uses the hosted system. Its data is kept apart from every other customer's, in its own database. |
| Org | The unit that owns data, as in the plugin. An org can have a parent, which gives a parent org and sub-orgs. |
| Client | A WordPress site or a mobile app registered with the instance. Each has an org scope and its own credential. |

- **A site owns nothing.** Every record is scoped to an org and never to a site. A site is a window onto the orgs in its scope.
- **How a chapter network maps.** Each chapter's site runs in single-org mode with that chapter as its primary org. The parent's site runs in multi-org mode, where HELM can serve as the chapter directory.
- **One identity.** A person has one account and one contact for the customer, with a contact and org link for each sub-org they deal with. They sign in once across the sites.
- **Seeing across sub-orgs.** Access comes from role bindings. Staff of the parent hold a role scoped to the parent and the orgs beneath it, and staff of a chapter hold roles on their chapter only (decision 36).
- **Site credentials.** A site's own credential reads only the public data of the orgs in its scope, and everything a member does uses that member's sign-in. A WordPress site that is broken into therefore exposes nothing private.
- **Local mode stays separate.** Sites in local mode share nothing, including sites on one multisite network. Sharing data between sites means remote mode.
- **What v1 does for this.** Records are scoped to orgs and never to a site, the org has an unused parent field, and the scope type on a role binding is an open list.

* **Directories.** Any site in multi-org mode can have a directory. Each HELM listing carries the identifier of the directory it belongs to, so one instance can hold several directories and an org can appear in more than one. A directory can list orgs that are nobody's sub-orgs (HELM decision 17).
* **Mailing across sub-orgs.** Consent is given to one org, so a parent org can mail a sub-org's contacts only when they are also subscribed to the parent. A customer setting, on by default where there are sub-orgs, makes each sub-org's sign-up form name the parent and record consent for both, as two separate links. Contacts who signed up or were imported before that stay with their sub-org until they opt in, and a person can leave the parent's mailings and keep the sub-org's. The parent reaches only its own sub-orgs, never orgs that a sub-org merely lists in its directory (decision 41).

### Campaign email

Building and sending email to lists is a feature of the hosted system only. A local-mode site exports a list and sends it from another platform.

- **Sending domain.** Campaigns are sent from the customer's own authenticated domain. On a shared domain, one customer's poor list would harm delivery for every customer, password resets included (decision 34).
- **Mailbox provider rules.** Large senders to Gmail need SPF, DKIM and a DMARC record, one-click unsubscribe on promotional mail, and a complaint rate under 0.3%. The hosted system meets these for every campaign, whatever its size.
- **A separate stream.** Campaigns do not share a sending stream with notifications, so complaints about a campaign cannot delay a password reset.
- **Own sending account.** A customer can connect its own account with an email provider, which keeps its sending reputation and its costs with it.
- **Who receives a campaign.** Only contacts who are subscribed to the sending org and are not marked do not email. An unsubscribe applies at once and is never undone by an import.
- **Composing.** The first version reuses the email template system: the global layout, a body and variables. A drag-and-drop builder is a later step.

## Planned addons the foundation must support

Only Capstan and HELM carry their own names. Every other addon is named Capstan plus what it does, such as Capstan Events and Capstan Participation, and the hosted service follows the same rule (decision 26). Mobile apps carry each customer's own name.

### Capstan Participation

Capstan Participation is not specified yet, but v1 has to leave room for it, including event check-in. This section records what it will need and where v1 already provides it.

| Participation will need | Where v1 provides it |
| --- | --- |
| People who take part without operating an org | Contacts, with or without an account. Accounts need no org, and the dashboard has a personal context |
| A participant's link to an org and an event | The link to an org is Capstan's contact and org link. A registration for an event is kept in Participation's tables, keyed to the contact's UUID and the event's UUID |
| Permissions for one event only, such as coordinating it or checking people in | Role bindings scoped to one object |
| Events that do not depend on a calendar plugin | The Events addon's event records |
| Registration, update and cancellation emails | Addon email templates and notification types |
| A single org running its own events | Single-org mode |
| A history of RSVPs and attendance for each person | The activity log, through types that Participation registers |
| An RSVP without an account, where a site allows it | A contact needs no account |

- **Accounts by default.** Sending an RSVP requires an account (decision 32).
- **Guest RSVP as an option.** A setting, for the site and for each org, allows an RSVP with a name and an email and no account. It creates a contact, or reuses the one that already has that email.
- **Guest safeguards.** A guest RSVP passes the captcha, is rate limited, and is confirmed through a link sent to the email given, so nobody can register another person without their knowledge. The guest's check-in code arrives in that email.
- **Guests who sign up later.** Their account is linked to the same contact once the email is verified, and their earlier RSVPs appear under My events.

### Check-in

This is the intended design, kept simple so that it adds little new surface.

1. The participant opens My events in their personal dashboard and shows a QR code or barcode for that event. A guest opens the link in their confirmation email instead.
2. The code holds only a random token for that one registration. It carries no name, email or account ID, and the server stores the token hashed.
3. A member with the check-in capability on that event opens its check-in screen. They scan the code with the device's camera, or find the person's name in the list and mark them present.
4. The server confirms the member holds the capability on that event and that the token belongs to a registration for it. It then records who was checked in, by whom and when. Scanning the same code twice changes nothing.

- **Web first.** All of this runs in the frontend dashboard in a phone's browser, which can use the camera on an HTTPS site. It works in local and remote mode and does not need an app.
- **The app later.** A customer's branded app calls the same routes on the external system, so adding check-in to it is interface work only.
- **Left out to keep it small.** There is no offline scanning, no code that rotates over time, and no check-in station that works without signing in (decision 17).
- Check-in routes are rate limited. Every check-in writes an audit entry and an attendance line in the person's activity.

### Capstan CRM

A planned addon for orgs that have no other system for their contacts. Version 1 provides the contact record, the contact and org link, consent and the activity log, so the addon adds screens and no new foundation (decision 33).

| Part | Where it lives |
| --- | --- |
| An org's contact list, with search | Open-source addon |
| Editing contacts, and custom fields | Open-source addon |
| Static lists | Open-source addon |
| CSV import, matched on email | Open-source addon |
| CSV export for use in an email platform | Open-source addon |
| A contact's activity, in the org dashboard | Open-source addon |
| Building and sending email to lists | Hosted system only |
| Lists and mailings across several sites | Hosted system only |

- **Left out.** There is no automation, scoring or pipeline. The risk in a CRM is scope, and these are where it grows.
- **Exports for mailing.** Only contacts subscribed to that org's mailings are included, and anyone marked do not email is left out. Each export needs `capstan.contact.export` and writes an audit entry.
- **Other systems.** Many orgs already keep contacts in a tool such as EveryAction or Action Network. The activity stream can feed those through webhooks, which may serve such an org better than lists in WordPress. The design allows for it, and it is built when an org asks.
- **Both modes.** Like every addon it runs in local and remote mode. In remote mode the contacts are held by the external system.

* **Imports.** An imported contact is recorded as never asked unless the file gives consent and where it came from. An import never changes an unsubscribe or a do not email.

## Decisions to confirm

Each row is a fork the new structure opened. "Applied" says whether this draft already follows my default, so nothing here was changed without a flag.

On 28 November 2026 you accepted every default in this table that was still unconfirmed. Where a row added that day says a detail is mine, that detail has not been confirmed separately.

| # | Decision | My default | Applied | Why |
| --- | --- | --- | --- | --- |
| 1 | Which fields sit on the org | Name, logo, logo background, website, primary phone, EIN, contact email and social media accounts on the org. Everything else on the listing. | Yes | Any addon needs these to show an org, and EIN helps match duplicates. |
| 2 | Where locations live | On the org, in Capstan | Yes | Listings, event venues and future volunteer shifts all need them. |
| 3 | Usernames | Sign in with email only, and drop usernames | Yes. You confirmed this on 28 November 2026. | It removes username guessing and the profanity filter. WordPress still gets a generated login name. |
| 4 | Permission model | Roles and bindings, as described under Permissions | Yes | Addons need their own permissions per org and per event, and adding scope later would mean a migration. This replaces the single member role from the first draft. |
| 5 | API key visibility | Write-only: members can replace or remove a key but never read it | Yes. This changes your spec, which showed keys to other members with a warning. You accepted the change on 28 November 2026. | A visible key can be copied by any member, including one who is later removed. |
| 6 | Edits after approval | Keep "no approval", and add an edit history, a digest for admins, one-click revert, and an optional site setting to hold edits for review | Yes. You confirmed this on 28 November 2026. | Once approved, a listing can otherwise be changed to anything. |
| 7 | Mobile apps | Branded apps for select customers of the hosted system, so remote mode only. An app signs in to the external system, and Capstan in WordPress never acts as an authorization server. | Yes | Native signed-in screens and push both need a central service. Local-mode sites use the dashboard in a phone browser. |
| 8 | Collaborations | Schema allows several orgs per item. v1 uses one primary org. | Yes | It avoids a migration later without building the feature now. |
| 9 | Accessibility level | WCAG 2.2 AA in place of 2.1 AA | Yes | 2.2 is current and includes 2.1. |
| 10 | Core documents | Code of conduct and key-handling notice belong to Capstan | Yes | Both apply to every addon. I had earlier placed the key notice under HELM. |
| 11 | Claim evidence | Ask claimants for their role and a work email, and notify the org's public contact when a claim is filed | Yes. You confirmed this on 28 November 2026. The notice goes to the org's contact email (decision 51). | A claim is the easiest way to take over someone else's listing. |
| 12 | Signup without documents | Signup stays closed until site terms and privacy policy are published | Yes | Otherwise the first accounts have accepted nothing. |
| 13 | Hours of operation | Structured open and close times per day, plus a free-text note | Yes. You confirmed this. | Structured hours allow an "open now" filter and consistent display. |
| 14 | Storing coordinates | Two modes. Session geocoding in the browser is the default and stores nothing. Permanent geocoding is opt-in, stores coordinates and is billed by Mapbox. | Yes. You confirmed this. | Mapbox allows storage only with its permanent option, which has no free allowance. Checked against Mapbox's pricing page and documentation on 23 November 2026. |
| 15 | Participants | Participants are contacts, and their link to an org is Capstan's contact and org link. Membership is for people who operate an org's dashboard. | Yes. Revised on 25 November. | Otherwise every volunteer appears in the Members screen and the invitation flow. The link moved from the Participation addon into Capstan when contacts were added. |
| 16 | Switching from multi-org to single-org | Allowed after a confirmation that lists the orgs that will be hidden. Nothing is deleted. | Yes | You asked for the mode to be reversible at any time. |
| 17 | Check-in scope | Web dashboard first, online only, one fixed token per registration | Yes, as the plan | Offline scanning and rotating codes add the most complexity for the least benefit at a volunteer event. |
| 18 | Email templates per org | Site-wide templates in v1, with the org's name and logo available as variables | Yes | Per-org overrides multiply the templates an admin has to maintain. |
| 19 | Template syntax | Plain {{variable}} placeholders, escaped by default, with no PHP or shortcodes | Yes | Raw HTML editing stays safe when the only dynamic parts are escaped values. |
| 20 | Default role for new members | Org manager | Yes | It keeps your original behavior, where all delegated users are equal, until a site wants narrower roles. |
| 21 | Keys for public reads | None. Public routes are open and rate limited per address. | Yes | The app key existed for a general app. Apps now talk to the external system. Keys can return if an integration needs higher limits. |
| 22 | Which instance an app connects to | Each app is built for one customer's instance. No general app is published. | Yes. You confirmed this. | A fixed address removes the question of which server to trust. Apps are published under each customer's own developer account, which Apple requires for apps built from a shared template. |
| 23 | Mail in remote mode | The external system sends all Capstan mail through its own gateway. WordPress sends none. | Yes. You confirmed this. | Sending no longer depends on the site's host or on WP-Cron, and bounces and unsubscribes are handled in one place. |
| 24 | Closing an account on multisite | Remove the person from this site and erase their Capstan data here. Delete the network user only when Capstan created it and it belongs to no other site. | Yes | The user may belong to other sites on the network, which Capstan must not affect. |
| 25 | Capstan signup and the network's registration setting | Capstan signup works whatever the network's registration setting says, and a super admin can switch it off for the whole network. | Yes | Most networks keep registration closed, and the one site using Capstan still needs signup. The off switch leaves the network admin in control of who creates network users. |
| 26 | Addon names | Only Capstan and HELM carry their own names. Other addons are named Capstan plus what they do. | Yes. You confirmed this. | A descriptive name needs no explanation, and keeping names scarce keeps HELM distinct as the flagship. |
| 27 | US Census geocoder | Included in v1 as a free option that stores coordinates, for sites in the United States. Mapbox session stays the default. | Yes. You asked for this. | It gives US sites stored coordinates, and so every map feature, at no cost. Checked against the Census geocoder's API documentation on 23 November 2026. |
| 28 | Contact record | A contact is the base record for a person, and an account is a contact who can sign in. A minimal contact record is in v1. | Yes. You confirmed this. | Activity, registrations and lists then point at one person from the start, and a guest RSVP has somewhere to live. |
| 29 | What an org knows about a contact | The email identity is held once per site. Everything else sits on a link between the contact and the org, and an org sees only its own links. | Yes | In a directory of independent orgs, one org must not learn about a person's dealings with another. |
| 30 | Activity log | Stored from v1 through registered types, separate from the audit log. The v1 view is in wp-admin, for site admins. | Yes. You asked for this. | History cannot be filled in afterwards. Org managers have no wp-admin access, so their view comes with Capstan CRM in the dashboard. |
| 31 | Activity retention | A site setting of 6, 12 or 24 months, or never, with 24 months as the default | Yes | Attendance history is the most sensitive data Capstan holds. Change the default if you want history kept longer. |
| 32 | RSVPs and accounts | An RSVP requires an account by default. A setting allows an RSVP without one, confirmed through a link sent by email. | Yes, as the plan. You confirmed this. | The email confirmation for guests is my addition. Without it, anyone could register another person. |
| 33 | Capstan CRM | Open source: contact lists, custom fields, editing, CSV import and export, and the org-level activity view. Hosted only: campaign email and anything across sites. No automation or scoring. | Yes, as the plan | The paid parts are the ones that cost money to run, and a small scope keeps the addon buildable. |
| 34 | Sending domain for campaign email | The customer's own authenticated domain is required. The shared domain is for notifications only. | Yes, as the plan | On a shared domain, one customer's poor list harms delivery for all of them. This narrows the shared-domain default I gave earlier. |
| 35 | Several sites on one instance | Supported by the hosted system. Sites and apps are registered clients with an org scope, and each customer's data is in its own database. | Yes, as the plan. You accepted the separate database on 28 November 2026. | Data is already scoped to orgs, so a site is only a window onto them. Separate databases make export, deletion and legal requests simpler for each customer. |
| 36 | Parent orgs and sub-orgs | An org can have a parent, and a role can be scoped to an org and the orgs beneath it. v1 stores the parent and does not use it. | Yes | It lets a parent org's staff work across its sub-orgs without a second permission system. Reserving it now costs one unused field. |
| 37 | Site-wide do not email | A flag on the contact that records who set it, when and why. It stops service and optional email and never required email. | Yes. You confirmed this. | Consent per org and preferences per type left no way to record "stop everything" or an address that bounces. |
| 38 | Where email preferences live | On the contact, where the first contacts draft had them on the account | Yes. You confirmed this. | A contact with no account, such as a guest who sent an RSVP, has to be able to opt out too. Moving them later would be a migration. |
| 39 | Classes of email | Required, service and optional. Every notification type declares one. | Yes. You confirmed this. | The class decides what an opt-out stops, so each addon's messages behave the same way. |
| 40 | Consent states | Never asked, subscribed and unsubscribed | Yes. You confirmed this. | An imported or guest contact who was never asked must not count as subscribed. |
| 41 | A parent org mailing its sub-orgs' contacts | Only contacts who are also subscribed to the parent. A customer setting, on by default where there are sub-orgs, makes every sub-org sign-up name the parent and record consent for both. | Yes, as the plan. You confirmed this. | Consent is given to one org. New sign-ups are reachable by the parent because they agreed to it in the wording they saw, earlier and imported contacts are not, and the two unsubscribes stay separate. It also protects delivery, since people who never agreed are the ones who mark mail as spam. |
| 42 | Translation readiness | Every string is translatable from the first commit, with one text domain per plugin and layouts that work right to left. Translating what orgs write is not in v1. | Yes. You confirmed this. | Adding it later means touching every file. |
| 43 | Licence, distribution and requirements | GPL version 2 or later. Published on WordPress.org and as GitHub releases. PHP 8.1 or newer and WordPress 7.0 or newer. | Yes. You confirmed this. | The licence decides which libraries can be bundled. About 78% of WordPress sites ran PHP 8.1 or newer in November 2026, and PHP 7.4 has had no security fixes since November 2022. About 72% of WordPress sites ran version 7 that month. |
| 44 | Map library | Mapbox GL JS version 3, loaded from Mapbox's servers at a pinned version, only with a token and consent, and created when it scrolls into view. | Yes. You confirmed this. | It has not been open source since version 2, so it cannot be bundled. WordPress.org's guidelines allow loading code from a documented service. |
| 45 | Schema versions and upgrades | Each plugin stores a schema version and runs numbered upgrade steps in order, site by site on multisite. | Yes. You confirmed this. | Capstan keeps its data in its own tables, so the second release already needs a safe way to change them. |
| 46 | Who a notification is addressed to | A contact, or a bare address for an invitation. The dashboard's list is for contacts who have an account. | Yes. You confirmed this. | Preferences and opt-outs hang from the contact, and guests will need notifications too. |
| 47 | Rate limits and cached pages | One rate-limit service, forwarded headers trusted only from listed proxies, and form tokens fetched when the form is submitted. | Yes. You confirmed this. | Behind a proxy every visitor can appear to share one address, and a cached page can serve a stale token. |
| 48 | Uploaded images | Embedded details are stripped, the longest side is at most 2,560 pixels, and a listing holds 10 photos by default. | Yes. You confirmed this. You also confirmed the 10-photo limit. The 2,560-pixel size is my default. | A phone photo can carry the GPS position where it was taken. |
| 49 | Suspending, archiving and deleting an org | Deletion is soft for 30 days and then permanent. Each state has one rule that every addon follows. | Yes. You confirmed the 30 days. The other rules are my defaults. | Each addon would otherwise invent its own rule, and a deleted org could leave published events or stored keys behind. |
| 50 | Sign-in security | Two-step sign-in with an authenticator app or email codes, as a site setting that is off by default and applies on Capstan's sign-in page. Passwords need at least 12 characters, with an opt-in check against breached passwords. | Yes. You confirmed this. You also confirmed the rule for accounts with wp-admin access. The three settings and the recovery codes are my additions. | Other two-factor plugins hook WordPress's sign-in process and show their step on the WordPress login screen, so they do not cover Capstan's page cleanly. |
| 51 | Contact email on the org | One optional contact email on the org record, with a switch to show it publicly that is off by default. It receives only notices about the org's own record. | Yes. You confirmed this. | An unclaimed org has no members, so the claim notice in decision 11 had nowhere to go. |
| 52 | What remote mode requires of the contract | Six requirements are fixed before the contract is frozen. The full remote-mode spec waits until work on the external system starts. | Yes. You confirmed this on 29 November 2026. | Anything remote mode needs that the contract lacks would be a breaking change after release. |
| 53 | Admin routes and the remote driver in v1 | Every admin action on Capstan's data has a REST route in v1, built as a thin wrapper over its service. The remote driver itself is not in v1. v1 has the service interfaces and contract tests that run over HTTP only. | Yes. You confirmed this on 29 November 2026. | In remote mode the wp-admin screens reach the external system through these routes, and the contract tests can cover them from the start. |
| 54 | Competing updates, and routes for templates and settings | Two updates to the same record are merged field by field. An update is refused only where someone else has changed the same field, and the answer then carries both values. Email templates, the mail log and the settings that hold rules get REST routes in v1. Settings that describe one WordPress site, such as its pages and its map token, stay local. | Yes. You confirmed this on 29 November 2026. | Two managers editing different fields of one org should not block each other. Templates and rules belong to the organization's data, so the external system must be able to hold them. |
| 55 | Repositories | Two public repositories. The contract and its tests live in capstan-contract under the MIT licence. The three plugins and the test addon live in one repository, capstan, under GPL version 2 or later, with the contract pinned to a tagged release and a tag prefix for each plugin. | Yes. You confirmed this on 29 November 2026. | The hosted system and the apps can build against the contract without taking on the GPL. One repository for the plugins lets a change that crosses plugins land and be tested as one piece. |
| 56 | Country on a location | A location has a country, stored as a two-letter code. It defaults to the site's default country, which is a site setting. | Yes. You confirmed this on 29 November 2026. | An address is ambiguous without a country, and the geocoding choices already allow for addresses outside the United States. |
| 57 | EIN is optional and private | An EIN is never required and nothing depends on it being present. The field is marked optional, with a line on what it is used for. Only the org's members and site admins see it. In duplicate checks it counts only when both orgs have one, and a shared EIN is a hint and not proof. | Yes. You confirmed this on 29 November 2026 and asked that it be plainly optional and never relied on. Treating a shared EIN as only a hint is my addition. | Many groups have no EIN, and people are wary of handing over numbers like it. A fiscally sponsored project can use its sponsor's EIN, so two different orgs can share one. |
| 58 | What members see of each other | A member who may manage members sees each member's name, email and roles. Other members see names only. | Yes. You confirmed this on 29 November 2026. | A member's email is personal data, and most members have no need for it. |
| 59 | Keys typed in the wizard | The credential service holds the key against the draft request, moves it to the org on approval, and deletes it when the request is cancelled or rejected. | Yes. You confirmed this on 29 November 2026. | A new org does not exist until it is approved, so a key such as an Eventbrite token had no org to be stored under. |
| 60 | Text alternatives for images | Every image shown publicly has one. A listing photo has an optional description, with a line naming the org when it is empty. An event image uses the event's title, and a logo uses the org's name. | Yes. You confirmed this on 29 November 2026. Using the org's name for a logo is my addition. | WCAG 2.2 AA requires it, and the specs had no field for a photo's description. |
| 61 | Names in the contract | Capstan's own capabilities are capstan.org.edit, capstan.members.manage and capstan.org.archive, and a credential slot names the capability that may set it. The request type keys and the event names are as listed in the Capstan Contract. | Yes. You confirmed the names on 3 December 2026. | The spec gave the Org manager role every org-level capability without naming Capstan's own, and a name cannot change once it has shipped. |
| 62 | Analytics through Backplane | Backplane is optional, and each plugin registers its own set with it. A request whose address carries a token prints no tags. The dashboard is not measured unless a site switches that on. No personal data and no record id is sent, and Capstan's domain events are never passed to analytics. | Yes. You approved this on 3 December 2026, including the swap of an invitation's token for a cookie, and sending no event for an accepted invitation. The event names, the no-cache rule for token requests, the same swap for a password reset, and the test that looks for email addresses and UUIDs are my additions. | Analytics records whole addresses and cannot be erased from Capstan, and a member's page views would show which org they belong to. |
| 63 | Frontend styles | Sass source, with a CSS custom property for every value a site might change. Block, element and modifier class names. Extra wrappers by a fixed rule. A default look that inherits from the theme, and block supports on public blocks. | Yes. You set the direction on 4 December 2026 and approved theme inheritance and block supports. The wrapper rule, stable names, the linter, logical properties, tokens declared as data and the email exemption are mine. | A custom property can be overridden by one printed style block, which is what a styles addon needs. Rules that a linter checks keep holding as the code grows. |
| 64 | Admin interface | Capstan's admin screens are drawn with Mood Ring, a library shared with Method and Backplane, in its Violet scheme. Capstan bundles a pinned copy and its addons use it. | Yes. You approved Mood Ring, its name and the schemes on 5 December 2026. That Capstan's copy serves its addons is mine. | One look across the three toolsets, and one tested set of accessible form helpers in place of markup written for each screen. See the Mood Ring spec. |
| 65 | When a new org exists | No org exists until its request is approved. Approval creates the org as active and makes the requester its first member. An org's status has no "pending". | Yes. You confirmed this on 6 December 2026. It follows decision 59, which already said that a new org does not exist until approval. | The contract said a request has no org until approval, and this spec said the org "stays pending". One of the two had to change. |
| 66 | Who can read an org that is not active | Only its members and site admins read a suspended org, and only site admins read an archived or deleted one. Everyone else gets "not found". | Yes. You confirmed this on 6 December 2026. The rule is my recommendation. | A public "suspended" would announce an unresolved report against a named organization, and the org's details would stay readable while its listing is unpublished. |
| 67 | When events are delivered | An event is held until the change that caused it is saved. The audit entry is written with the change. Every other listener runs afterwards on its own, and a failure in one is logged and stops nothing. | Yes. You confirmed this on 6 December 2026. The rule is my recommendation. | Approval applies everything or nothing. Without the hold, an approval that was undone could already have sent its "approved" email. |
| 68 | Documents before sign-up, and the sign-in routes | Documents and acceptance records are built before sign-up. The shapes of the sign-in routes are written down and approved before sign-up is built, in a file in the capstan repository, outside the shared contract. | Yes. You confirmed this on 6 December 2026. Both are my recommendation. | Sign-up records which version of the terms a person accepted, so its shape depends on documents. Rule 17 of the contract keeps sign-in out of the shared contract. |
| 69 | Whether signup signs the person in | No. Signup answers in the same way for a new address and for one that already has an account, and starts no session. The emailed link verifies the address and signs the person in. | Yes. You confirmed this on 6 December 2026, with the draft of the sign-in routes and its three error codes. The change is my recommendation. | If only a new address got a session, anyone could use signup to test whether an address has an account here. |
| 70 | The addon API version | A whole number that only ever means a minimum. It rises by one when the registration API or a service gains something an addon can depend on. A declaration that is not a whole number switches the addon off, with a notice that says so. | Yes. You confirmed this on 8 December 2026, after the review of the first pull request. The format is my recommendation, and so is leaving breaking changes to a new major version. | PHP ranks 1.0 above 1, so an addon that asked for 1.0 was told that Capstan was too old. A comment in the scaffold also said the version rises on breaking changes, which contradicted the minimum this spec describes. |
| 71 | Addon names | Unique. A second addon that announces a name already taken is switched off with a notice. | Yes. You confirmed this on 8 December 2026. The rule is my recommendation. | A name appears in discovery and in the names of the addon's capabilities, so two addons cannot share one. |
| 72 | A failed upgrade step | Its number and time are remembered, never the error's message. Capstan tries again no sooner than 15 minutes after a failed attempt, and the notice stays until the step succeeds. A run that died counts as failed. | Yes. You confirmed this on 8 December 2026. The rule and the 15 minutes are my recommendation. | The first build retried on every page load by any visitor, and a step that died from a time or memory limit never showed a notice. |
| 73 | A downgraded site | Capstan shows a notice that says to update it, runs no step, and refuses every service (decision 74). | Yes. You confirmed this on 8 December 2026. The rule is my recommendation. | Downgrades are not supported (decision 45), and silence would leave old code running on a newer schema. |
| 74 | A schema that is not current | Every service refuses with one error until the schema is current. Addons still register. | Yes. You confirmed this on 8 December 2026. The rule is my recommendation. | New code on an old schema would otherwise fail one query at a time, in ways that are hard to trace. |
| 75 | Upgrade steps and the data mode | Steps run only on a site whose data is local. Elsewhere the stored version stays where it is, and the missing steps run once the mode is local. | Yes. You confirmed this on 8 December 2026. The rule is my recommendation. | A site told that its data lives elsewhere should have nothing written locally. What the remote driver keeps locally is for the remote mode spec. |
| 76 | Notices outside Capstan's screens | They use WordPress's own notice. Mood Ring's notices are for Capstan's own screens. | Yes. You confirmed this on 8 December 2026. The first build chose it, and I recommended keeping it. | Mood Ring never restyles a core screen, and these notices appear on core screens such as Plugins. |
| 77 | How addons announce themselves, and a mode that is not local | An addon adds itself on the action capstan\_register\_addons. A switched-off addon stays active as a plugin and does nothing, and its notices go to people who can manage plugins. On a site whose mode is not local, addons still register and every service refuses. A site with no mode set is local. | Yes. You settled these four in the build session on 7 December 2026, before the first build. | The spec left them open, and each is visible to an addon's author or a site admin. |
| 78 | Upgrade steps and services | A step changes tables and stored data directly. It calls no Capstan service and emits no event. The permission check, the callers and the dispatcher refuse during an upgrade, like every other service. | Yes. You confirmed this on 8 December 2026, after the second review. The first build chose the refusal, and I recommended keeping it. | Services are written for the schema the code ships, so one called in the middle of an upgrade would run new code on a half-upgraded schema. The repository's rules had said the system caller exists for upgrade steps, which was my mistake. |
| 79 | A notice during an upgrade | While another request is upgrading a site, people who can manage plugins see a notice that says Capstan is updating its data and that its features are unavailable until it finishes. When a failed step is remembered, only its notice shows. | Yes. You confirmed this on 8 December 2026. The notice is my recommendation. | Decision 74 turns Capstan's features off in that window. After a run dies, nothing else would explain why for up to 15 minutes. |
| 80 | Details of decisions 70 to 72 | An API version is a whole number from 1 up, written without leading zeros. A name belongs to the first addon that announces it, even one that is switched off, and the notice for a taken name gives the second addon's plugin folder. A run that died is timed from the last moment it was known to be alive. The notice for a failure outside a step says that the next step did not finish. | Yes. You confirmed these on 8 December 2026, after the second review. The stricter version form and the plugin folder are my recommendations. The rest are the first build's choices, which I recommended keeping. | The stored schema version is already held to one written form. A plugin folder is what an admin can find on the Plugins screen. Giving the name to the first addon stops an update of Capstan from changing which of two addons runs. |
| 81 | The test addon's guard | The test addon runs only where WordPress reports the environment type local. A site that declares no type is reported as production, so it is refused, and so are staging and development. Its callers and known records come from WP-CLI commands and from nothing else, so it adds no address on the web. The command that adds the known records refuses on a site that holds Capstan records it did not make. Where the addon is refused it is switched off, as decision 77 means it, with a notice that says so. It is never part of a release. | Yes. You settled this on 9 December 2026, on issue 2 of the capstan repository, before the test harness was built. Allowing local only, and keeping the addon out of every release, are my recommendations. The other parts were the build session's proposal. | The addon creates an administrator and prints that account's session, so it must never run on a live site. WordPress means development for sites that can be reached from the internet. A command takes a shell on the server, and a request to the site does not. |
| 82 | How a contract-test caller signs in | In local mode a contract-test caller uses a real WordPress session. The test addon adds no way to sign in. Its command creates each caller's WordPress user and prints the request headers of a session for that user: the logged-in cookie and the REST nonce. The contract's test client changes, in capstan-contract, from a bearer token to headers that the server under test supplies. | Yes. You settled this on 9 December 2026. It is my recommendation: the build session had read the contract's tests as wanting a bearer token. The command is built. The change to the contract's test client is not made yet, and it is due before the first contract test that signs in. | A token that the test addon accepted would be a way to sign in that exists only under test, in a plugin that sits beside the real ones. WordPress also skips its cookie and nonce check for a user set that way, so the contract tests would never use the path a browser uses. The hosted system can supply a token through the same headers. |
| 83 | How the test site is reset | No plugin, the core included, holds code that empties Capstan's records for a test. The reset empties the test site's database from outside WordPress. Capstan then upgrades from nothing on its first load, and the test addon adds the known callers and records through services. Deleting a record through a service is not ruled out. | Yes. You settled the reset on 9 December 2026 and the sentence on 10 December 2026, after the review. Resetting from outside WordPress is my recommendation: the build session had offered three ways, and each put the emptying in a plugin. The sentence took three wordings. My first was too wide, because Capstan itself deletes an org. My second no longer ruled out a method in the core that empties its tables, and the review caught that. | Code that can empty Capstan's tables is the one thing a live site must never run by accident, so it exists nowhere. The tool that runs the local site can only reach the database of the site it started. Each run also shows that Capstan installs from nothing. |
| 84 | Which PHP and WordPress versions the tests run on | A PHP version from 8.1 up is tested once WordPress lists it as compatible with at least one WordPress version. The tests run on WordPress 7.0 and on the two newest releases. The newest WordPress runs on every tested PHP version. Each older one runs on PHP 8.1 and on the newest PHP that WordPress lists for it. Every pair runs on a single site and on multisite. | Yes. You settled the pairs on 9 December 2026, on issue 2 of the capstan repository, and the rule for a new PHP version on 11 December 2026, on issue 23. Both are my recommendations. Until then this spec said that tests run up to the newest PHP release, and a review found that the two disagreed. | An older WordPress on a PHP version released after it can fail on WordPress's own notices, which says nothing about Capstan. A PHP version that the test tools cannot install yet would turn every pull request red. The cost is that a new PHP release goes untested until WordPress lists it. |
