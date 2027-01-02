# TODO

## Build the plugin

- Stage 1 of the 0.1.0 skeleton passed on the desktop's Docker site,
  5 December 2026 (branch `feature/site-report-skeleton`).
- Chunks 1-3 (inventory and changes, backup status, usage) built on the
  same branch, 5 December 2026, then aligned with design Appendix C after
  merging `main` (PR #9).
- Decide whether to reword design §5's "custom interval" (see
  `docs/claude-status.md`, 4 December 2026).

## Packaging and installing

- Release 0.5.2 (manual sends keep the baseline, branch
  `fix/manual-send-keeps-baseline`; includes 0.5.1): Stage 1, merge, tag
  `v0.5.2`, Stage 2 on dev, then live with the webservant's approval. Check
  that two manual sends in a row list the same changes, and that the next
  scheduled report lists them too.

- Release 0.5.1 (low-traffic auto-update fix, branch
  `fix/burst-low-traffic-auto-update`): Stage 1, merge, tag `v0.5.1`,
  Stage 2 on dev, then live with the webservant's approval. In Stage 1 and
  2, turn on Burst's clock for a plugin whose WordPress auto-update is off
  and check that the daily report says "auto-update on (low-traffic)".
- Done 8 December 2026: release v0.5.0 (PR #15) installed on dev in
  place of the copy from the first ZIP; both reports arrived.
- First install on live, plan agreed 8 December 2026 (`docs/deploy.md`,
  "First install on live"):
  - to about 15 December: dev runs unattended; check that the daily report
    arrives each morning around 08:00 on its own; Stage 2 checks with the
    1–7 December monthly figures; no more manual monthly sends on dev;
  - about 16–20 December, with the webservant's approval: install the
    v0.5.0 release ZIP on live; one manual daily send, no manual monthly;
  - 27 December: first scheduled monthly report on live (period 1–26
    December); compare with dev's report from the same morning.
- Decide whether the plugin should support WordPress's own update pull
  (`Update URI:` header plus a GitHub Releases update checker): automatic
  updates on dev, one-click Update Now on live. Needs a design §2/§7
  change, because the plugin would then take part in updating itself
  (`docs/deploy.md`, "Automatic updates").

## Cloudflare verification

- Decided 2 December 2026: Option A (design Appendix C.1). The monthly run
  reads Cloudflare's daily records for the period in one request and sums
  them.
- 5 December 2026: from the local copy, the stored token reads zone
  analytics for shoalsaa.org.
- Stage 2: compare the report's Cloudflare figures for the reporting
  period with the Cloudflare dashboard (C.1, "Stage 2 checks").

## Confirm report data and behavior

- Decide whether `test.shoalsaa.org` gets the plugin. If so, upload the
  same release ZIP that passed on dev (`docs/deploy.md`).
- After the first DreamHost import of www onto test or dev with the plugin
  installed: check that the report names the target site's own URL, and
  that it reports a copied snapshot as a new baseline (design C.5). On
  dev, upload the release ZIP under test again afterwards.

- WPvivid and Burst sources were verified on the local restore of live data
  on 2 December 2026 (design Appendix C.2 and C.3). Re-check them against
  the admin screens on `dev.shoalsaa.org` in Stage 2. WPvivid's screens
  show UTC times.
- Confirm that the exact same WPvivid Backup Schedule fields appear in both
  reports. Test failed-last-backup notification and disabled-schedule
  WARNING behavior in the daily and monthly email bodies.
- Decide whether WP-Cron's approximate timing is sufficient or whether a
  hosting/server cron is needed for the 08:00 daily and 07:00 last-Sunday
  monthly schedule.
- Resolved 27 November 2026: "read-only" is defined in design §7 (the
  plugin writes only its own options and WP-Cron events), the design doc is
  the spec, and monthly usage covers an exact reporting period. The
  WordPress time zone is verified as America/Chicago on dev and live.

## After-import script for test and dev

- A DreamHost import of www onto test or dev overwrites everything: admin
  users and passwords, site title, and every other setting. These are now
  restored by hand. Write a WP-CLI script (for example
  `scripts/after-import.sh test|dev`, outside `site-report-plugin/` so it
  is never deployed) to run over SSH after each import:
  - set the site title (`wp option update blogname ...`);
  - reset the admin password, prompting for it so it is never stored
    (`wp user update <admin> --prompt=user_pass`);
  - discourage search engines (`wp option update blog_public 0`), because
    live allows indexing and the import copies that;
  - switch off the copied WPvivid backup schedule;
  - on dev, re-upload the release ZIP under test (design Appendix C.5);
    WP-CLI can do it: `wp plugin install <release-zip-url> --force`.
- Meanwhile, after each import check `blog_public` on test and dev by
  hand (Settings → Reading → "Discourage search engines").

## Continue local Docker testing

- Resolved: after removing the port-conflicting application and restarting
  Windows, the root Compose stack is running on port 8080. HTTP returned 200
  with the WordPress installation screen; this is a fresh local setup, not
  yet a restored dev-site backup.
- Obtain a current WPvivid migration backup of `dev.shoalsaa.org` (the single
  backup source for local restores; test.shoalsaa.org stays in use for small
  changes but is not the restore source) and place the working copy in
  `local-backups/wpvivid/` at the repository root. This directory is
  Git-ignored; do not add, commit, or push any backup archive or its contents.
- Restore the backup only into the local Docker site, then test the restored
  site and serialization-aware URL replacement before relying on it.
- Verify the actual WordPress, PHP, and MySQL versions in the running
  containers. Do not remove any older Docker volumes until their contents
  and backup/recovery needs are understood.
- Configure local Post SMTP to send only to the Mailpit service (`mailpit:1025`)
  and verify test messages appear in Mailpit (`http://localhost:8025`), not in
  an external mailbox.
