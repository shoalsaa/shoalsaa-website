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
   same release ZIP on <https://www.shoalsaa.org> the same way.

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
4. Tools → Site Report shows the version; send both reports and check the
   webservant inbox.

Do not delete the plugin to update it: deleting runs `uninstall.php`, which
removes its settings and snapshots, and the next report starts from a new
baseline. Deactivate and delete only to remove it for good.

**One-time change on dev (December 2026).** The first ZIP Rob installed on
dev (version 0.5.0, before this change) had the folder `site-report-plugin/`,
so dev has the plugin in `wp-content/plugins/site-report-plugin/`. A ZIP from the
current script would install a second copy beside it. Before installing the
next one on dev: deactivate the plugin, delete it (this clears its options
and snapshots on dev, which is acceptable on a test site), then upload the
new ZIP and activate. Live never had the old folder name.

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
