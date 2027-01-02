# ShoalsAA Site Report Plugin

Design Document

District 1, Area 1 AA — shoalsaa.org

15 November 2026 — Prepared for Rob, District 1 Web-Committee Chair
20 November 2026 -- revised, eliminate phasing, implement as totally contained in the plugin,no inbound endpoints exposed to the outside world.
27 November 2026 -- test target changed to <https://dev.shoalsaa.org> (replacing test.shoalsaa.org); plugin files reach it through the automated deploy in `docs/deploy.md`.
8 December 2026 -- plugin files reach dev and live as a release ZIP uploaded by hand in WP Admin (`docs/deploy.md`); the SSH deploy workflow is removed.
27 November 2026 -- no phase 2 plan, just a plugin for the website to generate 2 reports and email them on a schedule to <webservant@shoalsaa.org>
27 November 2026 -- this document is now the build specification; monthly usage covers an exact reporting period; schedule times use the site time zone; "read-only" defined (§7); approvals belong to the webservant office; §2 Scope added.
2 December 2026 -- Cloudflare usage to be built from daily figures (Rob's change). Code review of App for Cloudflare 1.10.1.2, Burst Statistics 3.7.5 and WPvivid 0.9.140 against the restored local copy of live data: Appendix C gives the verified data sources and the implementation design for all three. App for Cloudflare stores no analytics in WordPress, so the daily figures come from Cloudflare's own daily records (C.1; Option A confirmed by Rob the same day).
2 December 2026 -- test.shoalsaa.org is still in use (small changes such as a new or edited page); dev.shoalsaa.org is for changes that could break the site and for redesigns. The plugin reports from all three sites; Cloudflare Option A confirmed (C.1).
5 December 2026 -- C.3: a backup-history entry for the same task ID settles the last backup's result before the status table applies (Rob's decision), so a finished backup whose message stayed "running" is not reported as failed.
Status: build specification. `local-model/build-brief.md` turns it into build steps; where the two differ, this document wins.

## 1. Purpose

**Daily inventory email.** runs daily at 08:00 and emails a short factual inventory to <webservant@shoalsaa.org> — WordPress / PHP / MySQL / theme / plugin versions, what changed since the previous day, updates pending, and the WPvivid backup schedule status. The same backup status is included in the monthly report. A failed last backup prompts immediate attention; a disabled backup schedule is a warning in both reports. No manual updates and no WPvivid archive or restore verification.

**Monthly status report.** Fires every Sunday at 07:00 and runs only on the last Sunday of the month (first real run: Sunday 29 November 2026). A brief plain-text email to <webservant@shoalsaa.org> contains Cloudflare and Burst usage for the reporting period, changes and updates from the prior month, current versions, and the same WPvivid backup schedule status included in the daily report.

- **Reporting period.** Monthly Cloudflare and Burst figures cover an exact period: from the previous monthly report's run up to the morning of this run (for the first run, from 00:00 on the first day of that month). In practice the period is whole days in the site time zone: from the date of the previous monthly run through the day before this run, so consecutive reports neither overlap nor leave a gap (Appendix C.4). The report states the start and end dates. Figures need not be exact to the minute or visit. If a source can only return a rolling window, the report gives that window's dates and says plainly that it is not the exact period.

- **Time zone.** All schedule times (08:00 daily, 07:00 Sunday) and report dates use the site's WordPress time zone (Settings → General), America/Chicago on the district sites.

- Every report states the origin site's own URL at the top, so the recipient can tell which site sent it — live: <https://www.shoalsaa.org>; test (small changes): <https://test.shoalsaa.org>; dev (changes that could break the site, redesigns): <https://dev.shoalsaa.org>. The URL is that of the site the report was generated from, never a hardcoded live-site URL.

- Reports go to <webservant@shoalsaa.org>, the district webservant mailbox, which is meant to move with the office when it changes hands — not to any individual's personal email.

## 2. Scope

In scope: one self-contained WordPress plugin that collects the data in §4, builds the daily and monthly plain-text emails, and sends them on its own WP-Cron schedule.

Out of scope:

- Changes to site pages or other content edits.
- PDF, Word, or other attachments. The monthly report is plain email text, like the daily report; no attachment or PDF library is needed.
- Inbound endpoints of any kind: no REST routes, WordPress Abilities, or MCP Adapter integration. If external reporting is revisited, it is a separate design.
- Installing, updating, activating, or configuring anything on the site (see "Read-only" in §7).
- Verifying or restoring WPvivid backup archives.

## 3. Architecture at a glance

[Site Report plugin on shoalsaa.org]  →  [WP-Cron]  →  [wp_mail via Post SMTP]  → <webservant@shoalsaa.org>

The plugin collects data from within WordPress, builds the daily and monthly plain-text emails, and mails the result to <webservant@shoalsaa.org>.

## 4. What the plugin collects

Every item below is data the reports are expected to contain is read from inside WordPress instead of from WP Admin screens. The WordPress source column names the API the plugin will use; where the source is not yet confirmed on the test site, the table says so — the build must verify those rows before relying on them.

| Data the reports need | WordPress source | Notes |
| --- | --- | --- |
| Site identity (site URL) | home_url() / site_url() | Printed at the top of every report, so the recipient can tell which site sent it. Live site: <https://www.shoalsaa.org>. |
| WordPress version | get_bloginfo('version') | Currently 7.2. |
| PHP version | phpversion() | Currently 8.4.29. |
| MySQL / server version | $wpdb->db_version() | Currently 8.4.13. |
| Active theme and version; for a child theme, its parent theme and version too | wp_get_theme(); wp_get_theme()->parent() for the parent (false when the theme has no parent) | Currently the Kadence Child 1.0.0 theme, an empty pass-through kept for any site-specific theme code. For a child theme the report names both, e.g. "Kadence Child Version 1.0.0 using Kadence Version x.y.z", so parent theme updates show up; a theme without a parent is reported by its own name and version. Parent version still to be read on dev. Added at Rob's request, 5 Dec 2026 (PR #9 review). |
| All plugins: name, version, active/inactive, auto-update status | get_plugins(), is_plugin_active(), 'auto_update_plugins' option, plus Burst's low-traffic list (options 'burst_low_traffic_auto_update_plugins' and 'burst_options_settings') while Burst is active; get_mu_plugins() for must-use | 14 regular plugins (13 active, 1 inactive) plus must-use Burst REST API Optimizer 1.3.0, as of 15 Nov 2026. |
| Updates pending (core, plugins, themes) | wp_get_update_data() / update transients | Counts and available versions; empty when nothing is pending. |
| Burst usage (visitors, pageviews, sessions, top pages, date range) | Burst's own PHP query class, `\Burst\Admin\Statistics\Statistics_Data` (`get_data()` and `get_datatables_data()`) — verified 2 Dec 2026, design in Appendix C.2 | Burst 3.7.5. Run against the restored live data, this class gives exactly the figures recorded from Burst's screens (16 Oct–14 Nov 2026: 346 visitors, 897 pageviews — the "Last 30 days" widget reading in Appendix A). No hand-written SQL against Burst tables. Re-check on dev in Stage 2. |
| WPvivid backup status (version, schedule, last/next backup, last result) | WP-Cron event `wpvivid_main_schedule_event`, option `wpvivid_schedule_setting`, WPvivid's own table `{base_prefix}wpvivid_options` (row `wpvivid_last_msg`), option `wpvivid_backup_reports` — verified 2 Dec 2026, design in Appendix C.3 | WPvivid 0.9.140. Backup Schedule is Enabled; server time, recurrence, last backup 13 Nov 2026 14:50 UTC (Succeeded), and next backup Monday 30 Nov 2026 00:02 UTC are included in both reports without archive or restore verification. A failed last result is prominent notification in the daily report and remains in the monthly report. A disabled schedule is labeled WARNING in both reports. WPvivid's screens show times in UTC; the reports show site time with UTC in brackets. Re-check on dev in Stage 2. |
| Changes since last report (version moves, plugins added/removed) | Two plugin-kept snapshots (WordPress options): a daily snapshot and a monthly snapshot | The daily report diffs against the daily snapshot, then replaces it. The monthly report diffs against the monthly snapshot (saved by the previous monthly report), then replaces it; the daily run never touches the monthly snapshot, so the monthly diff covers the whole month. When a snapshot does not exist yet (first run), or was copied from another site by a DreamHost import (Appendix C.5), the report says no earlier snapshot was available and saves the baseline. A manual (admin-button) run compares with the same snapshot as its scheduled report but never saves or replaces it (changed 2 January 2027). This replaces the external changes log for version changes. |
| Cloudflare usage (Unique visitors, Total requests, Percent cached, Data served, Data cached, Threats) | Cloudflare's daily analytics records (GraphQL `httpRequests1dGroups`), read with the zone ID and API token that App for Cloudflare stores in the `app_for_cf` option — design in Appendix C.1. **App for Cloudflare stores no snapshots or statistics in the WordPress database** (verified in its code and in the restored live database, 2 Dec 2026). | Daily figures summed over the days of the reporting period; unique visitors are taken from Cloudflare's period total, because daily uniques cannot be added together. The report states how many days Cloudflare returned out of how many in the period. Figures cover every proxied hostname in the zone (www, dev, test), not just the reporting site. Replaces Rob's earlier 2 Dec 2026 wording ("App for Cloudflare stored snapshots"); Option A confirmed by Rob 2 Dec 2026 (C.1). |

## 5. Scheduling

WP-Cron email from the plugin itself. The plugin should register its own WP-Cron events and email the report with wp_mail (Post SMTP is already installed and handles delivery). Caveats, all already accepted in principle:

- By default, WordPress checks for due WP-Cron events during site requests, so a report event may run late—often after the next request. More reliable timing requires a server or hosting cron.

- WordPress has no built-in monthly interval. The plugin registers a custom interval and checks for the last Sunday itself.

- Schedule times are in the site's WordPress time zone (§1), not UTC. Schedule events from local times, so the 08:00 and 07:00 runs do not shift by an hour when daylight saving time starts or ends.

- Provide buttons on the plugin admin page for triggering each report, will need these during development and testing.

## 6. Email content

- Every report states the origin site's own URL at the top — the URL of the site the report was generated from, not always the live site — so the recipient can tell whether it is a test-site report or a live report (decided 15 November 2026).

- Numbers are never invented. If a data source cannot be reached, the report says so plainly and states what could not be checked.

## 7. Security and succession

- Read-only by design. The plugin never changes any site content, settings, users, themes, or other plugins, and never installs, updates, or activates anything. Its only writes are to its own data: its WordPress options (the daily and monthly inventory snapshots, its version, and its settings such as the recipient address, scheduled execution times) and its own WP-Cron events.

- No secrets in code. The plugin ships with no passwords, keys, or tokens.

- Local Docker first, then dev. All development and testing happens on the local Docker site, then dev.shoalsaa.org. Plugin files reach dev only as a release ZIP built by CI and uploaded by hand in WP Admin (`docs/deploy.md`). Nothing is installed on the live site until the webservant has tested it on dev and approved it.

- Code storage. The plugin source is district property. Its canonical home is the District 1 GitHub repository <https://github.com/shoalsaa/shoalsaa-website>.

## 8. Testing plan

Testing proceeds in two stages. Complete and pass Stage 1 before installing
the plugin on `dev.shoalsaa.org`. The live site is not touched unless the
webservant later explicitly approves it.

Branching and merge: CI does not run Stage 1. Develop on a branch, run
Stage 1 from that branch, and merge to `main` only after Stage 1 passes;
then tag a release, whose ZIP is what goes on dev (see `docs/deploy.md`,
"Order of work").

### Stage 1 — local Docker site (basic integration)

Use the local WordPress environment documented in `docker/README.md`.
Configure Post SMTP to deliver only to Mailpit.

1. Install and activate the plugin. Confirm clean activation, no new Site
   Health issues, and no PHP errors in the debug log.
2. Verify daily and last-Sunday monthly schedules are registered, and use
   the admin buttons to trigger both reports.
3. Confirm both messages arrive in Mailpit, include the local site's own
   URL, and contain the expected report sections. Check the monthly email's
   reporting period and the same WPvivid status fields as the daily email.
4. Exercise key status behavior: failed last backup is prominent in the
   daily email; disabled backup schedule is labeled WARNING in both emails.
5. A bare local install does not contain production data. Install local
   copies of Burst and WPvivid when needed for integration checks. Verify
   unavailable-data handling when a plugin, Cloudflare credential, or API
   is absent. Treat local results as workflow and formatting checks, not as
   confirmation of production figures.

### Stage 2 — `dev.shoalsaa.org` (data verification)

Proceed only after Stage 1 passes. Sign in as `districtone`; do not test on
the live site.

1. Merge the branch to `main` (only after Stage 1 passes), tag a release,
   and upload the release ZIP in WP Admin (`docs/deploy.md`). Activate it. Confirm clean activation, Site Health,
   and debug log.
2. Compare inventory, updates, Burst statistics, and WPvivid schedule/last/
   next-backup fields against the corresponding WordPress admin screens.
   Verify warning and failed-backup behavior with available test data.
3. Confirm the App for Cloudflare token can read zone analytics, trigger
   the monthly report, and compare its Cloudflare figures for the
   reporting period against the Cloudflare dashboard (Appendix C.1,
   "Stage 2 checks").
4. Trigger both reports and inspect delivery, origin URL, data, warnings,
   and the monthly reporting period. Confirm missing or unreachable data
   is identified rather than guessed.

Only consider live-site installation after all staging checks pass and the
webservant explicitly approves it.

## 9. Risks and unknowns

1. PDF/TCPDF is out of scope. The monthly report uses plain email text, removing the dependency on the 12 Step Meeting PDF Generator plugin and any bundled PDF library.

## Appendix A — Verified facts this design rests on

All checked 15 November 2026 unless dated otherwise. Nothing here is assumed.

- WordPress 7.1.5 (Nov 20 2026), PHP 8.4.27, MySQL 8.4.11, Kadence Child 1.0.0; 14 regular plugins (13 active, 1 inactive) plus must-use Burst REST API Optimizer 1.3.0.

- Cloudflare dashboard widget: Day / Week / Month / Year only, no custom range; Month is a rolling last 30 days (16 October–14 November when checked 15 November 2026: 22.25k visitors, 453.35k requests, 36.57% cached, 4 GB served, 23k threats); the Year button does not refresh the widget, likely because there is not yet a years data).

- Burst widget: Today / Yesterday / Last 7 / 30 / 90 days, no custom range; Last 30 days showed 346 visitors, 897 pageviews. Exact period figures (16 October–15 November 2026: 354 visitors, 902 pageviews, 570 sessions) come only from the Burst statistics page, which allows a custom range.

- WPvivid 0.9.140: Backup Schedule is Enabled; schedule Monthly; last backup 13 November 2026 14:50 (Succeeded); next backup Monday 30 November 2026 00:02. WPvivid displays these times in UTC (confirmed 2 December 2026 from its code and stored timestamps). The report reads this status only; it does not verify or restore backup archives.

- Five plugins auto-updated 15 November 2026: Burst 3.7.4 → 3.7.5, EWWW 8.9.1 → 8.9.2, Kadence Blocks 3.9.0 → 3.9.1, MEC 7.38.1 → 7.38.2, Burst REST API Optimizer 1.2.0 → 1.3.0.

## Appendix C — Data sources: verified storage and implementation design

Verified 2 December 2026 by reading the installed plugin code (App for
Cloudflare 1.10.1.2, Burst Statistics 3.7.5, WPvivid Backup 0.9.140) and
running read-only queries against the local Docker site, which holds a
restore of live data taken 28 November 2026 (`docker/restore-log.md`).
Stage 2 on dev must still confirm each source against the admin screens.

This appendix replaces the "Verified data sources" notes in
`local-model/build-brief.md`. Where they differ, this appendix wins.

Rules that apply to all three sources:

- **Read only.** Only `get_option()`, WP-Cron lookups, the other plugins'
  read methods named below, plain `SELECT`s, and one outbound HTTPS read
  to Cloudflare. Never call another plugin's code that can write. C.3
  names one such method that looks read-only but is not.
- **Guard every source.** Before using a source, check that its plugin is
  active (`is_plugin_active()`) and that each class and method you call
  exists (`class_exists()`, `method_exists()`). Wrap each collector in
  `try { … } catch ( \Throwable $e )`. If anything fails, that report section
  says "not checked" with a short reason and the plugin version. The rest
  of the report still goes out.
- **No secrets leave the server.** Credentials are read at run time and used
  only in the outbound request header. They are never logged, emailed,
  stored in the plugin's own options, or included in an error message.
- **One collector class per source**, each returning a plain array, for
  example `[ 'ok' => true, 'data' => [...] ]` or
  `[ 'ok' => false, 'reason' => '...' ]`. The email builders format these
  arrays and never call other plugins themselves, so the unit tests in
  Chunk 6 can feed in fixed arrays.

### C.1 Cloudflare (via App for Cloudflare's stored settings)

**What App for Cloudflare stores (verified).** One option, `app_for_cf`
(a serialized array in `wp_options`). The keys this plugin needs:

| Key | Meaning | On live (restored copy) |
| --- | --- | --- |
| `cfZoneId` | Cloudflare zone ID | set (zone `shoalsaa.org`) |
| `cfZone` | zone name | `shoalsaa.org` |
| `cloudflareAuth` → `token` | API token (bearer) | set |
| `cloudflareAuth` → `email`, `api_key` | legacy global-key login (fallback) | not set |

App for Cloudflare stores **no analytics, snapshots or history**. Its
dashboard widget (Day / Week / Month / Year) sends a live GraphQL request
to Cloudflare every time it loads (`actionStats` in
`Admin/Controller/Cloudflare.php` →
`Repository\Cloudflare::getGraphQLZoneAnalytics()` →
`Api\Cloudflare::getGraphQLZoneAnalytics()`), and nothing is saved. The
code has an "exact date / rebuilding daily stats" path, but nothing in
the WordPress plugin calls it. Its only transients are
`app_for_cf_last_error` and `acf_int`, which hold no statistics.
Searching the database confirms there is no table and no option holding
Cloudflare figures.

The "daily snapshots" therefore exist only at Cloudflare. They are
Cloudflare's daily analytics records, the `httpRequests1dGroups` dataset,
one row per UTC day. App for Cloudflare's widget reads the same dataset
for its Week, Month and Year views.

**Decided 2 December 2026 (Rob): Option A.** The monthly run makes one
read-only GraphQL request for the reporting period and sums the daily rows
Cloudflare returns. It needs no storage, has no gaps if a daily run is
missed, and matches App for Cloudflare's widget. The option not taken was
to have each daily run save the previous day's figures in the plugin's own
option.

**Request.** Make a single `wp_remote_post()` call; do not use
App for Cloudflare's classes. Using them would tie this plugin to a
vendor's internal API, and its request methods can throw "printable"
exceptions meant for admin screens.

- URL: `https://api.cloudflare.com/client/v4/graphql`
- Headers: `Content-Type: application/json` and
  `Authorization: Bearer <cloudflareAuth.token>`. If there is no token but
  both `email` and `api_key` are set, send `X-Auth-Email` and `X-Auth-Key`
  instead, as App for Cloudflare does. If neither is set, Cloudflare is
  "not checked: App for Cloudflare has no Cloudflare login saved".
- Timeout: 20 seconds. Make no retries inside one run.
- Body (JSON): `operationName`, `query` and `variables`, as below. The
  `string` variable types follow App for Cloudflare's working query.

```graphql
query SiteReportZoneTotals($zoneTag: string, $since: string, $until: string) {
  viewer {
    zones(filter: {zoneTag: $zoneTag}) {
      totals: httpRequests1dGroups(limit: 1, filter: {date_geq: $since, date_lt: $until}) {
        uniq { uniques }
      }
      days: httpRequests1dGroups(orderBy: [date_ASC], limit: 40, filter: {date_geq: $since, date_lt: $until}) {
        dimensions { date }
        uniq { uniques }
        sum { requests cachedRequests bytes cachedBytes threats pageViews }
      }
    }
  }
}
```

- Variables: `zoneTag` = `cfZoneId`. `since` = first day of the reporting
  period. `until` = the day after the last day of the period (exclusive),
  i.e. the date of the run. Both are `Y-m-d` (C.4).

**Response handling.**

- If the HTTP status is not 200, or the body is not JSON, or `errors` is
  not empty, or `data.viewer.zones` is empty: report "not checked" with
  the HTTP status and the first error message. Error messages must never
  echo the request headers.
- `days`: sum `requests`, `cachedRequests`, `bytes`, `cachedBytes`,
  `threats` and `pageViews` over the returned rows. Count the rows.
- `totals[0].uniq.uniques` is the period's unique visitors. Do **not** sum
  the daily uniques, because the same visitor on two days would count
  twice. App for Cloudflare does the same (`prepareGraphQLZoneAnalytics()`,
  "they can span multiple timeslots").
- Percent cached = `cachedBytes / bytes × 100`, rounded to 2 decimals (0 when
  `bytes` is 0). This is App for Cloudflare's formula, which counts bytes
  rather than requests, so it matches the 36.57% widget reading in
  Appendix A.
- Days available: when fewer rows come back than there are days in the
  period, say so ("Cloudflare returned 24 of 28 days"). Never fill in
  missing days.

**Report lines (monthly email only).**

```text
CLOUDFLARE (zone shoalsaa.org, all hostnames) — 29 Nov 2026 to 26 Dec 2026, 28 of 28 days
  Unique visitors   21,904
  Total requests    441,230
  Percent cached    36.57% (by data)
  Data served       4.02 GB
  Data cached       1.47 GB
  Threats           22,815
  Cloudflare counts days midnight to midnight UTC (6 pm to 6 pm Chicago time in winter).
```

The figures above only show the layout; they are not real data. Format
bytes in binary units (1 GB = 1024³ bytes) and say so in `readme.txt`.

**Facts to know when testing.**

- **Which hostnames are counted.** The figures are totals for the whole
  `shoalsaa.org` zone. They include every hostname whose DNS record is
  proxied through Cloudflare (orange cloud); DNS-only (grey cloud)
  hostnames never pass through Cloudflare and are not counted. Checked in
  public DNS on 2 December 2026: `shoalsaa.org`, `www.shoalsaa.org`,
  `dev.shoalsaa.org` and `test.shoalsaa.org` all resolve to Cloudflare
  proxy addresses, so all four are counted.
- The daily dataset (`httpRequests1dGroups`) has no hostname field, so this
  request cannot split the figures by site. Reports from live, test and dev
  therefore show the same Cloudflare figures. The heading says
  "all hostnames" so nobody reads them as per-site. A per-hostname split
  would need Cloudflare's "adaptive" dataset, whose retention on this plan
  is unverified; it is not in scope.
- The local Docker site gets its Cloudflare figures the same way as the
  real sites. The restore copied App for Cloudflare's `app_for_cf` option,
  with the zone ID and the live token, into the local database. The
  plugin reads that option and sends the same request from the container
  to `api.cloudflare.com`, so a local report shows the real zone-wide
  figures. Visits to `localhost:8080` never pass through Cloudflare and
  are not in them. A local Stage 1 run therefore makes a real, read-only
  request against the live zone. That is harmless, but anyone who must not reach Cloudflare
  from a laptop should clear `cloudflareAuth` in the local database only.
- Retention: the Month view in App for Cloudflare (30 days) works on this
  plan, so a period of up to 35 days is expected to work. Stage 2
  confirms it.
- `threats` is the field App for Cloudflare reads. If Cloudflare returns 0
  while the dashboard shows threats, report the figure as returned and
  record the difference in the Stage 2 notes. Do not use a different
  source.

**Stage 2 checks.** Run on dev. Trigger the monthly report. In the
Cloudflare dashboard, set Analytics → Traffic to the same dates. Requests,
data served and cached data should match within rounding. Unique visitors
should be close; Cloudflare's own screens round them. Also confirm the
token has "Zone → Analytics → Read". App for Cloudflare's token template
includes it.

### C.2 Burst Statistics

**What Burst stores (verified).** Raw hits are in `{prefix}burst_statistics`,
one row per pageview, with a Unix `time`, `page_url`, `session_id` and
`uid_id`. Sessions are in `{prefix}burst_sessions` (`start_time`, `bounce`,
`host`, …). Visitor sets per day are in `{prefix}burst_visitor_bitmaps`.
Visitors, pageviews and sessions are **computed at query time**. No table
holds totals. There is no `burst_daily` table in 3.7.5; the build brief's
note about one is out of date.

**Read path: Burst's own query class, not hand-written SQL.**
`\Burst\Admin\Statistics\Statistics_Data` (file
`includes/Admin/Statistics/class-statistics-data.php`). This is the code
behind Burst's statistics page. Its access check, `has_admin_access()`,
lets WP-Cron and WP-CLI through, and it also passes for a signed-in
administrator using the admin buttons. Two read-only calls:

```php
$burst  = new \Burst\Admin\Statistics\Statistics_Data();
$totals = $burst->get_data( array( 'visitors', 'pageviews', 'sessions' ), $start, $end, array() );
$pages  = $burst->get_datatables_data(
    array(
        'date_start' => $start,
        'date_end'   => $end,
        'metrics'    => array( 'page_url', 'pageviews' ),
        'group_by'   => array( 'page_url' ),
        'limit'      => 10,
        'id'         => 'pages',
    )
);
// $totals: [ 'visitors' => int, 'pageviews' => '897', 'sessions' => '566' ] — cast all to int.
// $pages['data']: list of [ 'page_url' => '/meetings/', 'pageviews' => '245' ].
```

- `$start` is 00:00:00 on the first day of the period and `$end` is
  23:59:59 on the last day, both in the site time zone. Build them with
  `new DateTimeImmutable( 'Y-m-d 00:00:00', wp_timezone() )`.
- Pass no filters. Burst's screens count bounced visits by default, and
  passing no filters does the same.
- **Proven on the restored live data.** 16 Oct–14 Nov 2026 gives 346
  visitors and 897 pageviews, exactly the "Last 30 days" reading recorded
  on 15 Nov (Appendix A). 16 Oct–15 Nov gives 365 / 937 / 598; the figures
  recorded during the morning of 15 Nov (354 / 902 / 570) sit between the
  two, as expected. Top pages for 16 Oct–14 Nov: /meetings/ 245, / 240,
  /events/ 70.
- A hand-written `COUNT` over the same tables gave 1–3% more visitors and
  pageviews, because Burst applies rules of its own. So there is no SQL
  fallback: if the class or a method is missing (for example after a
  Burst update renames it), Burst is "not checked: Burst's statistics
  interface was not found (Burst version number)".
- Burst does not track administrators (`user_role_blocklist`), so testing
  while signed in adds no hits.

**Report lines (monthly email).** Visitors, pageviews and sessions for the
period, then the top 10 pages by pageviews. Burst is not in the daily
email; §1 lists usage only for the monthly report.

**Stage 2 checks.** On dev, open Burst → Statistics with a custom range
set to the report's dates. Visitors, pageviews, sessions and the top-pages
list should match exactly.

### C.3 WPvivid Backup

**What WPvivid stores (verified).**

| Data | Where | Notes |
| --- | --- | --- |
| Schedule enabled, recurrence, next run | WP-Cron event `wpvivid_main_schedule_event`: `wp_get_schedule()` and `wp_next_scheduled()` | WPvivid itself treats the cron event as the truth: no event means "disabled" (`WPvivid_Schedule::get_schedule_ex()`). |
| Schedule settings | option `wpvivid_schedule_setting` | `enable`, `type` (recurrence key), `start_time`, `backup` → `backup_files` (`files+db`, `db`, `files`), `local`, `remote`. |
| Last backup | **own table** `{$wpdb->base_prefix}wpvivid_options`, row `option_name = 'wpvivid_last_msg'` (serialized). Older WPvivid versions kept it in `wp_options`. | `id`, `status` → `str` (`completed`, `error`, `cancel`, `running`), `start_time`, `run_time`, `timeout` (time of last activity), `error`. |
| Backup history | option `wpvivid_backup_reports` | Keyed by task ID: `backup_time` (Unix) and `status` text (`Succeeded`, `Failed, <error>`, `Canceled`). Live history ends with 11 Nov and 13 Nov 2026 Succeeded. |
| Version | `get_plugins()` entry `wpvivid-backuprestore/wpvivid-backuprestore.php` | 0.9.140. |

The recurrence keys are WPvivid's custom intervals: `wpvivid_12hours`
(every 12 hours), `wpvivid_daily`, `wpvivid_weekly`, `wpvivid_fortnightly`,
and `wpvivid_monthly`. Monthly is a fixed 30 days (2,592,000 s), not a
calendar month, so the next date drifts. For any other key, use
`wp_get_schedules()[ $key ]['display']`.

**Read path.**

1. `$enabled = ( false !== wp_get_schedule( 'wpvivid_main_schedule_event' ) )`,
   `$next = wp_next_scheduled( 'wpvivid_main_schedule_event' )`, and
   `$setting = get_option( 'wpvivid_schedule_setting', array() )`.
   If the setting says `enable` but there is no cron event, show a
   WARNING: "the schedule is switched on in WPvivid but no backup is
   queued in WP-Cron; backups will not run".
2. Last backup: check that the table exists with
   `$wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) )`, then
   ``$wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM `{$table}` WHERE option_name = %s LIMIT 1", 'wpvivid_last_msg' ) )``
   and `maybe_unserialize()`. If there is no table or no row, fall back to
   `get_option( 'wpvivid_last_msg' )`.
   **Do not call `WPvivid_Option::get_option()` or
   `WPvivid_Setting::get_last_backup_message()`.** They look read-only, but
   `WPvivid_Option::ensure_table()` runs `CREATE TABLE` when the table is
   missing, which breaks the read-only rule in §7.
3. History: `get_option( 'wpvivid_backup_reports', array() )`. Use it for
   two things: the result of the last backup when the history holds an
   entry for the same task ID (see "Last-result mapping"), and the most
   recent `Succeeded` entry when the last backup did not succeed.
4. Never read WPvivid's remote-storage or token options:
   `wpvivid_upload_setting`'s remote entries, `wpvivid_tmp_remote_options`,
   `wpvivid_api_token` and `wpvivid_saved_api_token`. They hold Dropbox and
   other credentials.

**Last-result mapping.** This deliberately differs from WPvivid in one
case:

| `status.str` | Report shows | Severity |
| --- | --- | --- |
| `completed` | Succeeded | normal |
| `error` | FAILED — `<error text, HTML tags stripped, max 300 chars>` | **failed** |
| `cancel` | FAILED — cancelled | **failed** |
| `running`, last activity (`timeout`) under 2 hours ago | In progress (started …) | normal |
| `running`, last activity 2 or more hours ago | FAILED — did not finish (no activity since …) | **failed** |
| no message | Not found (WPvivid has no record of a backup) | warning |

WPvivid's own screen shows a `running` backup as "Succeeded", even when
the backup has stalled. The report must not repeat that. Expect this
difference in Stage 2.

**History entry first (decided 5 December 2026, Rob).** Before applying
the table, look up the last message's task ID in `wpvivid_backup_reports`.
WPvivid writes that entry when a task ends, so if it exists its result
wins: `Succeeded` → Succeeded; `Failed, <error>` → FAILED with the error;
`Canceled` → FAILED — cancelled. The table applies only when there is no
such entry. Reason: a message can stay `running` after the backup has
finished. The restored local copy's 28 Nov manual backup is one: its
message still says `running`, but its history entry says `Succeeded` and
WPvivid's backup list holds its three archive parts. Without this rule the
report would show a false BACKUP FAILED.

**Severity in the emails (unchanged from §1).** Failed: a block at the very
top of the daily email, before the inventory, starting
`*** BACKUP FAILED ***`, and the result is repeated in the monthly email's
backup section. Schedule disabled: `WARNING: WPvivid backup schedule is
disabled` in both emails. If WPvivid is inactive or missing, the backup
section says "not checked: WPvivid is not active" as a WARNING.

**Times.** WPvivid stores Unix timestamps and its screens display them in
UTC. The report prints site time with UTC in brackets, so the figures can
be checked against WPvivid's screen, for example
`Next backup: Sun 29 Nov 2026 18:02 CST (30 Nov 00:02 UTC)`.

**Report block (identical in daily and monthly).**

```text
BACKUPS (WPvivid 0.9.140)
  Schedule        Enabled — Monthly (every 30 days), files + database, saved locally
  Server time     Wed 2 Dec 2026 08:00 CST (14:00 UTC)
  Last backup     Fri 13 Nov 2026 08:50 CST (14:50 UTC) — Succeeded
  Next backup     Sun 29 Nov 2026 18:02 CST (30 Nov 00:02 UTC)
```

When the last backup did not succeed, add a line
`Last successful   <date> (from WPvivid's backup history)`, or "none on
record".

**Local site.** Scheduled backups are deliberately switched off on the
local Docker copy (`docker/restore-log.md`), so a local run must show the
disabled-schedule WARNING. The stalled `running` record there also tests
the "did not finish" path. To test "Enabled", switch the schedule on in
local WPvivid only, and do not configure remote storage.

**Stage 2 checks.** On dev, compare against WPvivid → Backup & Restore:
schedule status, recurrence and next backup (expect UTC on WPvivid's
screen), and last backup time and result. Do not run or restore a backup
for this check.

### C.4 Reporting period: concrete rule

- Store the time each monthly run starts in the monthly snapshot (a
  `taken_at` Unix timestamp next to the inventory). A separate option is
  not needed.
- Period start date = the local date of the previous snapshot's `taken_at`.
  If there is no monthly snapshot yet, it is the 1st of the current month.
- Period end date = the local date of the day before this run.
- Burst uses 00:00:00 on the start date to 23:59:59 on the end date in the
  site time zone (C.2). Cloudflare uses `since` = start date and `until` =
  run date (exclusive), counted in UTC days (C.1).
- Example: runs on Sun 29 Nov and Sun 27 Dec 2026 give the period
  29 Nov – 26 Dec 2026, and the next period starts on 27 Dec.
- A manual monthly run from the admin button covers the period from the
  previous scheduled run to yesterday. It does not replace the monthly
  snapshot (§4), so it never moves the next period's start (changed
  2 January 2027; before version 0.5.2 it did).

### C.5 Sites refreshed from live (DreamHost import)

Test and dev are brought back in line with www by DreamHost's import
facility. An import copies live's files and database over the site, which
includes this plugin's files, its options (snapshots and settings) and its
WP-Cron events. The plugin must cope with that:

- **Each snapshot records its site.** Save `site_url` (`home_url()`) in both
  snapshots, next to `taken_at`. Before diffing, compare it with the
  current `home_url()`. If they differ, the snapshot was copied from
  another site. Treat it as missing: the report says "The saved snapshot
  came from <https://www.shoalsaa.org> (this site was copied from it); a
  new baseline has been saved." (A manual run says the next scheduled
  report will save it.) It shows no changes list, and the monthly
  period starts on the 1st of the month (C.4). Without this check, the
  first test or dev report after an import would list differences from
  live as changes on test.
- **The origin URL depends on the import rewriting the domain.** Reports
  use `home_url()`, which is correct only if the import replaced
  `www.shoalsaa.org` with the target domain in the database. After the
  first import with the plugin installed, check that the next report from
  test or dev names its own URL.
- **Plugin files follow live.** After an import, test and dev run whatever
  plugin version live has. Until the plugin is approved and installed on
  live, an import removes it from test or dev entirely, files and
  options. On dev, upload the release ZIP under test again after an
  import to put it back (`docs/deploy.md`). Settings
  such as the recipient come across from live; that is intended.
- **Copied data in other plugins.** After an import, test's and dev's Burst
  tables hold live's history up to the import date, so their Burst
  figures for that month mix live visits with their own. WPvivid's
  schedule is copied too, so test or dev may run scheduled backups of
  their own, and the report shows that. Treat usage figures from test and
  dev as test data, never as site statistics.

## Appendix B — Where things live

- This document: `docs/site-report-plugin-design.md` in <https://github.com/shoalsaa/shoalsaa-website>.

- Dev site: <https://dev.shoalsaa.org> (DreamHost-migrated copy of <www.shoalsaa.org>, behind Cloudflare), for changes that could break the site and for redesigns; refreshed from www with DreamHost's import when needed (C.5). Plugin installs: release ZIP uploaded in WP Admin, see `docs/deploy.md`.

- Test site: <https://test.shoalsaa.org>, for small changes (a new or edited page). On 27 November 2026 dev replaced it as the plugin's test target and as the backup source for local restores, but it remains in use and runs the plugin like the other sites. Refreshed from www with DreamHost's import when needed (C.5).

- Live site: <https://www.shoalsaa.org>.
