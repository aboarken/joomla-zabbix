# Changelog

All notable changes to `com_zabbix` are documented in this file.
Versions follow the component manifest (`zabbix.xml`) and use [Semantic Versioning](https://semver.org/).

## [1.7.1] - 2026-12-26

Fifth audit: the whole component was reviewed again and, for the first time, run on a real
Joomla 6 site against a simulated Zabbix. See `docs/AUDIT.md` (fifth audit).

### Security
- **A link is held when its Zabbix user id answers with another user name.** Links were trusted
  by user id alone, so pointing Integration Settings at another Zabbix server (test to
  production, a rebuilt server) could show a Joomla user the data of whoever has that id there.
  Such a link is now *Suspended* until an administrator confirms it in User Mappings, and saving
  a changed Zabbix address says so. A Zabbix user that was renamed needs one Confirm as well.
- **System information** no longer counts a trigger that also uses a host the user may not read
  (only the number was affected; no names were shown).
- **An older version is refused over a newer one** (its code could not read the stored API
  token). The check is in the package being installed: it works for 1.7.1 and later packages.

### Fixed
- **Widget host groups include their subgroups**, as in Zabbix ("Linux" also means "Linux/Web"):
  Problems, Problems by severity, Host availability, Top hosts and Host navigator. Problems on
  hosts that are only in a subgroup were missing.
- **The Problems widget applies its *Problem* (name) and *Problem tags* filters.** They were
  ignored, so a dashboard narrowed by tag listed every problem the user may see.
- ***Exclude host groups*** is applied by all groups of a problem's hosts (also groups the user
  has no rights on), with subgroups.
- **Thresholds and gauge Min/Max with a suffix** are read as Zabbix reads them: "1G" is
  1 073 741 824 for items in B or Bps (it was 10^9), and time suffixes ("5m", "1h") are accepted
  (such a threshold was dropped).
- **Numbers at a unit boundary**: "1s" instead of "1000ms", "1 MW" instead of "1000 KW". Values
  too large for a date or a duration are shown as numbers, not as 1970 or 00:00:00.
- **Item value** widgets that are narrow no longer cut the value off: it is made smaller to fit.
- **Hosts page**: the *Not available* card counted hosts with mixed availability, but its link
  listed only unavailable ones. The card now counts what it lists.
- **Charts** over more than two days with the date format `Y-m-d` labelled the axis "-12-26".
- **Find Endpoints**: *Open in User Mappings* opened an empty form instead of the checked user.
- **Dark mode detection** looked at the page on every animated frame of a template that animates
  styles; now at most twice per half second.

## [1.7.0] - 2026-12-16

Fixes the items the earlier audits left open. See `docs/AUDIT.md` (fourth audit).

### Security
- **Mappings of deleted Joomla users are removed**, with the e-mail address they hold: when the
  component is updated, when User Mappings is opened (with a message), and now and then on portal
  pages. Each removal is written to the audit log (*mapping.remove*, "Joomla user deleted").
- **A changed encryption secret is named**: the stored API token now carries a key id of the
  secret it was encrypted with. Integration Settings says in red when the token was encrypted with
  another secret (or cannot be read at all), and the token status reads *Stored, but cannot be
  read*, instead of *Stored (encrypted)*. Tokens saved by older versions are still read.
- **Cache keys are compared exactly on MySQL** (binary collation; PostgreSQL already did).

### Changed
- **Live Zabbix answers are shared for 15 seconds**: when the widgets of a dashboard, or several
  users, ask Zabbix the same question at the same time, Zabbix is asked once. Each user still sees
  only what they may see. Charts are always read live; *Cache (minutes)* 0 turns the sharing off;
  Find Endpoints always asks Zabbix.
- **System information** with a denied host group sends Zabbix only the few hidden hosts (to
  subtract them) instead of every visible host. A trigger that also uses a hidden host is no longer
  counted, as in Zabbix.
- **Problem counts say when they are incomplete**: when the 2000 newest problems were read and
  there are more, *Problems by severity*, *Host navigator* and the Hosts page say *Counted from the
  2000 newest problems*.

### Development
- **PHPStan** (level 6) checks the code against Joomla 6.0.0 in CI: `composer run phpstan`. Its
  findings were type and documentation fixes (dead `getForm()` failure branches, docblocks that
  now say API data is unchecked); none changed behaviour.

## [1.6.1] - 2026-12-16

### Changed
- Development only (nothing changes in the installed component): the code follows PSR-12, as
  the [Joomla manual](https://manual.joomla.org/docs/get-started/codestyle/) recommends.
  `phpcs.xml.dist` holds the rules, `composer run phpcs` checks them and the GitHub workflow
  runs the check. Multi-line conditions were reformatted to match.

## [1.6.0] - 2026-12-07

### Added
- **Integration Settings → System → Dark mode**: *Follow the template* (default, as in 1.5.0),
  *Always light* or *Always dark*. A fixed mode is drawn at once (no change after the page has
  loaded), and the portal draws its own page behind the title, tabs and toolbar, so they stay
  readable on a template of the other mode.

## [1.5.0] - 2026-12-07

### Added
- **Dark mode for the portal pages** (Dashboard, Hosts, host page, the not-linked page). The
  portal follows the template: `data-bs-theme` / `data-color-scheme` on the page, or else the
  colour the template paints behind it, and changes with it when the template switches. Dark
  colours are those of Zabbix's dark theme (widget backgrounds, lines, gauge, clock and bar
  colours), lightened where text needs WCAG AA contrast. See *Dark mode* in the README.
- Light mode is unchanged (the same pixels on every page).

### Fixed
- **Gauge**: a *background colour* (arc empty colour) set in the widget was ignored; the default
  grey was always drawn.
- **Host availability boxes**: the *Total* box could not be read on a dark template.

## [1.4.1] - 2026-11-24

Second audit: a review of the 1.4.0 changes, the install and update lifecycle, and the database layer. See `docs/AUDIT.md`.

### Security
- **An automatic link to a Zabbix Super admin made by an older version is held.** 1.4.0 stopped new ones, but a link 1.3.x had made stayed active. It is now *Suspended* on that user's next visit until an administrator selects the user in User Mappings and clicks **Confirm**. Links an administrator made or confirmed are kept.
- **A suspended user's Zabbix identity** is no longer matched automatically to another Joomla user.
- **Rate limit of Test Connection and Find Endpoints**: each attempt is counted before Zabbix is called (requests sent at the same time could all pass before), and refused attempts are recorded in the audit log.

### Fixed (in 1.4.0's changes)
- **Host chart (host page)**: opening a second chart shortly before the first one's 30-second timeout showed *The data could not be loaded*.
- **Rematch** no longer removes a link an administrator made by hand to a Zabbix Super admin or to a Zabbix user linked elsewhere.
- **CA bundle given as a symbolic link**: it is stored as entered again (1.4.0 stored its target, which breaks rotated certificate mounts and could ask for the API token on every save).
- **Integration Settings** no longer asks for the API token when the Zabbix address is only written differently (host in capitals, the default port written out).
- **Users limited by problem tag filters** could get an empty or short problem list when few of the newest problems matched: the whole window of recent problems is read for them now.
- One API call fewer per problem list: the extra host check runs only for triggers that use several hosts.

### Changed
- **Item values that are a point in time** (unit *unixtime*) are shown in the portal's time zone (the setting, else the user's, else the site's), as Zabbix shows them in the user's; they were shown in UTC.
- **Right-to-left pages**: the drop-down arrow and the coloured edge of the cards follow the reading direction.
- **Every update empties the component's cache**, so data cached by the old version is never read by the new one.
- Database tests (`tests/Integration`): settings, user mappings, cache, audit log and rate limit, on SQLite and, in CI, on MySQL and PostgreSQL with the component's own install and uninstall scripts.

## [1.4.0] - 2026-11-23

Full repository audit: architecture, standards, security, performance. See `docs/AUDIT.md`.

### Security
- **No identity takeover through automatic matching (High).** A Zabbix **Super admin** (e.g. `Admin`), or a Zabbix user already linked to another Joomla user, is never matched automatically. Before, anyone able to register on the site could pick the username `admin` and get Zabbix's Super admin view; and a user could set their Joomla e-mail to a colleague's address and be linked to the colleague's Zabbix user. They are now left *Not found*, Rematch and Find Endpoints say why, and an administrator can link them by hand. Integration Settings and Find Endpoints warn when Joomla registration is open while new users are approved automatically.
- **The stored API token is only sent where it was entered for (Medium).** Changing the Zabbix address, port, Connect via, TLS verification or CA bundle now needs the token to be entered again, so an administrator of this component who does not know the token cannot send it to another server. The audit log records which of these changed, and the old and new host.
- **Problem tag filters of Zabbix user groups now apply (Medium)**, as in Zabbix: a user limited to some problem tags in a host group sees only those problems.
- **A trigger that uses several hosts is shown only if the user may read all of them (Medium)**, as in Zabbix. Before, one readable host was enough, which could show a problem and another host's name.
- **System information** no longer counts hosts that are also in a denied host group.
- **The Zabbix Dashboard menu item** lists private dashboards only to administrators of this component (others see the public ones).
- **CA bundle**: must be a `.pem`, `.crt` or `.cer` file with a certificate (other files of the server are refused, so the field cannot be used to probe for files); the real path is stored.
- The API token and request bodies are marked `#[\SensitiveParameter]`, so PHP stack traces leave them out. API answers are decoded with a depth limit, and a malformed error answer no longer raises a warning.
- Portal data requests answer any unexpected error (e.g. a database error) with a JSON error, never Joomla's error page.

### Fixed
- **Charts keep the newest data** when an item has more history rows than one request reads (the oldest are left out now, not the most recent ones).
- **Graph colours stay with their items** when a data set contains a non-numeric item (the lines after it took the wrong colours).
- **Host chart (host page)**: a slower answer for the item or period chosen before can no longer be drawn under the newly chosen item; the older request is cancelled.
- **Dashboard refresh never stops**: a request that hangs ends after 30 seconds, so Refresh and auto-refresh go on; a page reloaded from the browser's back/forward cache starts auto-refresh again; *Updated* is only shown when something was loaded; an older refresh queue stops when a newer one starts.
- **Top hosts**: when a host has several items with the same name, the same one (the oldest) is always used.
- **Widgets** cannot reach past the bottom of the dashboard grid.
- A page whose configuration holds invalid characters no longer stays blank.

### Changed
- **Host availability and Top hosts** no longer read problems they do not show (two API calls fewer per refresh).
- **Dashboard page tabs** follow the WAI-ARIA tabs pattern: only the selected tab is in the Tab order, with arrow keys, Home and End; page panels can be focused.
- The host chart scrolls without animation when the user prefers less motion.
- `docs/ARCHITECTURE.md`; README: Upgrading, security and limitations brought up to date.

## [1.3.16] - 2026-11-23

### Changed
- **Find Endpoints → Download report** replaces *Copy report*: the diagnostics report is saved as a text file (`zabbix-diagnostics-<date>-<time>.txt`), made in the browser from the report on the page.
- **Find Endpoints → Dashboards and their widgets** is always shown after a run, after *What the token sees* (was hidden under *Advanced*).

## [1.3.15] - 2026-11-23

### Changed
- **Find Endpoints**: less space between the **Server** and **API token** cards (1rem, was 1.5rem), the same as between the cards below them.

## [1.3.14] - 2026-11-23

### Changed
- **Find Endpoints looks like the ServiceDesk Plus component's.** The *Joomla user to check* field and **Find Endpoints** at the top (also in the toolbar again, with Integration Settings, Close and Options); after a run, the warnings, then the **Server** card (API address, certificate check, Connect via, Zabbix version, timeouts, response time) and the **API token** card (status, user, role, API access, Match by, New users, cache) side by side, the **API methods the portal uses** with links to the Zabbix API documentation, **What the token sees**, the **User check**, and the **Diagnostics report** with *Copy report*. Dashboards and their widgets are under **Advanced**, closed until opened.

## [1.3.13] - 2026-11-23

### Changed
- **Find Endpoints is no longer empty before a run.** The page shows at once what it checks: a **Diagnostics** box with *Run diagnostics* (the button moved from the toolbar into the page), and the list of **API methods the portal uses**, each with what it is used for, whether it is optional and a link to its page in the Zabbix 7.4 API documentation; the results fill in after a run. The toolbar has a link to Integration Settings.

### Added
- **Diagnostics → Joomla user to check (optional)**: enter a username or e-mail to see which Zabbix user that Joomla user is matched to now (with the *Match by* setting and Zabbix's users read afresh), and their stored mapping, with a link to it in User Mappings.
- **Find Endpoints → Matching users by e-mail**: how many Zabbix users the token sees, how many have an e-mail address (in their media, or as username, as with LDAP or SAML sign-in), and how many share an address with another user. Warnings when no Zabbix user has an address (users can only be matched by username or by hand) and when addresses are shared (those users are *Ambiguous*, never matched automatically). Counts only: no addresses in the page or in *Copy diagnostics*.
- **Find Endpoints checks `template.get`** (optional), used by the *System information* widget.

### Security
- **Release workflow split**: tests and the package build run with read-only access, also for pull requests; only publishing (a published release, or a manual run on `main`) can write, and that job runs no code from the repository. A manual release run on another branch than `main` is refused.
- **Dependabot** keeps the pinned GitHub Actions and the development tools up to date (pull requests to review); **SECURITY.md** explains how to report a vulnerability privately.

## [1.3.12] - 2026-11-22

### Fixed
- **Users whose Zabbix username is their e-mail address are matched by e-mail.** With LDAP or SAML sign-in (e.g. Microsoft Entra ID) the Zabbix username is often the e-mail address and the user has no e-mail media; such users stayed *Not found*. Matching by e-mail now also compares the Zabbix username when it is an e-mail address.

### Added
- **Rematch says why a user was not found** (or why more than one Zabbix user fits): the Joomla username and e-mail compared, the *Match by* setting, and how many Zabbix users the API token sees. Few users means the token's user is not a Super admin.

## [1.3.11] - 2026-11-22

### Fixed
- **Users whose Zabbix e-mail has a display name were not matched.** Zabbix accepts *Send to* addresses such as `Ahmed Moussa <a.moussa@example.com>`; the portal skipped them, so the user stayed *Not found* although the e-mail addresses were the same. The address in angle brackets is used now, and international addresses are accepted too.
- **Rematch reads Zabbix's users afresh**, so a user just added in Zabbix, or just given an e-mail there, is found at once instead of after the cache time.
- **Options page title**: *Zabbix: Options* instead of `COM_ZABBIX_CONFIGURATION`. All language strings were checked; a test now fails if one is missing.

## [1.3.10] - 2026-11-20

### Removed
- The note at the top of **User Mappings** (*Each Joomla user who uses the portal is linked to one Zabbix user…*).

## [1.3.9] - 2026-11-20

### Changed
- **Refresh button: text only, in the middle.** The icon is gone, and the text is centred with even padding, also when the template gives buttons other padding or alignment. While widgets load, the button is dimmed.

## [1.3.8] - 2026-11-20

### Changed
- **Zabbix's own colours again, everywhere on the dashboard** (no matte): severity colours as set in your Zabbix, host availability `#34AF67`, `#D64E4E`, `#F1A50B`, `#ACBBC2`, and Top hosts bars in the threshold colours set in the widget. The clearer bars of 1.3.7 stay.

### Fixed
Dashboard colours checked against Zabbix 7.4's source; these differed:
- **Graph and Pie chart**: a data set that matches several items (host and item patterns) colours them as Zabbix does, in shades of the data set's colour or, without one, from the data set's Zabbix palette. All items had the same colour, or the portal's own palette.
- **Graph (classic)** of a single item is drawn in Zabbix's `#00C800`; other fallbacks use Zabbix's first palette.
- **Item value** change indicators: up `#3DC51D`, down `#FC5A5A`, up/down `#3DC51D` (were `#3BC97D`, `#E45959`, `#4796C4`).
- **Gauge**: value arc `#0275B8` (was `#42A5F5`), arc background `#EBEBEB`, also on the threshold arc below the first threshold; the needle takes the colour of the threshold reached, else `#1F2C33`, unless the widget sets one.
- **Clock (analog)**: face `#EBEBEB`, hands `#1F2C33`, second hand `#0275B8`, marks `#ACBBC2`.

## [1.3.7] - 2026-11-20

### Changed
- **Zabbix's colours, matte**: the same hue and lightness as in Zabbix with 60% of the saturation, so they no longer glare (e.g. Disaster `#E45959` → `#C87575`, Warning `#FFC859` → `#DEBD7A`). The severity colours set in your Zabbix are made matte too. Host availability: Available `#4D966B` (Zabbix `#34AF67`), Not available `#BB6969` (`#D64E4E`), Mixed `#C39539` (`#F1A50B`), Unknown `#B0B9BE` (`#ACBBC2`). These matte colours were meant for 1.3.6 but missed that release.
- **Top hosts bars and indicators (e.g. CPU) are clearer**, drawn as Zabbix draws them: 20 px high and wider, in a grey border (`#ACBBC2`) so the whole scale from 0 to the maximum is visible, unlit indicator segments at 25%, and threshold colours made matte. Indicator segments below the first threshold use the column's base colour (Zabbix's grey by default) instead of the colour of the value.

## [1.3.6] - 2026-11-20

### Changed
- **The same colours as Zabbix**, replacing the lighter colours of 1.3.5. Problems, severity badges, Problems by severity and the host page's problem cards use the **severity colours set in your Zabbix** (*Administration → General → Trigger displaying options*), read with `settings.get` and kept for the cache time of Integration Settings (at once with Clear Cache); Zabbix's default colours when they cannot be read. Text on them is in Zabbix's own dark text colour per severity (1.3.5 lightened them; white text on Disaster before).
- **Host availability in Zabbix's colours**: Available `#34AF67`, Not available `#D64E4E`, Mixed `#F1A50B`, Unknown `#ACBBC2`, with Zabbix's dark text, in the Host availability widget and in the availability labels of the Hosts and host pages (the portal had its own green, red and orange; 1.3.5 lightened them).
- Find Endpoints also checks `settings.get` (optional).
- Top hosts bars without a threshold reached are Zabbix's default `#97AAB3` again.

## [1.3.5] - 2026-11-20

### Changed
- **Softer colours.** The portal's own severity and availability colours keep Zabbix's hues but are lighter (each mixed 40% with white): Problems by severity and Host availability boxes, problem cells, severity badges and the default bar colour of Top hosts. Text on them is dark and easier to read (contrast 6.9:1 or better; the old Disaster red with white text was 3.6:1). Colours set in Zabbix widgets themselves (thresholds, background colours) are shown as configured.

## [1.3.4] - 2026-11-19

### Changed
- **Refresh button: text centred.** Its icon came from Joomla's icon font, which Helix Ultimate does not load, so an empty icon pushed the text to the right. The component now draws its own icons (Refresh, Open in Zabbix) as small inline images in the text colour.
- **Drop-downs: the arrow sits a little in from the right edge**, and the text keeps clear of it, on the Dashboard, Hosts and host pages, whatever arrow or padding the template gives selects.
- **A count opens its list only when it is 1 or more**, in Host availability (*Not available*, *Mixed*, *Unknown*; in boxes and in the table) and Problems by severity (each severity). A count of 0 is not clickable; *Available* and *Total* never are. (1.3.3 made *Not available* clickable also at 0.)

## [1.3.3] - 2026-11-19

### Fixed
- **Problem counts now match Zabbix.** Like Zabbix's own Problems and Problems by severity widgets, the portal leaves out problems whose trigger depends on another trigger in a problem state (e.g. *Ethernet has changed to lower speed* depending on *Link down*) and problems of disabled hosts, items or triggers. Problems by severity showed e.g. 168 Information where Zabbix shows 68, and those problems were listed in Current problems.
- **Widget decimal places apply to integer items too**, as in Zabbix (*available (1.00)* in the Agent column; a column set to 0 decimal places still shows *214*).
- **Refresh**: an answer that arrives after a newer one (after a Refresh or a period change) no longer replaces it; widgets keep their scroll position when they reload (also with auto-refresh); the button shows that it is working and does not start a second refresh meanwhile.
- **Host availability: the right counts are clickable.** *Not available* opens the list of devices that are down, and is clickable also at 0 (*No devices are down.*); *Mixed* and *Unknown* open their lists when above 0. *Available* and *Total* no longer open a list.
- **Dashboard and Hosts filters without SEF URLs**: choosing a dashboard or filtering hosts no longer leads to the home page when Joomla's *Search Engine Friendly URLs* are off.

## [1.3.2] - 2026-11-19

### Changed
- The extension is called **Zabbix** in Joomla's update list (System → Update → Extensions), in the update server's name and in the installer messages (was *Zabbix Portal*).

## [1.3.1] - 2026-11-19

### Added
- **Click a count to see what is behind it.** In *Problems by severity*, clicking a severity (e.g. *High*) lists its problems with their devices, time, duration and acknowledgement. In *Host availability*, clicking a count (e.g. *Not available*) lists those devices. The list opens in a dialog (Esc or Close to close); devices link to their host page.

### Changed
- **Page titles** are the size of the ServiceDesk Plus and ZKBioTime portals' (`<h1 class="h2">`, 2rem on wide screens), whatever size the template gives `h1`.
- **Dashboard toolbar in one row**: Refresh, Dashboard, Period (and Open in Zabbix), each at its own width, also with templates that make selects 100% wide; it wraps on phones.

### Fixed
- **Scrolling in widgets**: a table's header row now stays at the very top while its rows scroll; before, rows showed above the header (e.g. in System information). Thinner scrollbars inside widgets.

## [1.3.0] - 2026-11-19

### Changed
- **The portal's own design is back**, the same as the ServiceDesk Plus and ZKBioTime portals (cards, panels, tables, pills). 1.2.0 used the template's Bootstrap classes, which some templates (e.g. Helix Ultimate with an older Bootstrap) do not have: some badges were invisible. Fonts and link colours still come from the template; the component still loads no Bootstrap or jQuery.
- **Space on the left and right** of the portal pages, also in a full-width template row.
- **Values formatted as in Zabbix 7.4**: units after a space (*58.19 %*), the widget's decimal places kept (*42.00 °C*, *available (1.00)*), *uptime* as *64 days, 01:54:51*, seconds as the 3 largest units (*1h 38m 51s*), no unit prefix for units starting with "!".
- **Problems** and **Problems by severity** leave out symptom problems, as Zabbix does (the counts were too high); a Problems widget with *Show symptoms* still shows them. The problem cell is coloured by severity, today's problems show the time only, and tags are shown when the widget asks for them.
- **Problems by severity**: every severity in its colour, also at zero, filling the widget.
- **Host availability**: Zabbix's coloured boxes (Available, Not available, Mixed, Unknown, Total) for one interface type or *Show only totals*, else a table; hosts with some interfaces up and some down count as *Mixed*; active agent checks are counted; disabled hosts and (unless asked for) hosts in maintenance are left out.

### Added
- **Top hosts**: bars and indicators with threshold colours, min/max, the column's decimal places and base colour, the value next to each bar, thresholds colouring *as is* cells, hosts without a value listed last, hosts in maintenance left out unless asked for. Column headers stay visible while scrolling.
- **Item value**: description (with {ITEM.NAME}, {HOST.NAME} and other macros), value, time, change indicator and sparkline as chosen in the widget, with their positions, sizes, colours, units position, decimal places, background colour and thresholds.
- **Gauge**: 180° or 270°, value arc in the colour of the threshold reached, threshold arc and labels, needle, scale, description position, decimal places and colours.
- **Clock**: date, time and time zone as chosen in the widget, the widget's time zone, seconds, 12/24 hours, colours; analog clocks are drawn too.
- **System information** widget (System stats): frontend version and the numbers of hosts, templates, items, triggers and users; hosts, items and triggers counted in the user's host groups, templates and users only for Super admins.

## [1.2.1] - 2026-11-19

### Removed
- The **Page width** menu item option (Zabbix Dashboard and Zabbix Hosts), added in 1.2.0. A full-width page is set in the template instead; the README explains how for Helix Ultimate. Menu items saved with it keep working; the stored value is ignored.

## [1.2.0] - 2026-11-19

### Changed
- **The portal pages use the site template's Bootstrap 5** (cards, tables, forms, buttons, badges, alerts, tabs) instead of their own design, so they look like the rest of the site (e.g. Helix Ultimate) and follow its colours and dark mode. The component still loads no Bootstrap or jQuery of its own; its stylesheet now only adds the dashboard grid, Zabbix's severity colours and the charts.

### Added
- **Menu item option Page width** (Zabbix Dashboard and Zabbix Hosts): *As the template* or *Full width*, to spread the portal over the whole browser width. README: how to make a full-width page in Helix Ultimate.

### Removed
- **Auto-match All** in User Mappings. Users are matched on their first visit to the portal (or with Rematch), and an administrator can add a mapping in advance with New.

## [1.1.0] - 2026-11-19

### Added
- **Integration Settings → User mappings → New users**: *Approve automatically* (default, as before) or *Wait for administrator approval*, as in the ServiceDesk Plus component. With *Wait for administrator approval*, a user matched automatically (first visit, Auto-match All or Rematch) is stored as **Waiting for approval** and sees a waiting page, with nothing from Zabbix, until an administrator selects them in User Mappings and clicks **Confirm**.
- **User Mappings**: a notice with the number of users waiting for approval and a link to them, the status filter *Waiting for approval*, and the waiting count in the Auto-match All result.
- A waiting user whose Joomla e-mail changes is suspended. Waiting users are matched again, and approved, on their next visit once the setting is back to *Approve automatically*. Each step is written to the audit log.

## [1.0.2] - 2026-11-18

Security and best-practice audit of the component.

### Security
- **Portal pages could be opened without their Joomla permission.** A logged-in user linked to a Zabbix user could open a portal page through the data controller's display task (`task=data.display&view=hosts`) without the *View Zabbix Hosts* or *View Zabbix Dashboard* permission. They saw only what their Zabbix user may see, but the Joomla permission was skipped. The data controller no longer shows pages, and every portal model now checks login and the page's permission itself.
- **Names of host groups a user cannot read were shown** on hosts and problems when a visible host was also in such a group. Only readable host groups are named now (Super admins still see all).
- **Widget colours are validated.** Colours set in Zabbix dashboards went into the page unchecked; anything but a hex colour is now replaced by the default palette.
- The session token of the portal's data requests is sent in the `X-CSRF-Token` header instead of the URL, so it no longer appears in web server logs or the browser history.
- Data requests answer unexpected errors with a plain JSON error (no HTML error page) and send `X-Content-Type-Options: nosniff`.
- Host details read a host's items only after the host was checked against the user's rights.
- Integration Settings and Find Endpoints warn when TLS certificate verification is switched off.

### Changed
- **Cache (minutes)** now does what it says: it is how long Zabbix users, their rights, host group names and dashboard definitions are kept (default 5, was a fixed 5 to 10 minutes whatever the setting). A change of rights in Zabbix reaches the portal within this time, or at once with Clear Cache. Problems, values and hosts are always read live.
- The portal pages work with a strict Content Security Policy: no inline style attributes.
- Audit log entries older than 365 days are deleted automatically.
- The menu item options of Zabbix Dashboard are in the standard options fieldset.
- Release workflow: GitHub Actions are pinned to commits, and the checkout keeps no credentials.

## [1.0.1] - 2026-11-18

### Added
- **Integration Settings → Port (optional)**: for a Zabbix front end published on another port than 443 or 80 (e.g. 8443). It is put into the Zabbix address, and the Open in Zabbix links use it too.
- **Integration Settings → Connect via (optional)**: for a Zabbix server hosted locally and reached from outside through another address (host, host:port or IP:port, e.g. a public IP with port forwarding). Joomla opens the connection to that address but keeps the Zabbix host name for the certificate check and the Host header, so the existing certificate stays valid. Shown in the status box and in Find Endpoints.
- Test Connection explains what to check when Zabbix cannot be reached.

### Fixed
- A connection error (wrong address, firewall, timeout, certificate) made pages fail with a PHP error instead of the message *Zabbix could not be reached*.

## [1.0.0] - 2026-11-18

### Added
- **Integration Settings**: Zabbix 7.4 address and API token (encrypted at rest with AES-256-GCM), TLS verification and CA bundle, timeouts, Open in Zabbix links, user matching, dashboard refresh, cache, date and time formats, time zone; Test Connection and Clear Cache.
- **User Mappings**: Joomla users linked to Zabbix users, automatically by username and/or e-mail or by an administrator; Auto-match All, Confirm, Suspend, Rematch and Remove; each user's effective Zabbix access (role, host groups, dashboards).
- **Find Endpoints**: API discovery and diagnostics (server version, token user and role, API rules, each method the portal uses, what the token can see, dashboards and their widget types) with Copy diagnostics.
- **Zabbix Dashboard** menu item: Zabbix dashboards drawn in Joomla on Zabbix's 72-column grid, with page tabs, period selector and auto-refresh; Problems, Problems by severity, Host availability, Item value, Gauge, Item history, Plain text, Graph, Graph (classic), Pie chart, Top hosts, Host navigator and Clock widgets.
- **Zabbix Hosts** menu item: host list with summary cards, filters, availability and problem counts; host details with interfaces, inventory, current problems, latest data and item charts.
- Per-user access: each user sees only the hosts, problems, items and dashboards their Zabbix user may see (host group permissions, Deny wins, dashboard sharing).
- Read-only API client (Bearer token, read methods only), per-user cache, audit log, rate limits, log file.
