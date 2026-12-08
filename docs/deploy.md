# Installing the plugin on dev and live

Revised 8 December 2026. The plugin reaches the sites the ordinary WordPress
way: a ZIP file uploaded in WP Admin. No SSH, no SFTP, no deploy keys and no
GitHub secrets. (Until this date `docs/deploy.md` described an rsync-over-SSH
workflow, `deploy.yml`; it was never set up and has been removed. See
`docs/project-history.md`, 8 December 2026.)

Nothing in this repository changes a site by itself. A person uploads the
ZIP to dev, tests it, and uploads the same ZIP to live only with the
webservant's approval.

## The ZIP

`site-report-plugin-to-zipfile.ps1` (repository root, PowerShell 7) builds
`build/shoalsaa-site-report.zip`:

```text
shoalsaa-site-report.zip
  shoalsaa-site-report/
    shoalsaa-site-report.php
    uninstall.php
    readme.txt
    includes/...
```

- The folder inside the ZIP becomes `wp-content/plugins/shoalsaa-site-report/`
  and is the plugin's identity in WordPress. **Never change it.** A ZIP with a
  different folder name installs a second copy of the plugin beside the first
  instead of replacing it.
- `README.md` (the developer note) is left out; `readme.txt` ships.
- The script stops with an error if the plugin header is missing, if the
  `Version:` header and `SHOALSAA_SITE_REPORT_VERSION` differ, or if the ZIP
  has any entry outside `shoalsaa-site-report/`.
- `build/` is git-ignored. Never commit it.

Build it yourself:

```powershell
pwsh .\site-report-plugin-to-zipfile.ps1
```

CI builds the same ZIP on every push and pull request
(`.github/workflows/ci.yml`), installs it in the Docker stack with
WordPress's own upload installer (`tests/integration/zip-install-check.php`,
the same code as Upload Plugin), and keeps it with the run.

## Releases

A release is a tag `vX.Y.Z` on `main` that matches the plugin's `Version:`
header. When the tag is pushed and CI passes, CI attaches
`shoalsaa-site-report.zip` to a GitHub Release of that name:
<https://github.com/shoalsaa/shoalsaa-website/releases>. That release ZIP is
the file that goes on dev and then live, so the file tested on dev is the
file installed on live.

```powershell
git switch main
git pull
git tag v0.5.0          # must equal the Version: header
git push origin v0.5.0
```

If the tag and header differ, CI fails and makes no release. To fix a
mistake, delete the tag (`git push origin :refs/tags/v0.5.0`, then
`git tag -d v0.5.0`), bump the version on a branch, and start again. Do not
reuse a version number for different code.

## Order of work

1. **Branch.** Plugin work on a branch, never directly on `main`. Bump
   `Version:` and `SHOALSAA_SITE_REPORT_VERSION` together.
2. **Stage 1, local Docker** (`docker/README.md`). The local site runs the
   branch's files directly (the folder is mounted), so no ZIP is needed.
3. **Pull request and merge** after Stage 1 passes and CI is green. Merging
   deploys nothing.
4. **Release.** Tag the merge commit (above) and wait for the GitHub
   Release.
5. **Stage 2, dev.** Download the release ZIP and install it on
   <https://dev.shoalsaa.org> (below). Run the Stage 2 checks (design §8).
6. **Live, by judgment.** Only when the webservant approves, install the
   same release ZIP on <https://www.shoalsaa.org> the same way. Let dev
   run unattended for a few days first, so the scheduled reports have been
   seen to arrive on their own (see "First install on live" below).

To try a branch on dev before merging, take the ZIP from that branch's CI
run instead (Actions → the run → Artifacts). GitHub wraps artifacts in a
ZIP of their own: unzip the download once and upload the
`shoalsaa-site-report.zip` inside it, not the download itself.

## Installing or updating in WP Admin

1. Sign in as an administrator (dev: `districtone`).
2. Plugins → Add Plugin → Upload Plugin → choose `shoalsaa-site-report.zip`
   → Install Now.
3. **First install:** click Activate Plugin.
   **Update:** WordPress shows the installed and uploaded versions side by
   side. Check that the uploaded one is the release you mean, then click
   "Replace current with uploaded". The plugin stays active and keeps its
   settings and snapshots.
4. Tools → Site Report shows the version. On dev, send both reports and
   check the webservant inbox. On live, send only the daily report (see
   below).

**Manual monthly sends move the reporting period.** The monthly period runs
from the date of the previous monthly report (the 1st of the month when
there is none) to the day before the run, and a manual send counts as a
monthly report (design C.4). A second monthly send on the same day
therefore reports "Reporting period: none yet", and the next scheduled
report covers only the days since the manual send. On live, do not press
the manual Monthly button; leave the monthly report to its schedule (07:00
on the last Sunday of the month). Manual daily sends are harmless.

Do not delete the plugin to update it: deleting runs `uninstall.php`, which
removes its settings and snapshots, and the next report starts from a new
baseline. Deactivate and delete only to remove it for good.

**One-time change on dev (done 8 December 2026).** The first ZIP Rob installed on
dev (version 0.5.0, before this change) had the folder `site-report-plugin/`,
so dev has the plugin in `wp-content/plugins/site-report-plugin/`. A ZIP from the
current script would install a second copy beside it. Before installing the
next one on dev: deactivate the plugin, delete it (this clears its options
and snapshots on dev, which is acceptable on a test site), then upload the
new ZIP and activate. Live never had the old folder name.

## First install on live (plan, December 2026)

Agreed 8 December 2026: v0.5.0 runs on dev for a few days before it goes
on live.

1. **8 to about 15 December, dev.** Leave dev unattended. Check that the
   daily report arrives each morning around 08:00 without being started by
   hand; this shows WP-Cron runs on DreamHost with dev's light traffic. Do
   the Stage 2 checks (design §8) with the 1–7 December figures from the
   first monthly report sent on 8 December (also in Post SMTP's email log).
   Avoid further manual monthly sends on dev, so the 27 December run
   covers a useful period.
2. **About 16 to 20 December, live.** If dev looks right and the webservant
   approves, install the same v0.5.0 release ZIP on live. Send one manual
   daily report; do not send a monthly one.
3. **Sunday 27 December, 07:00.** The first scheduled monthly report on
   live. With no earlier monthly report, its period is 1–26 December.
   Burst and Cloudflare keep their own history, so those are real figures
   for the whole period even though the plugin was installed mid-month.
   The inventory has no earlier snapshot, so this run sets the baseline.
   Compare it with the dev report from the same morning.
4. **Sunday 31 January 2027.** The first monthly report with a period
   between two scheduled runs (27 December 2026 – 30 January 2027).

Live must be installed before 27 December for step 3. Installed later, the
first scheduled monthly report on live is 31 January 2027 (period 1–30
January).

## Automatic updates (not set up)

WordPress can also pull updates itself: a plugin with an `Update URI:`
header can tell WordPress where to look for a newer version, after which the
normal "update available" notice, the Update Now button and per-plugin
automatic updates all work. Because this repository is public, the plugin
could check its GitHub Releases without any secret. dev could then have
automatic updates switched on and live left on manual (one click after
approval).

It is practical, but it is not done, because it changes the plugin: a small
update checker (about 60 lines, or a library) that makes an outbound request
to the GitHub API and supplies update details to WordPress. Design §7 says
the plugin never installs or updates anything, and §2 limits its scope, so
this needs a design decision by the webservant first. It is listed in
`docs/todo.md`. The manual upload above works either way and stays the
fallback.

## What there is to install on

The test target, <https://dev.shoalsaa.org>, is a WordPress site (WordPress
7.1.5, Kadence theme, Modern Events Calendar, Contact Form 7, TSML,
Post SMTP) served through Cloudflare in front of DreamHost shared hosting
(checked 27 November 2026). The live site, <https://www.shoalsaa.org>, has
the same shape. <https://test.shoalsaa.org> can take the same release ZIP
the same way if the plugin is wanted there.

This repository is not the website. WordPress core, the theme, other
plugins, uploads and the database stay managed in WP Admin and backed up by
WPvivid.

## Succession

There is nothing secret to hand over for deployment. A successor needs a
WordPress administrator account on each site and, to make releases, write
access to the `shoalsaa/shoalsaa-website` repository.
