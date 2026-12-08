# Plugin source

The site-report plugin, built from `docs/site-report-plugin-design.md`.
Local Docker first, then dev; nothing goes on the live site until the
webservant has tested it on dev and approved it.

| File | Purpose |
| --- | --- |
| `shoalsaa-site-report.php` | Plugin header, constants, activation and deactivation. |
| `includes/class-shoalsaa-site-report-scheduler.php` | WP-Cron events at local times; last-Sunday check. |
| `includes/class-shoalsaa-site-report-reports.php` | Builds and sends both reports. |
| `includes/class-shoalsaa-site-report-inventory.php` | Collects and formats the inventory and pending updates. |
| `includes/class-shoalsaa-site-report-snapshots.php` | Daily and monthly snapshots; change detection. |
| `includes/class-shoalsaa-site-report-backup.php` | WPvivid backup schedule status and alerts. |
| `includes/class-shoalsaa-site-report-usage.php` | Monthly reporting period, Burst and Cloudflare usage. |
| `includes/class-shoalsaa-site-report-mailer.php` | Recipient and `wp_mail` sending. |
| `includes/class-shoalsaa-site-report-admin.php` | Tools → Site Report page with the manual send buttons. |
| `uninstall.php` | Removes the plugin's own options (including snapshots) and cron events on delete. |
| `readme.txt` | Installation and testing notes. |

This README is not shipped (`site-report-plugin-to-zipfile.ps1` leaves it
out of the ZIP). See
`local-model/build-brief.md` for the build chunks, and `docker/README.md`
for the local Docker test site.
