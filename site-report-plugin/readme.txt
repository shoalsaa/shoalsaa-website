=== ShoalsAA Site Report ===
Requires at least: 7.1
Tested up to: 7.1
Requires PHP: 8.4
Stable tag: 0.5.2
License: MIT

Emails a daily inventory and a monthly status report for this site to the district webservant.

== Description ==

The plugin sends two plain-text emails with wp_mail (delivered by Post SMTP):

* Daily inventory, every day at 08:00.
* Monthly status report, on the last Sunday of the month at 07:00. A
  WP-Cron event fires every Sunday at 07:00 and sends the report only on
  the last Sunday.

Times use the site time zone (Settings → General). Reports go to
webservant@shoalsaa.org. Each report starts with the URL of the site that
sent it.

The plugin is read-only: it writes only its own options and its own WP-Cron
events. The build specification is docs/site-report-plugin-design.md in
https://github.com/shoalsaa/shoalsaa-website.

What the reports contain (design docs/site-report-plugin-design.md, §1,
§4 and Appendix C):

* Both reports: the inventory (WordPress, PHP and MySQL versions; the theme,
  and for a child theme its parent; every plugin with version, active state
  and auto-update; must-use plugins), the changes since that report's own
  snapshot, the pending updates WordPress last found, and the WPvivid backup
  block (schedule, server time, last backup and result, next backup).
* The daily report puts a failed last backup in a *** BACKUP FAILED ***
  block at the very top. Both reports show a WARNING when the backup
  schedule is disabled or WPvivid cannot be read.
* The monthly report adds its reporting period and the usage for it: Burst
  visitors, pageviews, sessions and top 10 pages, and Cloudflare unique
  visitors, requests, percent cached (by data), data served and cached, and
  threats for the whole zone.

Reporting period: whole days in the site time zone, from the date of the
previous monthly snapshot (the 1st of the month when there is none) to the
day before the run.

Reports sent with the buttons compare with the same snapshots but never
replace them, so they do not change what the next scheduled report covers.

Units and times: data sizes are binary units (1 GB = 1024³ bytes).
WPvivid times are shown in site time with UTC in brackets, because
WPvivid's own screens show UTC. Cloudflare counts whole UTC days, and the
report says so.

Sources: Burst's own Statistics_Data class; one read-only Cloudflare
GraphQL request with the credentials App for Cloudflare stores; WP-Cron
and plain reads of WPvivid's options and table (WPvivid's own readers are
never called). A source that cannot be read is reported as not checked.
Snapshots record the site that saved them, so a snapshot copied from
another site by an import starts a new baseline.

== Installation ==

1. The deploy workflow copies the plugin to the dev site; for the local
   Docker site the folder is already mounted.
2. Activate "ShoalsAA Site Report" in Plugins. Activation schedules both
   WP-Cron events.
3. Open Tools → Site Report to see the next run times and to send either
   report now.

Deactivating removes the cron events. Deleting the plugin also removes its
options.

== Testing ==

Stage 1 runs on the local Docker site with Post SMTP sending to Mailpit
(see docker/README.md):

1. Activate the plugin and check the debug log and Site Health.
2. On Tools → Site Report, check that both next run times are shown in the
   site time zone, and that the Sunday check says whether that Sunday is
   the last of the month.
3. Click both buttons and check that both emails arrive in Mailpit
   (http://localhost:8025), starting with the local site URL. Compare the
   inventory and pending updates with Plugins, Themes and Dashboard →
   Updates.
4. Before any scheduled run, a manual report says no earlier snapshot was
   available, and says so again when sent twice. Run the daily cron event
   (for example with WP Crontrol) to save the daily baseline. Change
   something (update or deactivate a plugin) and send the daily report
   twice: both emails list the change. Run the daily cron event: it lists
   the change too, and a manual daily report after it says "None."
5. Compare the BACKUPS block with WPvivid Backup → Backup & Restore
   (WPvivid shows UTC; the report shows site time with UTC in brackets).
   The local copy's schedule is off, so a disabled-schedule WARNING must
   appear near the top of both reports.
6. In the monthly report, compare the Burst figures with the Burst
   statistics page set to the same custom date range, and the Cloudflare
   figures with the Cloudflare dashboard for the same UTC days.
7. Deactivate the plugin and check that both cron events are gone (for
   example with WP Crontrol).

== Changelog ==

= 0.5.2 =
* Fix: a report sent with the admin page buttons replaced the snapshot, so
  the next scheduled report left out earlier changes, and a manual monthly
  report cut short the next reporting period. Only scheduled reports now
  replace the snapshots.

= 0.5.1 =
* Fix: a plugin auto-updated through Burst Statistics' low-traffic clock
  was listed as "auto-update off". It is now "auto-update on
  (low-traffic)", as is every auto-updated plugin while Burst's site-wide
  quiet-period schedule is on.

= 0.5.0 =
* Aligned with design Appendix C: WPvivid's last backup read with a plain
  SELECT (never WPvivid's own readers), stalled backups reported as
  failed, site time with UTC; Cloudflare summed from daily records with a
  days count, percent cached by data, binary units; top 10 Burst pages;
  reporting period from the monthly snapshot; snapshots record their site.

= 0.4.0 =
* Monthly report: reporting period, Burst usage and top pages, and
  Cloudflare zone analytics through App for Cloudflare's credentials.

= 0.3.0 =
* WPvivid backup status in both reports, with an ATTENTION block for a
  failed last backup or a disabled schedule.

= 0.2.0 =
* Inventory in both reports: versions, theme, plugins and must-use plugins,
  and pending updates from WordPress's stored update check.
* Daily and monthly snapshots in separate options; each report lists the
  changes since its own snapshot and replaces it only after the email is
  accepted.

= 0.1.0 =
* Skeleton: daily and Sunday WP-Cron events at local times, admin page
  with manual send buttons, plain-text email delivery.
