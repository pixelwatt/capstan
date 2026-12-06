# Events Addon Spec

> **Snapshot.** This is a copy of the living document [Events Addon Spec](https://claude.ai/artifact/UJTuPamposVEmKPJ4Fsftw) at revision 35, taken on 5 December 2026. The living document is the original. Never edit this file: when a spec changes, the copy is replaced as a whole (see docs/README.md).

Nov 22, 2026 · @Rob

The Events addon pulls each organization's events from outside sources, keeps one neutral record of every event, and writes those events into the site's calendar plugin. It depends only on Capstan, so a single organization can run it without the HELM directory.

## Scope

This addon owns event feeds, event records and the connection to the calendar plugin. It was the Events module inside HELM, and it is now separate so that events work on a site with no directory.

| This addon owns                                                  | It uses from Capstan                       |
|------------------------------------------------------------------|--------------------------------------------|
| Event feeds and their schedules                                  | Organizations and locations                |
| Event records, the neutral copy of every event                   | The permission check, roles and bindings   |
| The calendar adapter that writes events into the calendar plugin | Credentials, for API keys                  |
| The event content wrapper                                        | Approval queue, for feeds added by members |
| Event feeds and Events dashboard sections                        | Dashboard shell and onboarding wizard      |
| Its email templates and notification types                       | Notifications and the mail layer           |

- It requires Capstan and nothing else. HELM and the planned Participation addon are optional neighbors.

- **With HELM active:** a listing shows its org's upcoming events, an event can link back to its org's listing, and feeds can be managed from the listing's edit screen.

- **With Participation active (planned):** registrations and check-ins attach to this addon's event records by UUID. Nothing in Participation depends on which calendar plugin is installed.

- **Multi-org mode:** every feed and event belongs to one org, chosen when it is created.

- **Single-org mode:** every feed and event belongs to the primary org. Org pickers are hidden and the calendar organizer is always the primary org.

- The addon is named Capstan Events (decision 11). Its plugin slug is `capstan-events`, its PHP namespace is `Capstan\Events`, and its REST namespace is `capstan-events/v1`, which avoids clashing with other plugins that use a bare `events` namespace.

- Every rule in Capstan's Architecture rules and Cross-cutting requirements applies here.

- On multisite, the addon follows the rules in the Capstan spec. Its tables use the site's own prefix, and feeds and syncs run separately for each site.

## Sources and API keys

Five sources are in v1, and each one has a fixed rule for whether its event pages redirect to the source. Facebook is planned for the hosted system (see Source access).

| Source                                      | Event page on this site redirects to the source |
|---------------------------------------------|-------------------------------------------------|
| Eventbrite                                  | Yes                                             |
| Meetup                                      | Yes                                             |
| Google Calendar                             | No                                              |
| iCal and ICS feeds                          | No                                              |
| WordPress sites running The Events Calendar | Chosen per feed by the member or an admin       |

- An event post is created for every pulled event, whatever the source. The redirect rule applies whichever calendar plugin receives it.

- Admins can disable any source, and a disabled source is no longer offered when adding a feed.

### Source access

How each source is reached, checked against its developer documentation and terms on 28 November 2026 (decision 9).

| Source                                      | How events are pulled                                      | Key                                                |
|---------------------------------------------|------------------------------------------------------------|----------------------------------------------------|
| Eventbrite                                  | Its API, which lists events for one organization at a time | The org's own private token, always                |
| Meetup                                      | The group's public calendar feed, through the iCal adapter | None                                               |
| Google Calendar                             | Its API, for public calendars only                         | A Google API key. The site-wide key is the default |
| iCal and ICS feeds                          | A plain fetch of the feed address                          | None                                               |
| WordPress sites running The Events Calendar | That site's public REST API (`tribe/events/v1`)            | None                                               |

- **Eventbrite consent.** Adding an Eventbrite feed asks the org to agree that this site may pull, display and store its events, past events included. Eventbrite's API terms require express consent from each user, and allow past events to be stored only with that user's permission.

- **Eventbrite links.** Wherever a pulled Eventbrite event is listed, its title links straight to the Eventbrite page, with no `nofollow` attribute (decision 12).

- **Eventbrite removal.** When an org removes its Eventbrite feed or withdraws consent, every event pulled through that feed is deleted.

- **Eventbrite pace.** The terms allow 1,000 calls an hour per token, which scheduled pulls stay well under.

- **Meetup.** The org pastes its group's calendar feed link. Meetup's API is open only to Meetup Pro subscribers with an approved client, so v1 has no Meetup API adapter. What the feed carries (how many events, how much of the description, images) is to be tested against a real group before build.

- **Google Calendar.** Private calendars need OAuth and Google's app verification, and are not in v1 (decision 14).

- **The Events Calendar.** The adapter reads the long-standing `tribe/events/v1` API. The endpoints added in version 6.15.0 are marked experimental. Where a site has switched its REST API off, the org can add that site's iCal export as a feed.

- **Facebook.** Not a source in v1 (decision 13). Reading a Page's events needs a Meta app that has passed App Review, authorized by a person who administers the Page, and an open-source plugin cannot ship an app's secret. It is planned for the hosted system, which can hold one reviewed app for all its customers. Until then, an org whose events are only on Facebook can use HELM's external calendar link. Meta's own reference page for Page events could not be read during this check, so confirm the requirement before any Facebook work starts.

### API keys

For each source that needs a key, the admin picks one of three modes:

| Mode             | Behavior                                                          |
|------------------|-------------------------------------------------------------------|
| Global key       | One site-wide key is used for every feed from that source         |
| Org key required | Each org must supply its own key for each feed                    |
| Org key optional | An org may supply its own key, and the global key is the fallback |

- A source whose API only issues keys to the organization that owns the events always requires an org key, and offers no global option.

- In v1 the choice of mode applies only to Google Calendar. Eventbrite always requires the org's key, and the other sources need none.

- Keys are held in Capstan's credential service, which is write-only. The key-handling notice appears at every key field.

## Feeds

A feed is one connection between an org and one outside calendar, and it belongs to the org.

- A feed can be configured in the org's dashboard, on the org's admin screen, and in bulk under Settings. With HELM active it also appears on the listing's edit screen.

- A feed must pass a connection test before it is saved. Tests are rate limited, because some APIs charge for use.

- A feed added by a member stays inactive until an admin approves it. A feed added by an admin is active at once.

- **Schedule.** Each source has a setting for how many pulls run per day, with a global default.

- **Manual sync.** Admins can sync one feed or all feeds as often as they like. Members get about two manual syncs a day per feed. The limit is lifted for feeds that use the org's own key.

- **Pausing.** Members and admins can both pause a feed. A member cannot resume a feed that an admin paused, and has to request it. The request shows the admin that the feed was admin-paused, along with any notes left at the time.

- A feed that keeps failing is marked as failing, and the org's members and the admins are notified.

- Each feed defaults to its org's organizer in the calendar plugin. Only admins can change that default.

## How a sync works

Every event, pulled or created by hand, is stored first as an event record, and the calendar plugin receives a copy.

1.  **Pull.** A scheduled job fetches the feed's events from the source.

2.  **Normalize.** Each event becomes an event record with a UUID, its org, its feed, the source's event ID, title, description, start, end, time zone, whether it lasts all day, location, link, image and status.

3.  **Merge.** The record keeps the source's values and local edits separately. A field edited on this site, by an admin or a member, is marked as overridden and later syncs never overwrite it.

4.  **Publish.** The calendar adapter creates or updates the matching event in the calendar plugin.

- Sync is keyed on feed plus source event ID, so running it twice never creates duplicates.

- Jobs run through Action Scheduler and are spread out so feeds do not all pull at once. Failures retry with increasing delays.

- Events created from the dashboard or wp-admin are event records too, with no feed. They follow the same publish step.

- The event record is what the API, mobile apps and other addons read. That keeps event data in one shape whichever calendar plugin is installed.

### Recurring events

- **Expansion.** A repeating series at the source becomes single event records, one for each occurrence (decision 3). The calendar plugin then needs no support for recurring events.

- **Window.** Occurrences are created up to six months ahead. The window is a site setting of 3, 6 or 12 months, and each sync adds the occurrences that have come into range. One-off events are pulled whatever their date.

- **Series record.** The addon keeps a record of each series: its ID at the source, its rule as received and its time zone. Every occurrence belongs to exactly one series record and cannot exist without it.

- **Occurrence identity.** An occurrence is keyed on the feed, the series and its slot, which is the date and time the series rule gives it, in the series' own time zone. A single occurrence that the source moves keeps its slot, so it is updated and not duplicated. Where a source lists each occurrence with its own ID, that ID is the key.

- **Reconciling on every sync.** Each successful pull works out the full set of occurrences the series should have from now to the end of the window, and compares it with what exists. Occurrences in both are updated, missing ones are created, and any future occurrence that is no longer in the set is removed in the same pass. Nothing depends on spotting what changed, so nothing is left behind.

- **When the rule changes.** A new time, weekday, interval or end date changes the set. An old and a new occurrence on the same calendar date are treated as the same event and updated in place, which keeps the page address and any local edits. The remaining old occurrences are unpublished at once and the new ones are created. The two-pull wait for removed events does not apply, because the series itself is present in the pull.

- **When a series is split.** Editing "this and following events" at the source ends the old series and starts a new one. Occurrences with the same title on the same dates in the same feed move to the new series and keep their page address.

- **When a series is removed.** All of its future occurrences are removed together, never only some of them, once two successful pulls in a row leave the series out. Past occurrences stay as history.

- **Single occurrences.** One that the source cancels is shown as cancelled. One that the source excludes from the series is removed.

- **Local edits.** An edit made on this site to one occurrence overrides only that occurrence, and lasts while its slot exists. If a change at the source removes that occurrence, it is unpublished like the rest, the org is told in its dashboard, and the record is kept for 30 days.

- **Calendar plugin.** Each calendar event the adapter creates stores the ID of its event record. A daily check removes any calendar event whose record is gone and restores any that is missing. An admin can run the same check from Tools.

- **Tests.** The test suite replays recorded feeds for each case: a changed time, weekday, interval and end date, a split series, a removed series, a moved and a cancelled occurrence, a clock change, and a pull that fails part-way.

### Events cancelled or removed at the source

- An event the source marks as cancelled stays published and is shown as cancelled (decision 4).

- An event that disappears from the source is unpublished and its record is kept for 30 days. If it reappears in that time, it is published again with its local edits. After 30 days the record and the calendar event are deleted.

- A failed pull is never treated as removal. Events count as gone only when two successful pulls in a row leave them out.

- A past event is never unpublished for dropping out of a feed, because many sources list only upcoming events.

- Removing an Eventbrite feed deletes its events at once, as Eventbrite's terms require (see Source access).

### Event images

- When a source provides an image for an event, the sync copies it into the media library and sets it as the event's image (decision 15). An image is never shown straight from the source's servers.

- The copy follows Capstan's rules for uploaded images: type and size checks, embedded details stripped, and the longest side scaled down to 2,560 pixels.

- The image is fetched again only when the source reports a change. A member can replace or remove it, and that edit then wins over later syncs.

- When an event record is deleted, its copied image is deleted with it.

- The listing agreement covers the org's right to have its event images shown on this site.

- An event image's text alternative is the event's title (Capstan decision 60).

### The same event from two sources

- After each sync the addon looks for likely duplicates within one org: two event records from different feeds with the same start time and similar titles (decision 16).

- Likely duplicates are flagged in the org's dashboard and on the admin's feed screens. Nothing is hidden or merged automatically.

- The org chooses which record to keep. The other is hidden and stays hidden on later syncs, and the choice can be undone.

- A member can also mark two flagged events as different, and they are not flagged again.

## Calendar plugin integration

One calendar plugin receives events at a time, through an adapter. The Events Calendar is the only adapter at launch, and the addon is built on the assumption that more will follow.

- **Organizers.** An organizer is created in the calendar plugin for each org with events and kept in sync with the org. The addon never deletes it.

- **Venues.** Each of the org's locations becomes a venue and is kept in sync. The addon never deletes a venue, including when its location is removed, so existing events keep it.

- **Redirects.** Event pages redirect to the source according to the table under Sources.

- If the calendar plugin is deactivated, or the setting is changed to None, every feed pauses automatically. Feeds cannot be resumed until the plugin is active again or the setting is restored.

- The calendar plugin setting locks once it is set. Switching plugins is done from a Tools utility that rebuilds events, organizers and venues under the new plugin in batches.

- The admin screens show a notice when no calendar plugin is configured, saying one must be set up first.

## Event content wrapper

A site can wrap each event's content in its own block layout. Events Calendar templates vary widely, and some sites keep the whole event page layout in the post content, so the addon builds that content from a template.

### Where the wrapper comes from

The addon uses the first of these it finds:

1.  The wrapper saved under Settings, Events.

2.  `capstan-templates/single-event.html` in the child theme, then in the parent theme.

3.  No wrapper, which saves the description alone.

### The placeholder

The wrapper is full block markup with one placeholder marking where the event's description goes. Your example was `<capstan.eventContent />`. This draft uses a block comment instead, `<!-- wp:capstan/event-content /-->`, because the block editor and WordPress's HTML filter can alter or strip an unknown tag, and a block comment survives both (decision 6).

``` html
<!-- wp:group {"layout":{"type":"constrained"}} -->
<div class="wp-block-group">
  <!-- wp:heading -->
  <h2 class="wp-block-heading">About this event</h2>
  <!-- /wp:heading -->

  <!-- wp:capstan/event-content /-->
</div>
<!-- /wp:group -->
```

### How it is applied

- When an event is first published, the adapter filters the source description through WordPress's HTML filter and converts it to blocks.

- It then fills the placeholder with those blocks, as the same block in its open form, and saves the whole result as the event's post content.

- Later syncs replace only what is inside that block. The rest of the post, including edits made around it, is left alone.

- If someone edits inside that block, the description counts as overridden, and syncs stop replacing it.

- The wrapper also applies to events created from the dashboard (decision 7).

- Changing the wrapper affects events published afterwards. A Tools action re-applies the current wrapper to existing events and skips any whose layout was edited by hand (decision 8).

- There is one wrapper per site. A filter lets code choose a different one by feed or source.

The wrapper is written by an admin or shipped in the theme, so it is trusted. The imported description comes from a third party and is always filtered before it is saved.

## Dashboard, wizard and admin

Members manage their org's feeds and events from the frontend dashboard, and admins have the same controls in wp-admin with no approval step.

### Dashboard sections

| Section     | Contents                                                                                   | What needs approval                                                                                        |
|-------------|--------------------------------------------------------------------------------------------|------------------------------------------------------------------------------------------------------------|
| Event feeds | The org's feeds, with add, edit, test, pause, resume, remove and manual sync               | Adding a feed, and resuming a feed an admin paused. Removing, pausing, and resuming your own pause do not. |
| Events      | Add, edit, cancel and remove single events for the org, and edit events pulled from a feed | Nothing                                                                                                    |

- The Events section is a frontend editor for the selected calendar plugin. The plugin's admin screens for events and venues are rebuilt for the frontend.

- The Events section appears only when a calendar plugin is selected.

- Edits to a pulled event survive later syncs, as described under How a sync works.

### Onboarding wizard step

In multi-org mode the addon adds an Event feeds step to Capstan's Add my organization wizard.

- It asks a required yes or no question: "Do you have an existing events calendar that you would like to sync with our community calendar?", with the compatible sources listed.

- Yes shows a repeatable group: the service, chosen from the enabled sources, then the fields that service needs.

- Each feed must pass Test connection before it can be added. A passing test validates the feed without enabling it.

- A key typed here, such as an Eventbrite token, is held by Capstan against the draft request. It moves to the org when the org is approved, and it is deleted if the request is cancelled or rejected (Capstan decision 59).

- Feeds switch on, and make their first pull, when the org is approved.

### Admin

| Screen                | Contents                                                                                                                                   |
|-----------------------|--------------------------------------------------------------------------------------------------------------------------------------------|
| Settings, Events      | The calendar plugin, pull frequency per source with a global default, sources on or off, and the event content wrapper                     |
| Settings, Event feeds | Every feed on the site, with bulk editing, pause and sync. Global API keys for each source that supports them, and each source's key mode. |
| Org admin screen      | A feeds panel for that org: add, edit, sync one feed now, pause or resume                                                                  |
| Tools                 | Switch calendar plugin, and re-apply the wrapper to existing events                                                                        |

### Install wizard steps

1.  **Calendar plugin.** Choose the plugin that receives events.

2.  **Sources.** Enable sources, enter global keys and set each source's key mode.

3.  **Wrapper.** Optionally paste a wrapper, or confirm the one found in the theme.

### What the addon registers with Capstan

| Kind                                   | Items                                                                                                                                                                   |
|----------------------------------------|-------------------------------------------------------------------------------------------------------------------------------------------------------------------------|
| Request types                          | New event feed, resume an admin-paused feed                                                                                                                             |
| Notification types and email templates | Feed failing, feed paused by an admin, resume requested, decision on a feed request                                                                                     |
| Capabilities and roles                 | See Permissions                                                                                                                                                         |
| Credential slots                       | One per source that needs a key, at site and org scope                                                                                                                  |
| Dashboard sections and wizard step     | As above                                                                                                                                                                |
| Activity types                         | Event created and event cancelled, each recorded against the member who did it. RSVPs and attendance come from Capstan Participation. See Activity in the Capstan spec. |

## Permissions

The addon registers capabilities and roles with Capstan and contains no access logic of its own. Capstan's permission model decides every request.

| Capability           | Allows                                                                 |
|----------------------|------------------------------------------------------------------------|
| `events.event.edit`  | Create, edit, cancel and remove the org's events                       |
| `events.feed.manage` | Add, edit, test, pause, resume and remove feeds, and run a manual sync |
| `events.feed.key`    | Set, replace or remove the API key on a feed                           |

| Built-in role                | Holds                                  |
|------------------------------|----------------------------------------|
| Events editor                | `events.event.edit`                    |
| Feed manager                 | All three capabilities                 |
| Org manager (Capstan's role) | All three, by this addon's declaration |

- A binding can be scoped to one event. That is how a person can be allowed to edit a single event without access to the org's others.

- Participation (planned) will add its own capabilities on the same events, such as coordinating an event and checking participants in. Those attach to an event's UUID in the same way.

- An admin pause is stored as a state on the feed. No member capability can change it.

## Styles

The addon follows the style rules in the Capstan spec (decision 19).

- **Dashboard sections and the wizard step** use the frontend rules: Sass source, CSS custom properties, and block, element and modifier class names under the `capstan-events-` prefix.

- **Public blocks.** Any block the addon renders declares block supports, as HELM's do.

- **Admin.** The settings screens, the feeds panel on an org's admin screen and the Tools actions are drawn with Mood Ring, in Capstan's Violet scheme.

## Working with Backplane

When the Backplane plugin is active, the addon registers the set `capstan_events/events` with it, under the rules in the Capstan spec's Analytics section (decision 18). The owner name is `capstan_events` because Backplane reserves `event`. Without Backplane none of this loads.

- **Page context.** On an event page that does not redirect, the addon adds the event's `source` and `status`. A page that redirects to its source never renders, so it sends nothing.

- **Event links.** `event_click` is sent when a visitor follows a link to an event, with the event's `source` and whether the link leaves the site. For an event that redirects, this click is the only signal there is.

- **Links in our own blocks.** In a block that this addon or HELM renders, the link carries a `data-capstan-source` attribute, and the event definition matches it.

- **Links in the calendar plugin's templates.** The calendar plugin prints these, so the calendar adapter marks them. For The Events Calendar, the adapter adds `data-capstan-source` to each view's title link through that plugin's `tribe_template_html:` filter for the view's title template. The same event definition then matches those links, and they carry the source.

- **Fallback.** A second definition matches any link whose address starts with the site's events base and has no `data-capstan-source`. It sends `event_click` with no source, so a click is still counted where a theme has replaced a template or a view is not covered. It cannot catch a link that goes straight to the source, as Eventbrite's do.

- **Themes.** A filter lets a theme add its own selector for event links, for a site whose templates print them differently.

- **If nothing matches.** The click goes unmeasured, and nothing else is affected.

- **To check before build.** The title template path of each view in the supported versions of The Events Calendar and Events Calendar Pro, and that the filter still runs when a theme overrides the template.

- **Tests.** For each view, the adapter's tests follow an event link and expect one `event_click` with the right source. They run on each supported version of the calendar plugin.

- **Feeds.** `feed_add` is sent through Capstan's `track()` when a feed is added in the wizard, with the source. From the dashboard it is sent only on a site that measures the dashboard.

## API

The addon serves events and feeds under its own REST namespace, following Capstan's contract rules. The dashboard and other addons read events from here, and branded mobile apps read the same routes on the external system.

| Resource    | Without sign-in                      | As an org member                                                                     |
|-------------|--------------------------------------|--------------------------------------------------------------------------------------|
| Events      | List by org and date range, read one | Create, edit, cancel and remove their org's events, and edit fields of pulled events |
| Event feeds | None                                 | List, add, test, pause, resume, request a resume, run a manual sync                  |

- Events are served from event records, not from the calendar plugin's own REST output. Every event carries its own UUID and its org's UUID.

- The shape is the same whichever calendar plugin is installed and whether the site is in local or remote mode. This is the plugin-neutral format a mobile app needs.

- Other addons read events through a PHP service that returns the same records. Participation will use it to attach registrations and check-ins to an event.

- The contract adds two routes. One lists the enabled sources with the fields each one needs, and the form for adding a feed is built from it. The other tests a feed's settings before the feed is saved. A series has no route of its own, and each event names its series (decision 17).

## Remote mode

In remote mode all event aggregation runs on the external system, and WordPress receives finished records to display. The load of many pull schedules on one site is what led to remote mode in the first place.

| Area                     | Local mode                                          | Remote mode                                                                   |
|--------------------------|-----------------------------------------------------|-------------------------------------------------------------------------------|
| Feeds and their keys     | The addon's tables and Capstan credentials          | Held externally only                                                          |
| Pull, normalize, merge   | Action Scheduler jobs on the site                   | Run externally                                                                |
| Event records            | The addon's table                                   | Held externally, with a synced copy for display                               |
| Event posts              | The calendar adapter writes them from event records | The same adapter, fed by records shipped from the external system             |
| Event content wrapper    | Applied by the adapter                              | Still applied by the adapter in WordPress, because the wrapper is site layout |
| Edits from the dashboard | Saved to the event record                           | Sent to the external system, which syncs the record back                      |

The calendar adapter and the wrapper are the two pieces that always run in WordPress.

## Decisions to confirm

Rows 2 to 4, 9 and 10 moved here from the HELM spec. "Applied" says whether this draft already follows my default.

On 28 November 2026 you accepted every default in this table that was still unconfirmed. Where a row added that day says a detail is mine, that detail has not been confirmed separately.

| \#  | Decision                                 | My default                                                                                                                                                                                                                                                                                | Applied                                                                                                                                                                                                                                                                            | Why                                                                                                                                                                        |
|-----|------------------------------------------|-------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------|------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------|----------------------------------------------------------------------------------------------------------------------------------------------------------------------------|
| 1   | Packaging                                | Its own addon, depending only on Capstan                                                                                                                                                                                                                                                  | Yes, at your request                                                                                                                                                                                                                                                               | A single org can pull and create events with no directory installed.                                                                                                       |
| 2   | Event records                            | Keep one neutral record per event and treat the calendar plugin as output                                                                                                                                                                                                                 | Yes                                                                                                                                                                                                                                                                                | Local edits winning over syncs, the neutral format for apps, Participation and remote mode all need it.                                                                    |
| 3   | Recurring events                         | Expand each series into single events inside a rolling window. The window is a site setting, six months by default. Every sync reconciles a series' future occurrences against its current rule, so none are left behind                                                                  | Yes. You confirmed this on 28 November 2026. You also confirmed the six-month window, and asked that a changed or removed series leaves no stragglers. The reconciliation rules are my design for that, and you confirmed the two-pull wait before a removed series is taken down. | As far as I know, the free version of The Events Calendar has no recurring events.                                                                                         |
| 4   | Events that vanish at the source         | Show an event the source marks cancelled as cancelled. Unpublish one that disappears, and keep its record for 30 days.                                                                                                                                                                    | Yes. You confirmed this on 28 November 2026. The rules for failed pulls and past events are mine.                                                                                                                                                                                  | Your spec does not say, and deleting outright would break links and lose local edits.                                                                                      |
| 5   | Which wrapper wins                       | The saved setting, then the child theme file, then the parent theme file, then none                                                                                                                                                                                                       | Yes                                                                                                                                                                                                                                                                                | A wrapper an admin saved is the most deliberate choice, and the theme file is a sensible default.                                                                          |
| 6   | Placeholder syntax                       | The block comment `<!-- wp:capstan/event-content /-->` in place of `<capstan.eventContent />`                                                                                                                                                                                             | Yes. This differs from your example. You accepted the change on 28 November 2026.                                                                                                                                                                                                  | The editor and the HTML filter can strip an unknown tag. The block also marks the region later syncs replace.                                                              |
| 7   | Wrapper on dashboard events              | Apply it to events created from the dashboard as well as pulled ones                                                                                                                                                                                                                      | Yes                                                                                                                                                                                                                                                                                | Otherwise the two kinds of event page look different on the same site.                                                                                                     |
| 8   | Existing events when the wrapper changes | Leave them alone unless an admin runs the Tools action                                                                                                                                                                                                                                    | Yes                                                                                                                                                                                                                                                                                | A silent rewrite of every event page is hard to undo.                                                                                                                      |
| 9   | Source API access                        | Eventbrite needs each org's own token. Meetup is pulled from the group's calendar feed with no key. Google Calendar reads public calendars with an API key. Facebook leaves v1 for the hosted system.                                                                                     | Yes. Researched on 28 November 2026, and you confirmed the changes.                                                                                                                                                                                                                | Meetup's API is only for Meetup Pro subscribers, and Facebook needs a reviewed Meta app that an open-source plugin cannot ship. Details are under Source access.           |
| 10  | A Capstan events calendar                | No action now                                                                                                                                                                                                                                                                             | Not applicable                                                                                                                                                                                                                                                                     | Event records keep the door open: a native calendar would be one more output beside The Events Calendar.                                                                   |
| 11  | Name                                     | Capstan Events                                                                                                                                                                                                                                                                            | Yes. You confirmed this.                                                                                                                                                                                                                                                           | Only Capstan and HELM carry their own names. Other addons are named for what they do, so the name needs no explanation.                                                    |
| 12  | Eventbrite's API terms                   | The org consents when it adds the feed, past events included. Listed titles link straight to Eventbrite with no nofollow attribute. Removing the feed deletes its events.                                                                                                                 | Yes. You confirmed this.                                                                                                                                                                                                                                                           | The terms require each user's express consent, a direct link that search engines can follow, and permission before past events are stored. Terms last updated 30 May 2025. |
| 13  | Facebook as a source                     | Not in v1. Planned for the hosted system, which can hold one reviewed Meta app for all its customers.                                                                                                                                                                                     | Yes. You confirmed this.                                                                                                                                                                                                                                                           | Reading a Page's events needs App Review and a Page admin's authorization. In the open-source plugin every site would need its own reviewed app.                           |
| 14  | Private Google calendars                 | Not in v1. Public calendars only, read with an API key.                                                                                                                                                                                                                                   | Yes. You confirmed this.                                                                                                                                                                                                                                                           | Private calendars need OAuth and Google's app verification.                                                                                                                |
| 15  | Event images                             | Copy a source's image into the media library at sync, under Capstan's rules for uploaded images.                                                                                                                                                                                          | Yes. You confirmed this.                                                                                                                                                                                                                                                           | Linking to the source's copy can break, and events without images look bare in a calendar.                                                                                 |
| 16  | The same event from two sources          | Flag likely duplicates within one org, by the same start time and a similar title, and let the org choose which to keep.                                                                                                                                                                  | Yes. You confirmed this.                                                                                                                                                                                                                                                           | An org that posts one event on two services would otherwise show it twice.                                                                                                 |
| 17  | Gaps found while writing the contract    | A route that lists the sources, a test for a feed that is not saved yet, an all-day flag on events, a series with no route of its own, and status fields on a feed: which key it uses, who gave consent and when, the last and next pull, the last error and the manual syncs left today. | Yes. You approved these on 29 November 2026.                                                                                                                                                                                                                                       | The form for adding a feed, the wizard and the mobile apps each needed something the routes did not give.                                                                  |
| 18  | Analytics through Backplane              | The addon registers its own set with Backplane: the source and status of an event page, a click event for links to events, and a flow event when a feed is added.                                                                                                                         | Yes. You approved this on 3 December 2026. You also chose how links in The Events Calendar's views are matched: an attribute added through its template filter, with a match on the address as the fallback. The event names are my additions.                                     | A redirecting event page sends no page view, so the click is the only measure of interest in it. See decision 62 in the Capstan spec.                                      |
| 19  | Styles                                   | Dashboard sections and blocks follow Capstan's frontend style rules. Admin screens are drawn with Mood Ring.                                                                                                                                                                              | Yes. You approved the frontend rules on 4 December 2026 and Mood Ring on 5 December 2026.                                                                                                                                                                                          | See decisions 63 and 64 in the Capstan spec.                                                                                                                               |
