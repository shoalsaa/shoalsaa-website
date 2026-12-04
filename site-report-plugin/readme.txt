=== ShoalsAA Site Report ===
Requires at least: 7.1
Tested up to: 7.1
Requires PHP: 8.4
Stable tag: 0.1.0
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

Version 0.1.0 is the skeleton: scheduling, the admin page and email
delivery. The reports hold only their header (site URL and time) until the
report sections are built.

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
   (http://localhost:8025), starting with the local site URL.
4. Deactivate the plugin and check that both cron events are gone (for
   example with WP Crontrol).

== Changelog ==

= 0.1.0 =
* Skeleton: daily and Sunday WP-Cron events at local times, admin page
  with manual send buttons, plain-text email delivery.
