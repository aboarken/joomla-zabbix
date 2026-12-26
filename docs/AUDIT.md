# Audit report: com_zabbix 1.3.16 → 1.4.0

Date: 2026-11-23. Scope: the whole repository at 1.3.16 (193 files, about 16,000 lines: PHP 8.3,
JavaScript, SQL for MySQL and PostgreSQL, XML manifests, build scripts, GitHub workflow).

## 1. Executive summary

`com_zabbix` is a read-only Joomla 6 portal for Zabbix: each Joomla user is linked to a Zabbix
user and sees that user's dashboards, hosts and problems, drawn in Joomla from the Zabbix API with
one API token. The code base is in good shape: a clear service structure, pure classes with unit
tests, consistent output escaping, bound SQL, CSRF tokens on every write and on every data
request, and an API client that cannot call write methods.

The audit found **one High**, **four Medium** and several **Low** issues. All of them were
fixed, except the items in section 10. The most important ones:

- **High**: automatic matching could link a self-registered Joomla user to a Zabbix Super admin,
  or to a colleague's Zabbix user via a changed e-mail address.
- **Medium**:
  - the stored API token kept being sent after an administrator changed the Zabbix address;
  - Zabbix problem tag filters were not applied;
  - a trigger spanning several hosts was shown when only one was readable;
  - two client-side races could show wrong or stale data.

No Critical issue was found. This does not mean the application is free of vulnerabilities:
see section 10.

## 2. Architecture assessment

See [ARCHITECTURE.md](ARCHITECTURE.md).

**Joomla 6 MVC.** The component follows Joomla 6 MVC:
- a service provider with a DI container;
- `MVCComponent` with a router;
- a dispatcher with an access check;
- the Web Asset Manager;
- language files, `access.xml`, and SQL install and update files for MySQL and PostgreSQL.

**Domain logic** lives in small services:
- `Api`, `Access`, `Identity`, `Monitoring`, `Dashboard`, `Settings`, `Security`;
- the rules (validation, matching, rights, value formatting, colours, layout) are pure classes,
  covered by unit tests that run without Joomla or Zabbix.

**Strengths:**
- every request from the browser is re-checked against the user's scope on the server;
- the token is encrypted with AES-256-GCM and never leaves the server;
- the API client refuses write methods locally;
- there are no third-party runtime dependencies.

**Weaknesses:**
- `WidgetDataService` is large (about 1000 lines, one method per widget type). It is cohesive,
  so it was left as is.
- `DataController::send()` writes JSON and closes the application instead of using Joomla's
  `JsonResponse`/`JsonDocument`. It works, sets explicit headers, and was left unchanged. Moving
  to `format=json` with `JsonDocument` is a possible clean-up.
- `access.xml` declares `core.manage`, but every back-end page requires `core.admin`. A user
  with Manage only sees the menu entry and gets a 403. This is intended: the pages are
  configuration.

## 3. Documentation and standards checked

**Joomla:**
- [Joomla Manual](https://manual.joomla.org/): component structure, dispatcher, MVC, forms,
  Web Asset Manager, language files, update servers;
- the Joomla 5/6 database API (`createQuery()`, `bind()`, `whereIn()`).

**Zabbix**, checked against the release/7.4 source as well as the documentation:
- the [API manual](https://www.zabbix.com/documentation/current/en/manual/api) and the methods
  the component uses;
- `CDashboard` (accepted sort fields);
- `CTrigger` (a trigger needs read permission on all its hosts);
- `CProblem::addTagFilterSqlParts()` and `CEvent::getTagFilters()` (tag-based permissions);
- `uniqTagFilters()`;
- `CUser` (media and `sendto`);
- `CEmailValidator` (addresses with a display name).

**OWASP:**
- [Top 10 (2021)](https://owasp.org/Top10/): A01, A02, A03, A05, A07, A08, A09;
- [ASVS 4.0.3](https://owasp.org/www-project-application-security-verification-standard/):
  V2–V5, V7, V8, V13, V14.

**Browser standards:**
- [WAI-ARIA Authoring Practices: Tabs](https://www.w3.org/WAI/ARIA/apg/patterns/tabs/);
- [`AbortSignal.timeout()`](https://developer.mozilla.org/docs/Web/API/AbortSignal/timeout_static);
- [PHP `#[\SensitiveParameter]`](https://www.php.net/manual/en/class.sensitiveparameter.php).

## 4. Design and implementation findings

| # | Finding | Status |
|---|---|---|
| D1 | Charts: `history.get` read the *oldest* rows when the limit was reached, so the newest data was missing. | Fixed (newest first, sorted for drawing). |
| D2 | Graph colours were matched by position after non-numeric items had been removed, so lines took the wrong colours. | Fixed (matched by item). |
| D3 | Host availability and Top hosts read problems (`problem.get` + `trigger.get`) they never show. | Fixed. |
| D4 | Top hosts: with several items of the same name on a host, the value shown was whichever Zabbix listed last. | Fixed (oldest item). |
| D5 | Widget height could reach past the grid. | Fixed. |
| D6 | `EndpointsController` used the deprecated `getQuery(true)`. | Fixed (`createQuery()`). |
| D7 | A reviewer suspected `dashboard.get` rejects `sortfield: name`. | Not an issue: `CDashboard::$sortColumns` is `['dashboardid', 'name']`. |
| D8 | `unixtime` values are shown in UTC; Zabbix uses the user's time zone. | Fixed in 1.4.1. |
| D9 | Problem counts come from at most 2000 recent problems. | Open (Low), documented. |

## 5. Security assessment

| # | Severity | Finding | Affected | Status |
|---|---|---|---|---|
| S1 | **High** | **Identity takeover through automatic matching.** Matching compared the Joomla username and e-mail (both chosen by the user) with Zabbix and approved the match at once by default. With open registration, `admin` matched Zabbix's Super admin (full view). A user could also change their e-mail to a colleague's address and be matched to the colleague 10 minutes later. | `Identity/IdentityResolver.php`, `MappingManager.php`, `UserMatcher.php` | **Fixed.** Super admins, and Zabbix users already linked to another Joomla user, are never matched automatically (`UserMatcher::matchFor()`, `UserMapRepositoryInterface::linkedTo()`). Warnings when registration is open with automatic approval. Tests: `IdentityTest`. |
| S2 | Medium | **Stored token sent to a new destination.** An administrator with `core.admin` on this component (not necessarily a Super User) could change the address, Connect via, TLS check or CA file, keep the token field empty, and receive the token. | `Settings/SettingsValidator.php`, `Controller/SettingsController.php` | **Fixed.** The token must be entered again when the destination changes. The audit log records the changed fields and hosts. Tests: `SettingsTest`. |
| S3 | Medium | **Problem tag filters not applied.** A Zabbix user limited to some problem tags saw all problems of the host group. | `Access/*`, `Monitoring/ProblemService.php` | **Fixed**, with the same rule as Zabbix's `CProblem`. Tests: `ProblemPermissionTest`. |
| S4 | Medium | **Multi-host triggers.** A problem was shown when any of the trigger's hosts was readable, which leaked other hosts' names and problems. | `Monitoring/ProblemService.php` | **Fixed** (every host must be readable, as `CTrigger`). Tests: `ProblemPermissionTest`. |
| S5 | Low | System information counted hosts in denied groups. | `Dashboard/WidgetDataService.php` | Fixed. Test: `MonitoringTest`. |
| S6 | Low | The dashboard menu-item field listed private dashboard names to users who may only edit menu items. | `Field/ZabbixdashboardField.php` | Fixed (public only without `core.admin`). |
| S7 | Low | The CA bundle field accepted any readable file, which allowed probing whether files exist. | `SettingsValidator.php` | Fixed (PEM certificate file required). Test: `SettingsTest`. |
| S8 | Low | The token could appear in stack-trace arguments where `zend.exception_ignore_args` is off. | `Api/*`, `IntegrationsettingsModel.php`, `SettingsValidator.php` | Fixed (`#[\SensitiveParameter]`, checked on PHP 8.3). |
| S9 | Low | Unexpected errors in the data controller's scope check could reach Joomla's error page. | `site/src/Controller/DataController.php` | Fixed (JSON error). |
| S10 | Low | JSON robustness: no depth limit, and an array-valued `error.data` raised a warning. | `Api/JsonRpcClient.php` | Fixed. |
| S11 | Low | `http://` and TLS-off are allowed. | Settings | Open by design: warnings are shown, TLS is on by default. |
| S12 | Low | The rate limit for Test Connection and Find Endpoints counts finished attempts, so parallel requests can exceed it. | `Security/RateLimiter.php` | Fixed in 1.4.1. |
| S13 | Info | The KeyVault format has no key id; changing Joomla's secret makes the token unreadable. | `Security/KeyVault.php` | Open, documented (enter the token again). |
| S14 | Info | `cache_key` uses a case-insensitive collation on MySQL. Current keys cannot collide. | SQL | Open. |
| S15 | Info | Mappings of deleted Joomla users stay until removed. | Identity | Open, documented. |

**Checked and found sound:**
- **Access control:**
  - back-end `core.admin` with CSRF on every task;
  - site login, view whitelist, ACL and mapping checks;
  - every host, item and dashboard id from a request re-checked (no IDOR found);
  - Deny wins;
  - disabled user groups.
- **Injection and XSS:**
  - SQL only with `bind()`/`quoteName()` and whitelisted ordering;
  - all template output escaped;
  - no `innerHTML`, `eval` or `document.write`;
  - config in `application/json` with `JSON_HEX_*`;
  - colours validated as `#RRGGBB`.
- **Redirects and transport:**
  - internal redirects only;
  - no followed redirects;
  - HTTP(S) only;
  - size and time limits.
- **Secrets:**
  - token encrypted with AES-256-GCM, a random nonce, HKDF and AAD;
  - never sent back to the form;
  - scrubbed from logs, errors and the audit log.
- **Browser:**
  - strict-CSP compatible;
  - `nosniff` and `no-store` on data.
- **Dependencies:** `composer audit` finds no advisories. There are no runtime dependencies.
- **CI:**
  - tests and the build run read-only;
  - publishing runs only from `main`;
  - actions are pinned to commits.

## 6. Performance and code quality

**Fixed:**
- D1 (history limit);
- D3 (two unneeded API calls per refresh for host widgets).

**Front end (fixed):**
- **Request timeout:** a hung request no longer stops refresh until the page is reloaded.
- **Stale refresh queues:** an older queue now stops when a newer refresh starts.
- **Host chart race:** fixed, with an abort of the previous request.
- **Back/forward cache:** auto-refresh restarts after the browser restores the page.

**Open (performance):**
- live data (problems, hosts) is not memoised across the widgets of one dashboard: each widget
  is its own request;
- graph data sets fetch and check items per set;
- Top hosts makes one `item.get` per column;
- System information makes about 10 count calls.

These are correct but repeat work. Grouping them (or a 15–30 s shared cache) would reduce load
on large dashboards.

## 7. Files

**Modified:**
- **Settings:**
  - `administrator/src/Settings/SettingsValidator.php`;
  - `administrator/src/Controller/SettingsController.php`;
  - `administrator/src/Model/IntegrationsettingsModel.php`;
  - `administrator/src/View/Integrationsettings/HtmlView.php`;
  - `administrator/tmpl/integrationsettings/default.php`.
- **Access:**
  - `administrator/src/Access/AccessScope.php`;
  - `AccessResolver.php`;
  - `AccessService.php`.
- **Identity:**
  - `administrator/src/Identity/UserMatcher.php`;
  - `IdentityResolver.php`;
  - `MappingManager.php`;
  - `UserMapRepositoryInterface.php`;
  - `DbUserMapRepository.php`.
- **Monitoring:**
  - `administrator/src/Monitoring/ProblemService.php`;
  - `HostService.php`;
  - `HistoryService.php`.
- **Dashboard:**
  - `administrator/src/Dashboard/WidgetDataService.php`;
  - `DashboardLayout.php`.
- **API:**
  - `administrator/src/Api/JsonRpcClient.php`;
  - `CurlTransport.php`;
  - `TransportInterface.php`.
- **Other back end:**
  - `administrator/src/Controller/EndpointsController.php`;
  - `UsermapController.php`;
  - `administrator/src/Field/ZabbixdashboardField.php`.
- **Language:** `administrator/language/en-GB/com_zabbix.ini`.
- **Site:**
  - `site/src/Controller/DataController.php`;
  - `site/tmpl/dashboard/default.php`;
  - `site/tmpl/host/default.php`.
- **Browser:**
  - `media/js/portal.js`;
  - `dashboard.js`;
  - `host.js`.
- **Tests:**
  - `tests/Support/Fakes.php`;
  - `tests/Unit/SettingsTest.php`;
  - `IdentityTest.php`;
  - `MonitoringTest.php`.
- **Release files:**
  - `zabbix.xml`;
  - `media/joomla.asset.json`;
  - `README.md`;
  - `CHANGELOG.md`.

**Created:**
- `tests/Unit/ProblemPermissionTest.php`;
- `docs/ARCHITECTURE.md`;
- `docs/AUDIT.md`;
- `administrator/sql/updates/{mysql,postgresql}/1.4.0.sql` (no schema change).

**Removed:** none.

## 8. Improvements explained

See the CHANGELOG entry for 1.4.0. The design choices:

- **S1:** the fix blocks the two takeover paths, without forcing every site to approve users by
  hand. The default *Approve automatically* still suits sites where Joomla accounts are created
  by administrators or come from a trusted directory. Sites with open registration get a warning.
- **S2:** the token must be entered again, instead of being cleared silently. An administrator
  who changes the address on purpose sees why, and nothing is sent until the token is there.
- **S3/S4:** the rules mirror Zabbix's SQL in `CProblem` and `CTrigger`, so the portal shows
  exactly what Zabbix shows. The scope cache key changed (`scope2:`), so the new rules apply at
  once after the update.

## 9. Tests performed

All of these were actually run, in this environment:

- **PHPUnit:** 119 tests, 861 assertions, all passing. New tests cover:
  - token re-entry;
  - the CA file;
  - Super admin and already-linked protection;
  - tag filters;
  - multi-host triggers;
  - System information with Deny;
  - newest history;
  - colours per item;
  - host widgets without problem calls.
- **Front end in Chromium (Playwright):**
  - the host-chart race: the old code drew the wrong item, the new code doesn't;
  - a hanging dashboard request: Refresh comes back after the timeout, the error is shown, and
    *Updated* is not set;
  - the Find Endpoints template, rendered in four states.
- **Static checks:**
  - `php -l` on every PHP file;
  - `node --check` on every script;
  - a pattern scan for dangerous functions, unescaped output and raw SQL;
  - language files parse, and every key used is defined (`LanguageTest`).
- **Dependencies and build:**
  - `composer audit`: no advisories;
  - the package built and verified (`verify-package.py`);
  - the Joomla `changelog.xml` generated.
- **PHP 8.3 check:** `#[\SensitiveParameter]` removes the value from stack traces.

**Not performed:**
- **PHPStan:** not available. Running a downloaded copy was not permitted in this environment.
- **Live tests:** none against a real Joomla 6 site or Zabbix server. The controllers, views and
  database classes are checked by reading and by `php -l` only.
- **Database engines:** the SQL was not run on MySQL or PostgreSQL.

## 10. Remaining risks

- **Tests:** controllers, views, templates and the database layer have no automated tests.
- **Open registration:** with automatic approval, someone can still claim the identity of a
  Zabbix user who is not a Super admin and has never used the portal, by registering that user's
  username or e-mail. The warnings say so; *Wait for administrator approval* removes it.
- **Not reproduced from Zabbix:**
  - Zabbix UI role restrictions (documented);
  - widget references.
- **Open findings:** D8, D9 and S11–S15.

## 11. Recommendations

1. Add integration tests on a Joomla 6 test site (controllers, ACL, SQL on MySQL and PostgreSQL).
2. Add PHPStan (level 6+) with Joomla stubs to CI.
3. A `user` plugin `onUserAfterDelete` that removes the deleted user's mapping.
4. Group the API calls of one dashboard (or a short shared cache for live data).
5. Record an *attempt* row before Test Connection and Find Endpoints call Zabbix (rate limit).
6. Show `unixtime` values in the user's time zone. Show "2000+" when problem counts are capped.

---

# Second audit: 1.4.0 → 1.4.1

Date: 2026-11-24. Scope: an independent review of the 1.4.0 change set, the install, update and
uninstall lifecycle, the database layer, and the items the first audit left open.

## Findings in the 1.4.0 changes

| # | Severity | Finding | Status |
|---|---|---|---|
| R1 | Medium | **Protection not retroactive.** A Super admin link that 1.3.x made automatically stayed active after the update. | Fixed: suspended on the next visit until an administrator confirms it (`IdentityResolver`). |
| R2 | Medium | **Rematch destroyed manual links.** Rematch on a user linked by hand to a protected Zabbix user overwrote the link with *Not found*. | Fixed (`MappingManager::rematch`). |
| R3 | Medium | **Wrong request aborted.** On the host page, the first chart's 30 s timeout aborted a chart opened later. Reproduced in Chromium. | Fixed (`host.js`: one controller per request). |
| R4 | Medium | **CA bundle as a symbolic link.** 1.4.0 stored the link's target. That breaks rotated mounts and could ask for the token on every save. | Fixed: stored as entered, compared by real path. |
| R5 | Medium | **Tag filters applied after the read limit.** A user whose filters match few problems could get an empty list. | Fixed: the whole window (2000) is read for such users. |
| R6 | Low | Same address written differently (host case, explicit default port) asked for the token. | Fixed (canonical comparison). |
| R7 | Low | A suspended user's Zabbix identity could be matched automatically to someone else. | Fixed (`linkedTo` counts every status). |
| R8 | Low | An extra `host.get` for every problem list. | Fixed: only for triggers that use several hosts. |
| R9 | Low | Two audit rows per retry for a protected user; three stale comments. | Fixed. |

**Reviewed and kept: the tag filter rule.** The reviewer expected a host group without a tag
filter to stay fully visible when another host group has one. Zabbix's own query
(`CProblem::addTagFilterSqlParts()`, release/7.4) restricts problems to the host groups named in
the user's tag filters once any filter exists. The portal does the same, and a test now states
this. This rule can only hide problems, never show more than Zabbix would. Sites that use tag
filters should compare a limited user's problem list with Zabbix once.

## Lifecycle and database

- **Manifest:** `method="upgrade"`, namespace, SQL install, update and uninstall for both
  databases, update server with SHA-256, `targetplatform` and `php_minimum`. No issue found.
- **Installer script:** it checks PHP, Joomla, OpenSSL (AES-256-GCM) and cURL. **Added:** every
  update empties `#__zabbix_cache`, so data cached by an older version is never read by newer
  code.
- **Install scripts:** running one twice (an update over an installation) is safe
  (`IF NOT EXISTS`), and uninstall removes all four tables. Verified on PostgreSQL 16.
- **Rate limiter (S12):** attempts are now written before the work and counted; refusals are
  recorded.
- **Right-to-left pages:** two physical CSS properties replaced by logical ones (checked in
  Chromium with `dir="rtl"`).

## Tests performed (actually run)

- **PHPUnit:** 126 tests, 919 assertions, all passing. This includes 4 new database tests
  (settings, mappings, cache isolation and expiry, audit scrubbing, rate limit).
- **PostgreSQL 16.15** (a local server): the database tests ran with the shipped install and
  uninstall scripts and passed.
- **MySQL:** not available locally. The CI workflow now runs the same tests on the runner's
  MySQL and PostgreSQL, so the pull request's check is the MySQL result.
- **Chromium:**
  - R3: 1.4.0 shows the error, 1.4.1 draws the chart;
  - RTL positions of the drop-down arrow and card edge.
- **Static and build checks:** `php -l`, `node --check`, `composer audit`, language keys, package
  verification.

## Still open

- **Tests:** controllers, views and templates have no automated tests. There is no live Joomla
  or Zabbix test, and no PHPStan run.
- **Deleted Joomla users:** their mappings stay until removed. Removing them automatically needs
  a `user` plugin, which means shipping the extension as a package: a packaging decision.
- **Problem counts:** read from at most 2000 recent problems.
- **System information:** with a denied group it sends every visible host id.
- **Dashboard API calls:** not grouped across widgets.
- **Earlier open items:** S11, S13 and S14 from the first audit.

---

# Third audit: Joomla manual conformance (1.6.0 → 1.6.1)

Date: 2026-12-16. Scope: the whole repository at 1.6.0, checked against the
[Joomla Programmers Manual](https://manual.joomla.org/) (6.x "Current"). The question was not
"is it secure" (see the audits above) but "does it follow what the manual asks of an extension".

## Result

The component already followed the manual in every area the manual covers, except **code
style**: the manual recommends PSR-12, and the code had 52 PSR-12 errors (multi-line conditions
and one-line layout blocks). That is fixed, and the check now runs in CI. No behaviour changed.

## Checklist

| Area (manual page) | What the manual asks | com_zabbix | Status |
|---|---|---|---|
| [Code style](https://manual.joomla.org/docs/get-started/codestyle/) | PSR-12, checked with phpcs, fixed with phpcbf | 52 errors before; now `phpcs.xml.dist` (PSR-12), `composer run phpcs`, CI step *Check code style* | **Fixed** |
| [Install / update](https://manual.joomla.org/docs/building-extensions/install-update/) | `method="upgrade"`, `<namespace path="src">`, `<files>` | All present; SQL install, uninstall and update schemas for MySQL and PostgreSQL; `<media>` | OK |
| [Update server](https://manual.joomla.org/docs/building-extensions/install-update/update-server/) | `<updateservers><server type="extension">`, name not a language string; update XML with `targetplatform`, `php_minimum`, `sha256`; `changelogurl` | All present (`build/make-update-xml.py`, `build/make-changelog-xml.py`) | OK |
| Installer script | Service provider that registers an `InstallerScriptInterface` | `script.php` does; checks PHP, Joomla, OpenSSL, cURL | OK |
| [Dependency injection](https://manual.joomla.org/docs/general-concepts/dependency-injection/) | `services/provider.php` returning a `ServiceProviderInterface` | `MVCFactory`, `ComponentDispatcherFactory`, `RouterFactory`; `MVCComponent` with `RouterServiceTrait` | OK |
| [MVC](https://manual.joomla.org/docs/building-extensions/components/mvc/) / [routing](https://manual.joomla.org/docs/general-concepts/routing/) | `task=controller.method`, otherwise `display` and `view=` | Same; unknown views give 404; site router is `RouterView` with `MenuRules`, `StandardRules`, `NomenuRules` | OK |
| [Web Asset Manager](https://manual.joomla.org/docs/general-concepts/web-asset-manager/) | `media/<ext>/joomla.asset.json` with `$schema`; `uri` without `js/`/`css/`; `useScript`/`useStyle`; no `addScript`/`addStyleSheet` (removed in 6) | All as asked; `Text::script()` and `addScriptOptions()` for script texts and options | OK |
| [Input](https://manual.joomla.org/docs/general-concepts/input/), [input handling](https://manual.joomla.org/docs/security/input-handling/) | `$this->input` / `getInput()` with a filter; `jform` read as `array` and then filtered and validated by the model | Typed getters (`getUint`, `getCmd`, `getString`); `jform` validated by `IntegrationsettingsModel` → `SettingsValidator` (a whitelist), and mappings by integer ids | OK |
| [CSRF](https://manual.joomla.org/docs/security/csrf-protection/) | `HTMLHelper::_('form.token')`, `$this->checkToken()`; tokens are no substitute for ACL | Every task: token **and** `core.admin`; portal data requests: `Session::checkToken('get')` (header `X-CSRF-Token`) **and** the page's permission | OK |
| [Database](https://manual.joomla.org/docs/security/secure-db-queries/) | Prepared statements: `createQuery()`, `bind()`, `whereIn()`, `quoteName()` | Every query; no `getQuery(true)`, no values joined into SQL; ordering whitelisted | OK |
| [ACL](https://manual.joomla.org/docs/general-concepts/acl/) | `access.xml`, a `rules` field in `config.xml` | `core.admin`, `core.options`, `core.manage` and two portal actions; Options → Permissions | OK |
| Language | Component `.ini` and `.sys.ini` (menu, install, menu item types) | Both; `LanguageTest` checks that every key used exists | OK |

## Kept as they are (deliberate, documented)

- **Integration Settings are not com_config Options.** They are stored in `#__zabbix_settings`,
  because com_config would store the API token without encrypting it and replaces all params on
  save. Options holds only Permissions.
- **Back-end pages need `core.admin`, not `core.manage`.** They are configuration and secrets.
  A user with only Manage sees the menu entry and gets a 403 (first audit, section 2).
- **Portal data is sent by the controller** (`DataController::send()`), not by a
  `format=json` view. The manual does not require either; the JSON, headers and errors are
  explicit and tested by hand.
- **Line length** is not checked (a PSR-12 warning only; many long lines are SQL or markup).
  One-line `<?php if … : ?> … <?php endif; ?>` blocks are allowed in `tmpl/`, as in Joomla core
  layouts.

## Tests performed

- `vendor/bin/phpcs` (PSR-12, `phpcs.xml.dist`): no errors (52 before).
- PHPUnit: 127 tests, 932 assertions, all passing after the change.
- `php -l` on every PHP file; package built and verified (`verify-package.py`); `phpcs.xml.dist`
  and the development tools are not in the package; `changelog.xml` generated.

## Limits

- Some areas have no rule in the manual yet, or only an outline: file headers, deprecations, the
  installer script, forms and `RouterView`. They were checked against Joomla core's own code
  instead.
- Not tested on a live Joomla 6 site, as in the earlier audits.

---

# Fourth audit: closing the open items (1.6.1 → 1.7.0)

Date: 2026-12-16. Scope: every item the first three audits left open.

## Items

| Item | Was | Now | Status |
|---|---|---|---|
| **D9** Problem counts | Read from at most 2000 recent problems, silently | `ProblemService::wasCapped()`. *Problems by severity*, *Host navigator* and the Hosts page say *Counted from the 2000 newest problems* when the limit was reached. Test: `MonitoringTest::testCountsSayWhenTheProblemWindowIsFull` | **Fixed** (counts are still a lower bound, now marked) |
| **S11** `http://` and TLS-off allowed | Open by design | Kept: some sites reach Zabbix on a private network or use a self-signed certificate with no CA file. The warnings stay. Decided with the owner. | **Accepted** |
| **S13** No key id in the KeyVault format | A changed secret looked like any decryption failure; status said *Stored (encrypted)* | Format `v2:<key id>:…` (key id from its own HKDF label, 8 bytes). `KeyVaultException::KEY_CHANGED`; Integration Settings shows the cause in red and *Stored, but cannot be read*. `v1` values are still read. Tests: `SettingsTest` (key changed, damaged value, v1 compatibility) | **Fixed** |
| **S14** `cache_key` case-insensitive on MySQL | `utf8mb4_unicode_ci` | `utf8mb4_bin` in the install file and in `updates/mysql/1.7.0.sql` (PostgreSQL already compares exactly). Test: `DatabaseTest` (two keys differing in case) | **Fixed** |
| **S15** Mappings of deleted users | Stayed, with their e-mail address | `UserMapRepositoryInterface::removeOrphans()` and `MappingManager::removeOrphans()` (audited). They run when User Mappings is opened, on about 1 in 50 portal pages, and on every update (`script.php`). Done inside the component rather than with a `user` plugin, which would have made it a package (decided with the owner). Tests: `IdentityTest`, `DatabaseTest` | **Fixed** (removal happens soon after, not at the moment of deletion) |
| System information sent every visible host id | One `hostids` list of all visible hosts per count | Counted by host group, minus the hidden hosts (only their ids are sent). A trigger that also uses a hidden host is no longer counted, as `CTrigger` decides. Test: `MonitoringTest::testSystemInformationSubtractsHiddenHostsInsteadOfSendingVisibleOnes` | **Fixed** |
| Dashboard API calls not grouped | Each widget asked Zabbix on its own | `JsonRpcClient` shares the answers of `problem.get`, `trigger.get`, `host.get`, `hostgroup.get` and `item.get` for 15 s, keyed by method and exact parameters. Off with *Cache (minutes)* 0; Find Endpoints bypasses it. Tests: `JsonRpcClientTest`, `DatabaseTest` (expiry) | **Fixed** |
| No PHPStan | Not available | Level 6 against Joomla 6.0.0 (`phpstan.neon.dist`), in CI with a SHA-256-checked download of the release. 74 findings: real type and docblock problems were fixed; Joomla's own `CMSApplicationInterface` / `Document` typing is ignored by name in the config | **Fixed** |
| Controllers, views, templates without tests | Not covered | Now checked statically by PHPStan. Still no runtime test on a Joomla site | **Partly** |
| Live Joomla / Zabbix test | None | None | **Open** |

## What PHPStan found

Nothing that changed behaviour, but these were wrong:
- `getForm()` in both administrator models kept a `return false` branch that Joomla 6 never takes
  (`loadForm()` throws).
- The *Not linked* view called a `ZabbixComponent` method on the `ComponentInterface` that
  `bootComponent()` is typed to return. It worked because Joomla returns this component's class;
  it now goes through `ComponentAccess`, like the other views.
- Docblocks claimed checked types for data the Zabbix API sends (tags, interfaces, user groups,
  widget fields); they now say `array<mixed>`, and the code checks each value (one missing
  `is_array()` on a tag was added).
- `DbUserMapRepository::find()` is marked impure: it reads the table each time.

## Tests performed

- PHPUnit: 135 tests, 989 assertions, all passing; database tests also on PostgreSQL 16.15.
- PHPStan level 6: no errors; also run as CI does (only Joomla's `libraries/` unpacked, checksum
  verified).
- phpcs (PSR-12): no errors. `php -l`, `node --check`. Package built and verified; the
  development files are not in it.

Not performed: MySQL (CI runs it), a browser check of the new notes and warnings, a live Joomla 6
site or Zabbix server.

---

# Fifth audit: full review and first live run (1.7.0 → 1.7.1)

Date: 2026-12-26. Scope: the whole component at 1.7.0. Three independent reviews of the code
(site side and browser code; administrator side, identity and stored data; permission model and
widget logic), a review of the API client, cache and release pipeline, and, for the first time,
the installed component on a real Joomla site.

## Result

No Critical or High issue. **One Medium security issue** (F1) and one count-only permission gap
(F2) were fixed, with eleven correctness bugs. No path was found that shows a user a host, item,
value, problem or dashboard they may not read.

## Live test (what "tested on a real site" means here)

- **Joomla 6.0.0** (the release package, checksum verified) on PHP 8.3 and **PostgreSQL 16**,
  with the component installed from the built zip by Joomla's own installer.
- **Zabbix was simulated**: a small JSON-RPC server that answers the 16 API methods the component
  uses, as a Super admin token would (everything, unfiltered). It had 6 hosts in 4 host groups, 18
  items, 7 triggers (one on two hosts) with problems, 3 users, 3 user groups (one with a Deny), 3
  dashboards (public, private, shared with a user group) and 19 widgets, among them widgets that
  name hosts, items and a graph the test users may not read. Names and values held HTML and
  script text.
- **Five identities** in Chromium: a user limited to some groups with one denied; a user with the
  opposite rights; a user with no Zabbix match; a guest; the Joomla Super User (whose username
  matches Zabbix's Super admin).
- **Checked**: every page and every widget answer was searched for the names and ids the user may
  not see; 14 direct requests to the data endpoints per identity (another dashboard's widget, a
  private dashboard, a hidden item with its own and with a visible host id, no CSRF token, unknown
  tasks, bad period); script text in names; the administrator pages (save, Test Connection, Find
  Endpoints, User Mappings); update 1.7.0 → 1.7.1, uninstall (tables, menu, assets, files gone)
  and a fresh install.
- **Outcome**: nothing hidden was shown or returned; hidden-item widgets were empty; other
  dashboards' widgets answered 404; requests without the token 403; guests 401 or the login page;
  the unmatched user and the Super User (not matched automatically) saw the *not linked* page;
  script text was shown as text; no page errors; the API token was in no page. F2 and the cut-off
  Item value (F9) were found here.

## Findings

| # | Severity | Finding | Status |
|---|---|---|---|
| F1 | **Medium** (security) | **Links were trusted by Zabbix user id alone.** After Integration Settings was pointed at another Zabbix server (test to production, a rebuilt server), a linked Joomla user was shown as whoever has that user id there. Links an administrator made, and links to anyone but a Super admin, passed without a check. | **Fixed.** `IdentityResolver` compares the user name stored with the link; when it differs the link is *Suspended* (audit: `identity.suspended`, `zabbix_username_changed`) until an administrator confirms it. Saving a changed address warns. Test: `IdentityTest::testALinkIsHeldWhenItsZabbixUserIdBelongsToAnotherUserName`; also run live. |
| F2 | Low (permission, a number only) | **System information counted triggers that also use a host the user may not read** when that host is in no group the user reads. The fourth audit's fix covered only hosts hidden by a Deny. | **Fixed.** For users who do not see everything, triggers are read with their hosts and counted only when every host is readable (`triggerCounts()`). Test: `MonitoringTest`; live: 5 → 4 and 3 → 2. |
| F3 | Medium (correctness) | **Widget host groups did not include subgroups** (Zabbix: `getSubGroups()` in Problems, Problems by severity, Host availability, Top hosts, Host navigator). Problems on hosts only in a subgroup were missing. | **Fixed** (`WidgetDataService::groups()`). Test: `MonitoringTest::testWidgetHostGroupsIncludeTheirSubgroups`. |
| F4 | Medium/Low (correctness) | **The Problems widget ignored its *Problem* and *Problem tags* filters.** A dashboard narrowed by tag listed every problem the user may read. | **Fixed** (sent to `problem.get` as `search.name`, `tags`, `evaltype`). *Show: Recent problems / History* is still not reproduced: documented. |
| F5 | Low | ***Exclude host groups*** was applied to the groups the user can name, so a host also in an excluded group without rights stayed; subgroups were not excluded. | **Fixed** (in `ProblemService`, by all groups of the trigger's hosts). |
| F6 | Low | **Threshold and gauge Min/Max suffixes**: "1G" was 10^9 for bytes (Zabbix: 1024^3); time suffixes were dropped. | **Fixed.** Test: `WidgetFidelityTest::testThresholdSuffixesAreReadAsZabbixDoes`. |
| F7 | Low | **Numbers at a unit boundary** ("1000ms", "59s 1000ms", "1000 KW") and values no date or duration can hold (shown as 1970 or 00:00:00). | **Fixed.** Test: `testNumbersNearAUnitBoundaryAndOutOfRange`. |
| F8 | Low | Hosts page: the *Not available* card counted mixed hosts, its link listed only unavailable ones. | **Fixed.** |
| F9 | Low | Item value widget: in a narrow widget the value was cut off. | **Fixed** (made smaller to fit, as Zabbix). Checked in the browser. |
| F10 | Low | Chart axis with date format `Y-m-d` over more than two days: "-12-26". | **Fixed.** |
| F11 | Low | Find Endpoints: *Open in User Mappings* used the wrong parameter and opened an empty form. | **Fixed.** |
| F12 | Low | Dark mode detection ran on every animated frame of a template that animates styles. | **Fixed** (at most twice per half second). |
| F13 | Low | An older package could be installed over a newer one; 1.6.x cannot read the token stored by 1.7.0. | **Fixed for 1.7.1 and later packages** (`preflight()`); the check runs in the package being installed, so 1.7.0 and older are not stopped. Run live. |

## Reported, not changed

| Item | Why |
|---|---|
| A token that is no longer a Super admin returns a partial user list: visitors not in it become *Not found* (fails closed; admin-made links need Confirm afterwards). | Integration Settings and Find Endpoints already warn about such a token. |
| Two Joomla users matching the same Zabbix user in the same instant can both be linked (no unique index on the Zabbix user id; a window of milliseconds; not reproduced). | A unique index would refuse links administrators make on purpose (two Joomla accounts, one Zabbix user). |
| *Rematch* replaces a link an administrator made when no automatic match is found. | An explicit administrator action. |
| Whole numbers above 2^53 are rounded; template names are shown to everyone who may read the host; an open dashboard keeps the session alive. | Documented in README *Limitations*. |
| Load: a graph reads every data set before it keeps 20 series; Top hosts makes one `item.get` per column; history is limited to 100 000 rows per value type. | Author-controlled, bounded by the transport limits; no change without measurements on a real Zabbix. |
| Menu option *Users may switch dashboard = No* hides the list; it does not stop a user from opening another dashboard they may see by its address. | By design (permissions are Zabbix's); now known. |
| Theme detection reads `rgb()` colours only; a page background given only as `oklch()` or as an image is not recognised. | Not reproduced; the *Dark mode* setting overrides detection. |
| In narrow widgets the pie legend wraps tightly and wide tables scroll sideways. | Cosmetic. |
| Pre-existing light-mode contrast (System information green, tag text, input borders) is below WCAG AA. | Light mode was to stay unchanged in 1.5.0; a separate change. |

## Checked and found sound

- **Access**: login, the two Joomla permissions, an active link, then the Zabbix user's rights on
  every page and data request; every host, item, graph and dashboard id from a request or a
  widget is checked before data is read; Deny wins; a trigger needs all its hosts; tag filters;
  dashboard sharing; a widget is looked up only inside the dashboard the user was checked for.
- **Administrator side**: `core.admin` and a CSRF token on every task; no mass assignment; batch
  ids validated; the token re-entry rule could not be bypassed (port, Connect via, letter case,
  default port, trailing dot, IDN, CA file through a symbolic link).
- **Secrets**: AES-256-GCM with a random nonce and bound context; the key id reveals nothing; the
  token is in no form, page, session report, log, audit detail or download.
- **Injection**: bound parameters and quoted names everywhere; LIKE input escaped; ordering
  whitelisted. Every Zabbix value escaped in templates; no `innerHTML`, `eval` or
  `document.write`; links only to Joomla routes or an `http(s)` Zabbix address; colours validated
  before they reach a style.
- **Shared 15-second answers**: keyed by method and exact parameters; they are the token's
  answers, and each user's limits are applied after reading them.
- **Release pipeline**: actions pinned to commits; the build job cannot write; only the publish
  job can, and it runs no repository code; the Joomla download for PHPStan is checksum-verified.

## Tests performed (actually run)

- PHPUnit: 140 tests, 1015 assertions, all passing; the database tests also on PostgreSQL 16.
- PHPStan level 6 against Joomla 6.0.0: no errors. phpcs (PSR-12): no errors. `php -l` on every
  PHP file, `node --check` on every script.
- Package 1.7.1 built and verified; `changelog.xml` starts with 1.7.1.
- The live test above, on 1.7.0 and again on 1.7.1, including the identity fix (the same user id
  answering with another name: the user got the *suspended* page, the audit entry was written).

## Not performed

- **A real Zabbix server**: the API was simulated from the documentation and the release/7.4
  source, so a difference between the two would not have been seen.
- **MySQL/MariaDB** locally (CI runs the database tests on MySQL).
- Joomla versions after 6.0.0, templates other than Cassiopeia, browsers other than Chromium.
- Load with thousands of hosts or problems.
