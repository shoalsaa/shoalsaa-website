# Local site restore log

A dated record of each restore of a backup into the local Docker site. The
procedure itself is in `readme-Docker.md` ("Restoring a WPvivid backup").
Add new entries at the top.

---

## 2026-11-28: live-site backup restored to local Docker

**Source:** live site, <https://www.shoalsaa.org>, via a WPvivid migration
backup.
**Result:** Restore succeeded. The local site runs at
<http://localhost:8080>.

### What happened before this (2026-11-27)

- The first restore attempt failed and **damaged the live site**. The cause
  has not been found. The live site was recovered from a one-day-old backup
  using the DreamHost site management panel.
- The local site was also left broken. It was wiped with
  `docker compose down -v` and rebuilt with `docker compose up -d --build`.

Until we know why the first attempt reached the live site, treat every
WPvivid migration step as a possible risk to live. Before starting a restore,
make sure a recent DreamHost backup of live exists.

### Steps that worked

1. Started a fresh stack with `docker compose down -v`, then
   `docker compose up -d --build`. WordPress installed itself with the
   `districtone` admin.
2. Installed **WPvivid Backup** in the local site.
3. In the WPvivid settings, roughly doubled or tripled the timeout and size
   limits. With the default values, a backup of this size does not restore.
   *TODO: record the exact setting names and values used.*
4. Imported and restored the live-site backup. It took about 51 minutes,
   and the theme restore alone ran from 13:50 to 14:41.
5. After the restore, set the admin password and Site Title back to local
   values. The Site Title is now **"Shoalsaa Local Test (Docker Hosted)"**.
6. Installed **WPIDE - File Manager & Code Editor**, so files under
   `wp-content` can be uploaded and edited from WP Admin. It is easier than
   `docker cp`. This plugin is local only. Never install it on dev or live.
7. Made a WPvivid backup of the restored local site, stored on the local
   site. Next step: download it to `local-backups\wpvivid\`. That folder is
   git-ignored.

### What the restore log means

```
[2026-11-28 13:50:36][notice]Start restoring themes.....
[2026-11-28 14:41:10][notice]Skip restoring foreign key constraint name because original constraint name is still used: mec_booking_id
[2026-11-28 08:41:10][notice]Replacing table prefix succeeded.
[2026-11-28 08:41:10][notice]Delete migration option failed.
[2026-11-28 08:41:10][notice]Deleting temp files.
```

- **The clock jumps back six hours.** During the restore, the log uses UTC.
  When the restored database turns on the site's America/Chicago time zone
  (UTC−6), the log switches to Chicago time. 14:41 UTC and 08:41 CST are the
  same moment. No time was lost.
- **`mec_booking_id` skipped:** this is a database rule (foreign key) that
  belongs to the Modern Events Calendar plugin. WPvivid kept the existing
  rule rather than renaming it. This is harmless.
- **"Delete migration option failed":** WPvivid could not delete a temporary
  setting it uses while migrating. It is not an error in the restored site.

### Things that are different from the written procedure

- `readme-Docker.md` says to use **dev.shoalsaa.org** as the backup source
  and not to bring the live database or uploads into the local site. This
  restore used **live**. The local site now holds real member data, form
  entries, and live plugin settings. Decide whether live is an allowed
  source. If it is, update the procedure. If it is not, re-source the local
  site from dev.

### Fixes needed after the restore (2026-11-28)

The restored site showed the home page, but every other page gave an Apache
"404 Not Found". The content was not lost: it was all in the database.

- **`.htaccess` was missing.** The restore left only `.htaccess_old`, which
  has an empty WordPress block. Without the rewrite rules, Apache cannot
  serve pretty links such as `/meetings/`. Fix: wrote the standard
  WordPress `.htaccess` into `/var/www/html`. Saving **Settings →
  Permalinks** in WP Admin does the same.
- **`upload_path` pointed at the live server folder**
  (`/home/dh_4cswpd/shoalsaa.org/wp-content/uploads`). WPvivid replaces URLs
  but not server paths, so new uploads went to a folder outside the
  site. Fix: cleared `upload_path` so WordPress uses `wp-content/uploads`.
- **Theme fonts pointed at the live server folder.** The local Google Fonts
  cache (`downloaded_font_files` option and the CSS files in
  `wp-content/fonts`) held live paths, so the Montserrat font gave 404s.
  Fix: deleted the option and the cached CSS. Kadence rebuilt them with
  local URLs on the next page load.

A restore from live or dev will bring the same problems. *4 December 2026:
these three fixes are now step 8 of the restore procedure in
`readme-Docker.md`.*

### Checks still to do on this restored copy

Because this copy came from live, check these items before doing anything
else on it:

- [x] **Post SMTP points at Mailpit** (`mailpit:1025`, no auth). If it does
      not, the local site can send real email to members.
      *Done 2026-11-28: test message received in Mailpit.*
- [x] **WPvivid scheduled backups and remote storage are turned off on the
      local site.** *Done 2026-11-28: scheduled backups off; no remote
      storage came across in the restore and none is configured.* The live remote storage settings came across in the
      restore. A local schedule could upload to live's storage, or remove
      live's backups when it applies its retention limit.
- [x] Modern Events Calendar booking and reminder emails are not a risk.
      *4 December 2026: MEC booking is not used and sends no email; the site
      uses MEC only for its event displays.*
- [ ] Other plugin cron jobs are reviewed. A cron job probably refreshes the
      upcoming-events list in the home page's left panel; leave it running so
      the local display stays current. List all scheduled events (Tools →
      Cron Events with WP Crontrol, or `wp cron event list`) and check that
      none sends email outside Mailpit or calls an external service.
- [x] Automatic updates are turned off for WordPress and all plugins (see
      step 5 of the procedure).
      *Done 2026-11-28: Updates manager plugin installed; WordPress core,
      themes and all plugins set to Manual.*
- [ ] Production URLs have been replaced with `http://localhost:8080` (see
      step 7 of the procedure).
      *4 December 2026: believed done; confirm on the desktop machine. In
      WP Admin, Settings → General should show `http://localhost:8080` for
      both addresses, and a database search for `shoalsaa.org` (for example
      with Better Search Replace in dry-run mode) should find nothing that
      still needs changing.*
- [x] The local backup has been downloaded to `local-backups\wpvivid\`. It
      includes WPIDE and the local Site Title, so **never** restore it to
      dev or live.
      *Done 2026-11-28: `localhost_wpvivid-ca43186db5238_2026-11-28-12-04_backup_all`,
      3 parts, 344.8 MB.*
