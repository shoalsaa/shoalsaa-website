=== ShoalsAA Site Report ===
Requires at least: 7.1
Tested up to: 7.1
Requires PHP: 8.4
Stable tag: 0.4.0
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

Version 0.2.0 adds the inventory to both reports: WordPress, PHP and MySQL
versions, the theme, every plugin (version, active, auto-update) including
must-use plugins, the changes since that report's own snapshot, and the
pending updates WordPress last found. The daily and monthly reports keep
separate snapshots, so the monthly changes cover the whole month.

Version 0.3.0 adds the WPvivid backup status to both reports: schedule
(enabled, recurrence, next backup) and the last backup's time, type and
result, in the site time zone. A failed last backup or a disabled schedule
is flagged in an ATTENTION block at the top of both reports. Archives are
never opened or verified.

Version 0.4.0 adds usage to the monthly report, for its reporting period:
whole days in the site time zone, from the day of the previous scheduled
monthly report to the end of the day before this one (the first run starts
on the 1st of the month). Manual sends do not move the start of the period.
Burst visitors, pageviews, sessions and top pages come from Burst's own
statistics code. Cloudflare unique visitors, requests, cached share, data
served and threats come from one read-only GraphQL query, using the
credentials App for Cloudflare stores; Cloudflare counts whole days in UTC.
A source that cannot be read is reported as not checked.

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
4. The first run of each report says no earlier snapshot was available.
   Send it again: the changes section should say "None." Change something
   (update or deactivate a plugin) and send the daily report: the change is
   listed there, and the monthly report still compares with its own
   snapshot.
5. Compare the backup section with WPvivid Backup → Backup & Restore
   (WPvivid shows UTC; the report shows site time). A disabled schedule
   must appear as a WARNING at the top of both reports.
6. In the monthly report, compare the Burst figures with the Burst
   statistics page set to the same custom date range, and the Cloudflare
   figures with the Cloudflare dashboard for the same UTC days.
7. Deactivate the plugin and check that both cron events are gone (for
   example with WP Crontrol).

== Changelog ==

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
