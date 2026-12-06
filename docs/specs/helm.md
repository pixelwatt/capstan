# HELM Addon Spec

> **Snapshot.** This is a copy of the living document [HELM Addon Spec](https://claude.ai/artifact/R8kCRYrd8ewDj7LZmc2Vs4) at revision 77, taken on 5 December 2026. The living document is the original. Never edit this file: when a spec changes, the copy is replaced as a whole (see docs/README.md).

Nov 15, 2026 · @Rob

HELM is the directory addon for Capstan. It publishes a listing for each organization and lets organizations submit and maintain that listing from the frontend. Accounts, organizations, membership, permissions, notifications and legal documents come from Capstan, and events come from the separate Events addon.

## Scope

HELM owns the public directory. Who a person is, which organization they act for and what they may do all come from Capstan.

| HELM feature | Capstan service it uses |
| --- | --- |
| Listing for each org | Organizations, ownership links, the permission check |
| Submitting and claiming a listing | Onboarding wizard, approval queue, versioned documents |
| Proposed taxonomy terms | Approval queue |
| Listing details and categories screens | Dashboard shell |
| Maps | Locations, the maps token |
| Emails and alerts | Notification types, email templates and the mail layer |
| Data for the dashboard and mobile apps | REST contract and discovery |

- HELM requires Capstan and nothing else. Events moved to the separate Events addon, and HELM works with it when it is active.
- HELM is built for multi-org mode. In single-org mode it shows one listing, and submissions, claims and archive filters are switched off (decision 13).
- An org has at most one listing in each directory, and a site has one directory in v1 (decision 17).
- HELM declares `Requires Plugins: capstan` and checks Capstan's API version on load.
- Identifiers: PHP namespace `Helm\`, the `helm_` prefix, and REST namespace `helm/v1`.
- Every rule in Capstan's Architecture rules and Cross-cutting requirements applies here, including WCAG 2.2 AA, captcha and cookie consent.
- On multisite, HELM follows the rules in the Capstan spec. Its listing index table uses the site's own prefix, and each site's directory is independent.
- For a customer of the hosted system with a parent org and sub-orgs, HELM on the parent's site can serve as the directory of those sub-orgs. See Several sites on one instance in the Capstan spec.
- HELM follows Capstan's rules for the licence, the minimum PHP and WordPress versions, translation and schema upgrades (see the Capstan spec).

## Listings and fields

A listing is the public directory page for one organization. It is a post of type `helm_listing`, linked to its org through Capstan.

- The post type is public and has an archive (`has_archive` is true).
- The block editor is not used for it. Site admins edit in the classic editor with metaboxes, and organizations edit from the frontend dashboard.
- A listing is a draft, pending approval, published, or suspended by an admin.
- The listing title mirrors the org's name. HELM updates it when Capstan reports the org changed.
- Edits to a published listing publish at once. HELM records every change to a listing's fields, photos and categories in Capstan's edit history, and the digest, revert and optional hold for review apply (see Edits after approval in the Capstan spec).

### Fields

| Field | Stored on | Input | Notes |
| --- | --- | --- | --- |
| Organization name | Org | Text, required | Also the listing title |
| Logo | Org | Image upload |  |
| Logo background color | Org | Hex color | Mainly for logos with a transparent background |
| Website URL | Org | URL |  |
| Primary phone number | Org | Text |  |
| EIN | Org | Text | Optional, and marked as optional. Seen only by the org's members and site admins, never on the listing (Capstan decision 57) |
| Locations | Org | See Capstan's Locations | Shown on the listing's map and used as calendar venues |
| Description | Listing | Content editor | The post content |
| Short description | Listing | Textarea with a low character limit | Used in list and grid views. The excerpt is used when it is empty. |
| Photos | Listing | Multi-file upload, sortable, removable | Sorting needs a keyboard alternative to drag and drop. A listing holds up to 10 photos by default, and Capstan strips embedded details and resizes each one (see Uploaded images in the Capstan spec). Each photo has an optional description, which is its text alternative. When it is empty, "Photo from" and the org's name are used (decision 24) |
| Year founded | Listing | Number |  |
| Budget size | Listing | Range slider | The slider steps through five bands of yearly budget: under $50,000, $50,000 to $250,000, $250,000 to $1 million, $1 million to $5 million, and over $5 million. It defaults to 0, which omits the field (decision 22) |
| External events calendar | Listing | URL | For orgs whose events cannot be aggregated |
| Social media accounts | Org | See Capstan's Social media accounts | Shown on the listing by Capstan's social links block |
| Event feeds | Org, in the Events addon | See the Events addon spec | Managed by the Events addon when it is active |

Every field above is public, and each one is labelled as public where it is entered.

### Storage rules

- Every listing meta key is registered with `register_post_meta()`, with a type, a sanitize callback and an auth callback. Admin metaboxes, the dashboard and any sync then pass through the same rules.
- CMB2 only draws the admin metaboxes. Its own REST exposure stays off.
- Fields stored on the org are shown in the listing's metaboxes but read and saved through Capstan's org service, using CMB2's override filters (`cmb2_override_meta_value` and `cmb2_override_meta_save`). Confirm those against the CMB2 version in use.
- Nothing that is filtered or sorted on lives inside a serialized array.

### Listing index

HELM keeps an index table with one row per listing and one per listing location. It holds the values the archive filters on: year founded, budget band, coordinates where they are stored, and the org fields copied in. Taxonomy filters use WordPress term relationships. Every listing and every index row carries a directory identifier, which in v1 is always the site's one directory.

The index is rebuilt for a listing whenever the listing, its org or a location changes, and a Tools action rebuilds all of it. It exists so filtering never scans post meta, and so the same query can be served by the external system in remote mode.

### Social media accounts

Social media accounts are stored on the org in Capstan, which defines the subfields, the rules, the frontend editing and the social links block (see Social media accounts in the Capstan spec). HELM uses them in three places.

- **Display.** HELM's default listing template places Capstan's social links block, set to the listing's org. It is hidden when the org has no accounts, and it is not shown on cards in list and grid views.
- **Admin.** The listing editor shows the accounts in a CMB2 repeatable group that reads and saves through Capstan's org service, like the other org fields.
- **API.** The accounts are part of the org resource in Capstan's API. A listing response points to its org and does not repeat them.

## Taxonomies

HELM ships six default taxonomies, and each site chooses which to use.

| Taxonomy | Name | Shape | Default terms and purpose |
| --- | --- | --- | --- |
| Cause area | `helm_cause` | Hierarchical, two levels at most | The primary way to browse. Seeded from the NTEE major groups that the IRS and Candid use: Arts & Culture, Education, Environment & Animals, Health, Human Services, Housing, Food, Youth Development, Civic & Advocacy, Faith-based, Public Safety & Disaster. A second level is added only where a group gets crowded, such as Human Services into Food, Shelter and Legal Aid. |
| Population served | `helm_audience` | Flat, multi-select | Children & Youth, Seniors, Veterans, Immigrants & Refugees, People with Disabilities, Unhoused, LGBTQ+, Families, Low-income. This follows the 211/AIRS pattern: what an org does and who it serves are separate questions. |
| Service area | `helm_service_area` | Hierarchical: county, then city or neighborhood | Separate from the physical address, which is geocoded for the map. An org with one office may serve five counties, and filtering on address would miss it. |
| How to help | `helm_involvement` | Flat | Volunteer, Donate, In-Kind, Board Service, Pro Bono, Events. Most visitors arrive wanting to do something, not knowing which org. |
| Org type | `helm_org_type` | Flat, effectively single-select | 501(c)(3), 501(c)(4), Fiscally Sponsored, Mutual Aid/Informal, Government Program, Foundation/Funder. It matters to donors for deductibility and keeps the directory honest about what is listed. |
| Services offered | `helm_service` | Flat, optional | Meals, Shelter Beds, Tutoring, Counseling, Job Training, Transportation. Different from cause area, because a housing org might offer legal aid. Worth enabling only for large directories, since it grows fastest. |

### Rules

- All six are checked by default in the install wizard, and the admin can untick any of them. The choice can be changed later under Settings.
- A disabled taxonomy disappears from filter blocks, forms, the dashboard and templates.
- Admins can define their own taxonomies. HELM generates the taxonomy name with the `helm_` prefix.
- For default taxonomies that have a seed list, the wizard offers to import the default terms.

### Proposed terms

- In every taxonomy, an org can suggest a term that is not listed.
- A suggested term is a request in Capstan's approval queue. It is not added to the taxonomy and is not shown publicly until an admin approves it.
- While it waits, it appears under a "Pending approval" subheading beneath that taxonomy in the dashboard, with a link to cancel it.

## Public display

HELM ships a default block template for the single listing and one for the archive, and every part of both is a block a site can rearrange.

### Single listing

- The default template shows each field, or each small group of fields, through its own block.
- A map block shows the org's locations. It appears only when a global Mapbox token is set. It uses a location's stored coordinates when it has them, and otherwise geocodes in the visitor's browser (see Geocoding modes in the Capstan spec).
- The map follows Capstan's loading rules. Mapbox GL JS comes from Mapbox's servers only after the visitor has consented, the map is created when it scrolls into view, and its container holds the map's full size from the start so the page does not shift (see Maps token in the Capstan spec).
- A "Claim this organization" block shows a link near the bottom of the page when the org has no active members. It can be placed in custom templates.
- A "Last updated" block names the member who last edited, or shows the site's generic wording, according to that member's attribution preference.
- When the Events addon is active, an upcoming events block lists the org's events.
- Each location shows its hours as a weekly table with today marked, an open or closed label worked out in the browser, and the hours note. A location with no stated hours shows only the note. The hours come from Capstan, as described in its spec under Hours of operation.
- Capstan's social links block shows the org's social media accounts. It is hidden when the org has none.
- A contact email block shows the org's contact email, only when the org has chosen to show it (see Contact email in the Capstan spec).
- A "Report a problem" block shows a link on every listing (see Reporting a listing).

### Archive

- The default template holds a filter block and a directory listing block.
- **Filter block.** It can be laid out horizontally or vertically and holds up to five filters. Each filter is a taxonomy or a meta field.
- **Directory listing block.** It switches between list and grid display. The layout of a single listing inside it is editable with inner blocks, the way the Query Loop block works.
- Two behaviors are goals and not requirements: filters applying as they are changed, and options disappearing when they would lead to an empty result. Either can be dropped if it costs too much performance.
- Both blocks read from one REST route that returns results and the count for each filter option, served from the listing index. The first page is rendered on the server.
- **Search.** The filter block includes a search box that matches the org's name and short description. It is served from the listing index through the same REST route, and it combines with the filters (decision 18).
- **Order.** Results are in alphabetical order by org name. During a search, names that match come ahead of matches in the short description.

### Other blocks

| Block | Purpose |
| --- | --- |
| Add my organization callout | A button or callout, used around the site, that starts Capstan's wizard |
| Event to listing link | Placed in event templates. It links an event to the listing of the org that owns it. Needs the Events addon. |
| External calendar link | Links to the org's own calendar when its events cannot be aggregated |

### Reporting a listing

Edits publish without review and listings go stale, so visitors can flag one (decision 20).

- **The form.** The "Report a problem" link opens a short form: a reason chosen from wrong information, closed or moved, duplicate, inappropriate and other, an optional message, an optional email address for a reply, and the captcha. It needs no account and is rate limited.
- **What it creates.** A listing report in Capstan's approvals queue, showing the listing, the reason and the message. Several reports on one listing are grouped.
- **What an admin can do.** Dismiss the report, edit the listing, write to the org's members, or suspend the listing while it is checked.
- **Privacy.** The org's members are not told who reported. An email address given for a reply is kept only with the report and is deleted with it.

## Adding and claiming an organization

Capstan runs the wizard, and HELM adds two steps to it plus a duplicate check. Account creation, the organization details and the locations steps are specified in the Capstan spec. The event feeds step belongs to the Events addon.

### HELM's wizard steps

| Step | Contents |
| --- | --- |
| Listing details | Description, short description, photos (multi-file upload with sorting and removal), year founded, budget size (slider, 0 omits it), external events calendar URL |
| Categories | One set of checkboxes for each enabled taxonomy, each with a way to suggest a term that is not listed. Suggested terms wait for approval. The taxonomies shown depend on how the site is set up. |

### Duplicate check

Admins often pre-fill a directory with orgs they already know, so the wizard checks for an existing listing before the review screen.

1. HELM compares the submission with published listings on name, website domain, EIN, phone and address. An EIN counts only when both have one. A shared EIN is a hint and not proof, because a fiscally sponsored project can use its sponsor's number (Capstan decision 57).
2. A listing matches when it shares a website domain, a phone number or an EIN with the submission, or when its name is at least as similar as the site's threshold and one of its locations is in the same city. The threshold is a name similarity from 0 to 100, and 85 by default (decision 23).
3. When a listing matches, the submitter is asked whether it is their organization. They are not told which fields matched.
4. If it is, they choose what happens: merge, keep the existing listing, or replace it with their submission. They can choose once for everything or separately for details, categories, locations and, when the Events addon is active, event feeds.
5. A confirmation screen shows the listing that would result, with the option to edit.
6. Submitting creates a merge request. The matched listing does not change until an admin approves.
7. On approval no new org is created. The submitter becomes a member of the existing org, and its listing, locations and feeds are updated as chosen.

- Only published listings are compared, so the check never reveals pending or suspended orgs.
- If the submitter says the match is not their org, the submission continues as new, and the admin sees the possible duplicate on the request.
- If the matched org already has active members, the request is treated as a request to join it, and those members are notified.

### Claims

The claim block appears on listings whose org has no active members. Capstan handles the claim itself: the account, email verification, the claimant's role and work email, the listing agreement checkbox and admin approval. Until both verification and approval are done, the claimant cannot edit the listing or invite anyone.

### What approval does

Approving a new organization request publishes the listing, activates the membership and applies any approved proposed terms. Other addons act on the same approval, so the Events addon switches on that org's validated feeds.

## Dashboard sections

HELM adds two sections to the organization dashboard. Each holds the same fields as its wizard step, pre-filled, and can be opened in any order.

| Section | Contents | What needs approval |
| --- | --- | --- |
| Listing details | The listing details step: description, short description, photos, year founded, budget size, external calendar URL | Nothing. Changes go live when saved. |
| Categories | The categories step, with current choices ticked | Proposing a new term does. Moving between existing terms or removing terms does not. |

After proposing a term, a member can still add and remove existing terms. Each proposed term is listed under a "Pending approval" subheading beneath its taxonomy, with a cancel link for mistakes such as a misspelling.

These parts of the original dashboard now come from Capstan or the Events addon and behave as you specified:

| Original panel | Capstan section | Note |
| --- | --- | --- |
| Organization switcher | Sidebar dropdown | Shown when a person has more than one active org |
| Organization details (name, logo, website, phone, EIN, social media accounts) | Organization | Changes need no approval |
| Locations | Locations | Removing a location deletes it, but the calendar venue made from it stays so existing events keep their venue |
| Delegated Access | Members | Inviting needs approval before any account is created or changed. Removal is a request with a form. |
| Event Feeds and Events tabs | Provided by the Events addon | Shown when that addon is active. See the Events addon spec. |

## Working with the Events addon

Events are no longer part of HELM. The Events addon owns feeds, event records and the calendar plugin connection, and HELM adds three things when that addon is active.

| HELM adds | What it does |
| --- | --- |
| Upcoming events block | Lists an org's events on its listing page |
| Event to listing link block | Placed in event templates. It links an event to the listing of the org that owns it. |
| Feeds panel on the listing editor | Shows the Events addon's feeds panel for the listing's org, so admins can manage feeds without leaving the listing |

- HELM reads events through the Events addon's service and never from the calendar plugin directly.
- Without the Events addon these three are absent, and the external events calendar field still links to an org's own calendar.
- The duplicate check offers to merge event feeds only when the Events addon is active.

## Styles

HELM follows the style rules in the Capstan spec (decision 26).

- **Public blocks.** Each of HELM's public blocks declares block supports for color, typography and spacing, so the Site Editor's Styles panel restyles it without code. The inner parts of a block take the frontend tokens, under the `helm-` prefix.
- **Dashboard sections and the wizard step** use the frontend rules: Sass source, CSS custom properties, and block, element and modifier class names.
- **Admin.** The listing metaboxes are drawn by CMB2 and styled through Mood Ring's CMB2 adapter, in Capstan's Violet scheme. HELM's settings screens are drawn with Mood Ring's helpers.

## Working with Backplane

When the Backplane plugin is active, HELM registers the set `helm/directory` with it, under the rules in the Capstan spec's Analytics section (decision 25). Without Backplane none of this loads.

- **Page context.** On a single listing HELM adds `claimed`, `directory` (the directory's slug) and, with the Events addon active, `has_events`. Backplane's own page context can already send a listing's terms, once HELM's taxonomies are selected in Backplane's settings, so HELM does not repeat them.
- **Contact links.** Backplane's built-in `contact_click` covers the email and phone links on a listing. It sends only the domain of an email address.

| Event | Sent when | It carries |
| --- | --- | --- |
| `org_website_click` | A visitor follows a listing's website link | Whether it was on the listing or on a card in the archive |
| `claim_start` | A visitor follows the Claim this organization link |  |
| `add_org_click` | A visitor follows the Add my organization callout |  |
| `external_calendar_click` | A visitor follows the external calendar link |  |
| `directory_filter` | A filter is changed in the archive | The filter, the option chosen, and whether anything was found |
| `search` | The archive's search box is used | Whether anything was found. The search term is sent only when a site switches that on |

- **Filters and search.** The archive re-renders without loading a page, so these two would otherwise be invisible. The filter block's own script sends them through Capstan's `track()`, because Backplane's listener cannot read a field's value.
- **Switches.** The set's fields turn each group of events on or off. Sending search terms is its own switch and is off by default, because a search for a name can be personal data.
- **Wizard steps.** HELM's two steps are reported by Capstan as `org_wizard_step`, with no code in HELM.

## Admin

Site admins manage listings like any other post, and nothing they change needs approval.

### Listing editor

- A listing is created through the normal Add New flow and edited in the classic editor with CMB2 metaboxes.
- An Organization metabox picks an existing org or creates a new one. A listing cannot be saved without an org. In single-org mode the metabox is hidden and the primary org is used.
- A locations metabox edits the org's locations. With US Census or Mapbox permanent geocoding selected, coordinates are geocoded after save and can be adjusted by hand, using the CMB2 Mapbox field if it is available. In session mode the metabox shows no coordinates.
- With the Events addon active, its feeds panel for the listing's org appears on this screen.
- A social media accounts metabox shows the org's accounts as a CMB2 repeatable group. It reads and saves through Capstan's org service, with the same rules as the frontend.

### Listings list

Each row gains two actions next to the built-in ones. "Add member" opens Capstan's quick screen for adding a member to the listing's org. "Manage members" opens that org's member list.

### Bulk import

An admin can load many organizations at once from a CSV file, to fill a directory before it opens (decision 19).

- **What it creates.** One row creates an org, its listing and one location. Further rows with the same org name and website add locations to it. Imported orgs are active and unclaimed, so their listings show the claim link.
- **Columns.** The org's name, website, phone, EIN and contact email, the listing's description, short description, year founded and categories, and each location's address and hours note. A template file can be downloaded.
- **Preview.** The file is checked first and nothing is written. The preview lists rows with errors and rows that match an existing listing under the duplicate check's rules, and the admin chooses to skip or update each match.
- **Run.** The import runs in the background through Action Scheduler and shows its progress. The admin chooses whether the new listings are published or left as drafts. Categories that do not exist are listed for the admin to create or map, and are never created silently.
- **Geocoding.** On a site that stores coordinates, the new locations are geocoded after the import. The US Census option uses its batch service.
- **Record.** Each import is written to the audit log with the admin, the file name and the counts.

### Settings tabs

| Tab | Contents |
| --- | --- |
| Taxonomies | Enable or disable each default taxonomy, define custom ones, import default terms |
| Directory | The duplicate check threshold, a name similarity from 0 to 100 that is 85 by default |

### Install wizard steps

HELM adds these to Capstan's wizard:

1. **Taxonomies.** Choose which defaults to enable, add custom ones, and import default terms.
2. **Documents.** Write the listing eligibility criteria and the listing agreement. Submissions stay closed until both are published.

### What HELM registers with Capstan

| Kind | Items |
| --- | --- |
| Request types | Proposed term, duplicate merge, listing report. Listing content also travels inside Capstan's new organization request. |
| Notification types and email templates | Decision on a proposed term, merge or join request on your org |
| Documents | Listing eligibility criteria, listing agreement |
| Capabilities and roles | `helm.listing.edit` and `helm.terms.propose`, with a Listing editor role that holds both. Capstan's Org manager role holds them too. |
| Consent services | Mapbox, and any embedded third-party content |
| Activity types | Listing submitted and term proposed, each recorded against the person and the org. See Activity in the Capstan spec. |

## API

HELM adds its resources under `helm/v1`, following Capstan's contract rules, and the dashboard uses them. Branded mobile apps use the same routes on the external system.

| Resource | Without sign-in | As an org member |
| --- | --- | --- |
| Listings | List with filters, a search term and a count per filter option, read one, report a problem | Update their org's listing |
| Taxonomies and terms | Read | Propose a term, cancel a proposal |

- Clients find these routes through Capstan's discovery route.
- Events and event feeds are served by the Events addon.
- Branded mobile apps for customers of the hosted system use these routes on the external system.
- A listing is addressed by its own UUID and names its directory. The org resource never includes "its listing" as a single property, because an org may later have a listing in more than one directory.

## Remote mode

In remote mode the external system is the source of truth for listings, and WordPress keeps synced copies so that templates, blocks and SEO plugins keep working.

| Area | Local mode | Remote mode |
| --- | --- | --- |
| Listings | `helm_listing` posts are the source | The external system is the source, and the posts are synced copies |
| Listing edits | Saved to the post through HELM's services | Sent to the external system, which syncs the copy back |
| Taxonomies | WordPress terms | Held externally with stable IDs and mirrored as WordPress terms |
| Filtering | HELM's listing index | The external system answers the same filter route |
| Duplicate check | Compared against the listing index | Compared externally |
| Directories | One per site | Several per customer. Each site shows its own directory, an org can be listed in more than one, and taxonomies belong to a directory. |

HELM's services are the only code that knows which mode is active. Blocks, dashboard sections and admin screens do not.

## Decisions to confirm

Each row is a fork the new structure opened in HELM. "Applied" says whether this draft already follows my default. Decisions about accounts, members, permissions and locations are in the Capstan spec, and decisions about events are in the Events addon spec. The numbers are unchanged from the first draft.

On 28 November 2026 you accepted every default in this table that was still unconfirmed. Where a row added that day says a detail is mine, that detail has not been confirmed separately.

| # | Decision | My default | Applied | Why |
| --- | --- | --- | --- | --- |
| 1 | Post type name | Rename `helm_entity` to `helm_listing` | Yes | The org now lives in Capstan, so this post is the listing and not the entity. |
| 2 | Where events live | In the separate Events addon | Yes, at your request | A single org can then use events with no directory. See decision 1 in the Events addon spec. |
| 3 | Event records | Moved to the Events addon spec | Moved | Now decision 2 there |
| 4 | Recurring events | Moved to the Events addon spec | Moved | Now decision 3 there |
| 5 | Events that vanish at the source | Moved to the Events addon spec | Moved | Now decision 4 there |
| 6 | Description in the wizard | Add description and short description to the listing details step | Yes | Your Organization Details panel did not include them, so a listing could be approved with no description. |
| 7 | Duplicate match on an org with members | Treat it as a request to join, and notify the current members | Yes | Otherwise a merge could change a listing its current members maintain. |
| 8 | Filtering | An index table and one REST route that returns results with counts | Yes | Hiding empty options needs counts, and post meta queries slow down as a directory grows. |
| 9 | Single-field display | Keep one custom block per field as you specified. The alternative is a block bindings source that feeds core blocks. | No change | Bindings would mean fewer blocks to maintain, but less control over markup. |
| 10 | Listings per org | One listing per org in each directory. v1 has one directory per site. | Yes | It matches the original model. The directory was added so that one hosted instance can serve several. |
| 11 | Source API access | Moved to the Events addon spec | Moved | Now decision 9 there |
| 12 | A Capstan events calendar | Moved to the Events addon spec | Moved | Now decision 10 there |
| 13 | HELM in single-org mode | Let it run with one listing, and switch off submissions, claims and archive filters | Yes | A single org may still want a public profile page. Refusing to activate in that mode is the simple alternative. |
| 14 | An "open now" filter | Not in v1. Capstan's structured hours make it possible later. | Yes. You confirmed this. | It needs a time-aware query across every location's opening periods, and its results cannot be cached like the other filters. If it is built later, the browser sends the current half-hour slot of the week, so each slot's results can be cached, and then does the exact check itself from the hours in the response. |
| 15 | A map of the whole directory | Not in v1. When it is built, it appears only on sites that store coordinates, through US Census or Mapbox permanent geocoding. | Yes. It is not built. | The first draft had only the map on each listing. A map of every listing needs stored coordinates, because geocoding every pin in the browser on each visit is slow and costs more than permanent geocoding. |
| 16 | Where social media accounts are stored | On the org, in Capstan | Yes. You confirmed this. | Any addon, an email layout or a site without a directory can use them. An earlier draft of this field kept them on the listing. |
| 17 | Directory identifier | Every listing and index row carries one from v1. In local mode it is always the site's single directory and is never shown. | Yes. You confirmed this. | Several sites on one hosted instance can then each have a directory, a directory can list orgs that are nobody's sub-orgs, and one org can appear in more than one. It costs one unused field now. |
| 18 | Name search and default order | A search box over org name and short description, served from the listing index. Results are alphabetical by name. | Yes. You confirmed this. | A visitor who knew an org's name could not look it up, and the order of results was undefined. |
| 19 | Bulk import | A CSV import in wp-admin for orgs, listings and locations, with a preview, the duplicate check and bulk geocoding. | Yes. You confirmed this. The column list and the preview step are my defaults. | The spec expects admins to pre-fill a directory, and the only way was one org at a time. |
| 20 | Reporting a listing | A "Report a problem" link on each listing that files a report for site admins. | Yes. You confirmed this. The reasons and the optional reply address are my defaults. | Edits publish without review and listings go stale. |
| 21 | Contact email on listings | Shown from the org's contact email in Capstan, only when the org switches it on. | Yes. You confirmed this. | The field lives on the org so that the claim notice has somewhere to go. See decision 51 in the Capstan spec. |
| 22 | Budget size | Five bands of yearly budget that the slider steps through: under $50,000, $50,000 to $250,000, $250,000 to $1 million, $1 million to $5 million, and over $5 million. | Yes. You confirmed this on 29 November 2026. | The original had a slider and the index had a budget band, and neither was defined. A band is also easier for an org to give than an exact figure. |
| 23 | How the duplicate check scores | A match is a shared website domain, phone number or EIN, or a name at least as similar as the threshold together with a location in the same city. The threshold is 85 out of 100 by default. The submitter is not told which fields matched. | Yes. You confirmed this on 29 November 2026. Not saying which fields matched is my addition. | WordPress and the hosted system must score alike, so the rule has to be written down. Naming the matched fields would confirm an org's EIN to anyone who guessed it. |
| 24 | Photo descriptions | Each photo has an optional description, used as its text alternative. "Photo from" and the org's name are used when it is empty. | Yes. You confirmed this on 29 November 2026. | WCAG 2.2 AA needs a text alternative for each image, and the spec had no field for one. |
| 25 | Analytics through Backplane | HELM registers its own set with Backplane: page context on a listing, click events for the website, claim, callout and calendar links, and filter and search events from the archive. Search terms are sent only when a site switches that on. | Yes. You approved this on 3 December 2026. The event names are my additions. The filter and search events say whether anything was found and give no count, because the listings route returns no total. | A directory's operator needs to know whether visitors reach the organizations and which filters they use. See decision 62 in the Capstan spec. |
| 26 | Styles | Public blocks declare block supports. Their inner parts and the dashboard sections follow Capstan's frontend style rules. Metaboxes and settings screens are styled through Mood Ring. | Yes. You approved block supports on 4 December 2026 and Mood Ring on 5 December 2026. | The Site Editor then restyles the directory without an addon. See decisions 63 and 64 in the Capstan spec. |

## Changes from the original spec

Every requirement in your original document is in one of the three specs. This table lists what moved and what I altered, so you can check nothing was lost.

### Moved to Capstan

| In the original | Now in the Capstan spec |
| --- | --- |
| Frontend signup, login, password reset, account management | Accounts and sign-in |
| Delegated users, the Delegated Access tab, Add and Manage delegated user | Organizations and membership. "Delegated users" are now called members. |
| Organization name, logo, logo background, website, phone, EIN | Fields on the org, edited in the Organization section |
| Locations panel and location fields | Locations, owned by the org |
| "Awaiting approval" screen, Notifications and Pending Actions | Approvals, and Notifications and mail |
| Where a person lands after login | Dashboard and onboarding |
| The onboarding screens and the confirmation screen | The Add my organization wizard, with HELM's steps slotted in |
| Designated pages, including site terms and privacy policy | Admin screens. The Directory Item Submission page is now the Add my organization page. |
| Captcha, Complianz, WCAG, the Mapbox token, the mobile app endpoint | Cross-cutting requirements, and Public API and mobile apps |
| Plugin installation | A first outline of the install wizard, with HELM's steps listed under Admin here |

### Moved to the Events addon

| In the original | Now in the Events addon spec |
| --- | --- |
| The events aggregation module, its sources and redirect rules | Sources and API keys |
| Global and per-org API key options | Sources and API keys |
| Feeds, pull frequency, manual sync limits and pausing | Feeds |
| Local edits taking priority over syncs | How a sync works |
| Events Calendar organizers and venues, and switching calendar plugins | Calendar plugin integration |
| The Event Feeds and Events dashboard tabs, and the event feeds onboarding panel | Dashboard, wizard and admin |
| The Events and Event Feeds admin options | Dashboard, wizard and admin |

### Altered

| Change | Reason |
| --- | --- |
| `helm_entity` became `helm_listing` | Decision 1 |
| Event feeds belong to the org, not the directory item | Your note that everything lives under an org |
| API keys are write-only, where the original showed them to other delegated users | Capstan decision 5 |
| An existing user's role is left alone, where the original added the plugin role | Membership alone grants access under the single permission check |
| WCAG 2.2 AA, where the original said 2.1 AA | Capstan decision 9 |
| The Categories dashboard panel now refers to the categories step | The original pointed at the Organization Details panel, which looked like a slip |
| Locations are Capstan records, where the original suggested helm\_location posts | Capstan decision 2. The listing index covers the map queries those posts were for. |
| Events became a separate addon, where the first draft kept them as a module inside HELM | Your feedback: a single org should be able to pull and create events without the directory. |
| Members hold roles through Capstan's permission model, where the first draft had one member role | Capstan decision 4. New members still get everything by default. |
| Hours of operation are structured opening periods plus a note, where the original had one text field | Capstan decision 13. It gives consistent display and an open or closed label on listings. |

### Added

| Addition | Reason |
| --- | --- |
| Description and short description in the wizard | Decision 6 |
| A landing screen for accounts with no org and no requests | The original's three cases did not cover it |
| Event records and the calendar adapter, now in the Events addon spec | Events addon decision 2 |
| Listing index | Decision 8 |
| Acceptance points for the six documents | Your approval of the terms and versioning design |
| Social media accounts, stored on the org in Capstan and shown on listings | Your request on 23 November |
| A directory identifier on listings | HELM decision 17 |
| Name search and a default order on the archive | HELM decision 18 |
| Bulk import from a CSV file | HELM decision 19 |
| Reporting a problem with a listing | HELM decision 20 |
