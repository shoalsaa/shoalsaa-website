# Claude status

Review log of conflicting or out-of-date instructions in this repository.
Each session adds a dated entry. Line numbers refer to the files as they
were at the commit named in the entry.

---

## Session: 2026-12-05 (America/Chicago)

Built chunks 1-3 on `feature/site-report-skeleton`, then merged `main`
(PR #9, Appendix C) and aligned the code with Appendix C (version 0.5.0).

- **One deliberate difference from C.3 (needs Rob's decision).** C.3 says a
  `running` last-backup message with no activity for 2 hours is FAILED, and
  that `wpvivid_backup_reports` is used only to find the last success. On
  the local copy the 28 Nov backup's message is still `running`, but
  `wpvivid_backup_reports` has an entry for the same task ID with
  `Succeeded`, and `wpvivid_backup_list` records `result: success` with
  three archive parts. WPvivid writes that report entry when a task ends,
  so the backup did finish. The plugin therefore uses a history entry for
  the same task ID when there is one, and applies C.3's mapping otherwise.
  Without this, the local copy (and any site with this record) would
  report a false BACKUP FAILED. To follow C.3 strictly instead, remove the
  `$history` checks in `ShoalsAA_Site_Report_Backup::last_backup()`.
- **Burst outside wp-admin.** C.2 says `Statistics_Data` works from WP-Cron
  and WP-CLI. From a plain PHP run in the container it returned only
  visitors until `Metric_Bootstrap::init()` was called (Burst's own
  scheduled reports call it). The plugin calls it, guarded; it builds
  in-memory registries only. Burst may also update its own diagnostic
  option `burst_visitor_bitmaps_last_serve`, as every dashboard view does.
- **Checked on the local copy.** Burst 1-30 Nov: 397 / 980 / 674, the same
  as Burst's own statistics endpoint. Cloudflare 1 Nov-4 Dec: 34 of 34 days
  returned with the stored token.

## Session: 2026-12-04 (America/Chicago)

Found while building the plugin skeleton on `feature/site-report-skeleton`.

- **Design §5 vs. itself (scheduling).** §5 says the plugin "registers a
  custom interval" for the monthly check, and also that runs must not shift
  by an hour when daylight saving time starts or ends. A recurring interval
  is a fixed number of seconds, so it shifts at each change. The skeleton
  meets the time requirement instead: each event is a single event that
  schedules its next run from the local clock, and no custom interval is
  registered. `local-model/build-brief.md` chunk 0 repeats the
  custom-interval wording. Recommendation: reword §5 to "schedules each next
  run at the local time".
- **Build brief chunk 0 vs. design §5.** The brief says activation "does
  nothing but record the version"; the skeleton also schedules its own cron
  events at activation, which §7 allows.

## Session: 2026-12-02 evening CST (UTC−06:00)

Reviewed at commit `b29ba85` on `main` (clean working tree): Rob's changes
to `docs/site-report-plugin-design.md` in commits `a23c086` and `b29ba85`.
Then read the installed code of App for Cloudflare 1.10.1.2, Burst
Statistics 3.7.5 and WPvivid Backup 0.9.140 from the local Docker site, and
ran read-only queries against its restored live data (28 Nov 2026). The
resulting implementation design is design-doc Appendix C.

### Findings

| # | Where | Finding | Status |
| --- | --- | --- | --- |
| M1 | Design §4, Cloudflare row (Rob, `a23c086`) | It says Cloudflare figures come from "App for Cloudflare stored snapshots … in the WordPress database". App for Cloudflare stores no analytics in WordPress: its widget queries Cloudflare's GraphQL API live on every load, and nothing is saved (code and database both checked). The daily figures exist only at Cloudflare, as `httpRequests1dGroups`. | Row rewritten to read Cloudflare's daily records using App for Cloudflare's stored token (Appendix C.1, Option A). Rob confirmed Option A on 2 Dec 2026. |
| M2 | Design §4, Cloudflare row vs §1 "Reporting period" | The row said "since the start of the current month"; §1 says from the previous monthly run. | §1 wins. The concrete whole-day rule is in C.4 and referenced from §1. |
| M3 | Design §4 | Summing daily unique visitors overcounts (one visitor on two days counts twice). | C.1 takes unique visitors from Cloudflare's period total, as App for Cloudflare does. |
| M4 | Build brief, "Verified data sources" | It names a `burst_daily` table, which does not exist in Burst 3.7.5. Its Cloudflare text still assumed a live GraphQL period query. | Replaced with a summary that points to Appendix C. Chunks 2, 3 and 5 updated. |
| M5 | Design §4 / Appendix A, WPvivid times | The recorded times (13 Nov 14:50, 30 Nov 00:02) are UTC: WPvivid displays times with `gmdate()`. Site time is 6 hours earlier. | Labelled UTC. The reports show site time with UTC in brackets (C.3). |
| M6 | WPvivid storage | `wpvivid_last_msg` now lives in WPvivid's own table `{base_prefix}wpvivid_options`, not in `wp_options`. WPvivid's reader (`WPvivid_Option::ensure_table()`) can run `CREATE TABLE`, so calling it would break design §7's read-only rule. | C.3 reads the row with a plain `SELECT` and forbids the WPvivid reader. |
| M7 | WPvivid display | WPvivid shows a stalled `running` backup as "Succeeded". The restored local copy has one. | The report treats a `running` status with no activity for 2 hours or more as FAILED. This is a deliberate difference from WPvivid's screen, noted for Stage 2. |
| M8 | Design §5 | "Three caveats" but four bullets; the heading lost its space ("5.Scheduling") in `a23c086`. | Fixed. |
| M9 | Design §8, Stage 2 item 3 | It still described the old GraphQL credential check. | Reworded to match C.1. |
| M10 | Design C.1, Cloudflare scope | Zone figures include every proxied hostname. Public DNS shows `shoalsaa.org`, www, dev and test all proxied, Test is still in use for small changes (Rob, 2 Dec), so it reports too. | Recorded in C.1, §1, §4 and Appendix B. Todo: how the plugin reaches test, since deploy targets only dev and live. |
| M11 | Design §4 snapshots | Test and dev are refreshed from www with DreamHost's import (Rob, 2 Dec), which copies the plugin's snapshots, settings and files from live. Without a check, the first report after an import would show live-vs-test differences as changes. | Design C.5 added: snapshots record `site_url`, and a copied snapshot is treated as missing. Build brief chunk 1 and todo updated. |

### Verified figures (local restore of live data)

- Burst through `Statistics_Data::get_data()`, 16 Oct–14 Nov 2026: 346
  visitors and 897 pageviews, the same as the "Last 30 days" widget
  recorded on 15 Nov. Hand-written SQL gave 1–3% more, so the design allows
  no SQL fallback.
- WPvivid backup history: the last live backups were 11 Nov and 13 Nov 2026
  (Succeeded). The local schedule is disabled on purpose (restore log).

### Are the build instructions clear?

Yes. Rob confirmed Cloudflare Option A on 2 Dec 2026, so the design doc
and the build brief are consistent and specific enough to build chunks
0–6 without further research.

---

## Session: 2026-11-27 12:37 CST (UTC−06:00)

Reviewed at commit `945f197` on `main` (clean working tree). All 31 tracked
files were read: Markdown docs, workflows, Docker files, Composer/PHPUnit
config and tests.

Context: the nested `shoalsaa-website/` folder was folded into the top level
and deleted in commit `834a235`. Several documents still give instructions
about it.

### Files with conflicting instructions

| File | Conflicts with | Topics (see sections below) |
| --- | --- | --- |
| [site-report-plugin-design.md](site-report-plugin-design.md) | build-brief.md, deploy.md, README.md, itself | A, C, E, F, G, H, J |
| [../local-model/build-brief.md](../local-model/build-brief.md) | design doc, docker/README.md, ci.yml, composer.json | E, F, G, I |
| [../readme-Docker.md](../readme-Docker.md) | docker/README.md, design doc, itself | A, B, D, K |
| [../docker/README.md](../docker/README.md) | readme-Docker.md, docker-compose.yml, build-brief.md, project-history.md | B, D, I, K |
| [../docker-compose.yml](../docker-compose.yml) | docker/README.md, readme-Docker.md, ci.yml | D, K |
| [../.github/workflows/ci.yml](../.github/workflows/ci.yml) | design doc, build-brief.md, compose comments | C, I, K |
| [../.github/workflows/deploy.yml](../.github/workflows/deploy.yml) / [deploy.md](deploy.md) | design doc §8 (Stage 1 before dev) | H |
| [todo.md](todo.md) | design doc, git history (nested folder gone) | A, B, C, E |
| [project-history.md](project-history.md) | docker/README.md | B, K |
| [build-brief-comparison.md](archive/build-brief-comparison.md) | current build brief, design doc | B, C |
| [duplicates-subfolder.md](archive/duplicates-subfolder.md) | current repo layout | B |
| [../local-model/prompt-chunking.md](../local-model/prompt-chunking.md) | build-brief.md, design doc | B, C |
| [../site-report-plugin/README.md](../site-report-plugin/README.md) | design doc (no phasing) | C, J |
| [README.md](README.md) (docs) | its own location | L |
| [../tests/README.md](../tests/README.md) | ci.yml, design doc | C |
| [../README.md](../README.md) | design doc (who approves live) | J |
| [../composer.json](../composer.json) / [../.gitignore](../.gitignore) | docker/README.md, build-brief.md | I |

#### A. Test-site and backup source: live vs. test vs. dev

- [../readme-Docker.md:191](../readme-Docker.md#L191) says "Use a local test
  copy, not the live site's database", but
  [line 194](../readme-Docker.md#L194) says "Create a migration backup from
  the live site".
- [../docker/README.md:59](../docker/README.md#L59) says to restore a backup
  of **dev**.shoalsaa.org. [todo.md:50](todo.md#L50) and
  [project-history.md](project-history.md) (2026-11-22) say "test-site
  backup", and test.shoalsaa.org was retired on 27 November.
- [../readme-Docker.md:202](../readme-Docker.md#L202) misspells the live URL
  as `www.shoalaa.org`.

#### B. Instructions about the nested folder, which no longer exists

- [../readme-Docker.md:54-62](../readme-Docker.md#L54-L62): "keep the root
  and nested Compose files aligned", "do not run it standalone from the
  nested directory".
- [todo.md:28-42](todo.md#L28-L42): the whole "Reconcile root and nested
  project copies" section, including "Reconcile the root and nested CI
  files" and "Before removing the nested project copy…". It was removed in
  `834a235`.
- [project-history.md](project-history.md) (2026-11-21 and 2026-11-22): the
  "do not run the nested copy" warnings. These are history, but they read as
  if they still apply.
- [build-brief-comparison.md](archive/build-brief-comparison.md) and
  [duplicates-subfolder.md](archive/duplicates-subfolder.md) compare files that no
  longer exist. The comparison describes a brief (Phase 1, TCPDF, REST
  routes, MCP flag) that is no longer the current one.
- [../local-model/prompt-chunking.md](../local-model/prompt-chunking.md) is a
  raw chat transcript. It still says the work is "being done in the
  duplicatly-named subdirectory tree" and ends with an unrelated "Change this
  chat's workspace…" prompt.

#### C. Leftover PDF, REST and phase scope

The design doc ([site-report-plugin-design.md:10](site-report-plugin-design.md#L10),
[line 27](site-report-plugin-design.md#L27)) says there are no phases, no PDF
and no inbound endpoints. These files still say otherwise:

- [../.github/workflows/ci.yml:41-42](../.github/workflows/ci.yml#L41-L42):
  "The endpoint smoke test (REST routes, PDF generation) lands with the
  plugin code".
- [../site-report-plugin/README.md:3](../site-report-plugin/README.md#L3):
  "**Phase 1** of the site-report plugin goes in this directory".
- [../local-model/prompt-chunking.md](../local-model/prompt-chunking.md):
  its proposed layout includes `05-monthly-pdf.md`.
- [build-brief-comparison.md](archive/build-brief-comparison.md): TCPDF, four JSON
  abilities plus REST routes, and Phase 1.
- [todo.md:3](todo.md#L3): the heading "Confirm monthly report format" sits
  over a decision that is already confirmed.
- [site-report-plugin-design.md:63](site-report-plugin-design.md#L63): the
  heading "Email and documents" is left over from the PDF version.

#### D. How the local admin user is created

- [../docker-compose.yml](../docker-compose.yml) and
  [../docker/wordpress-entrypoint.sh](../docker/wordpress-entrypoint.sh)
  install WordPress automatically, with the admin user `districtone` and a
  fixed password.
- [../docker/README.md:29](../docker/README.md#L29) says to "finish the
  WordPress install … choose values for this local install". That install
  screen never appears on a fresh volume.
- [../readme-Docker.md:193](../readme-Docker.md#L193) has you fill in General
  Settings by hand. The entrypoint sets the title "ShoalsAA Local Test", but
  readme-Docker says "shoalsaa docker test".

#### E. Status of the design document and the meaning of "read-only"

- [site-report-plugin-design.md:11](site-report-plugin-design.md#L11):
  "This is a design, **not a build specification**", but
  [../local-model/build-brief.md:9](../local-model/build-brief.md#L9) says
  "It is **the spec**". [todo.md](todo.md) also flags this.
- [site-report-plugin-design.md:71](site-report-plugin-design.md#L71) says
  the plugin "contains no write operations". But
  [line 50](site-report-plugin-design.md#L50) stores an inventory snapshot in
  a WordPress option, §5 registers WP-Cron events, and the build brief
  (chunk 0) records the version on activation. All three are writes.
- [site-report-plugin-design.md:75](site-report-plugin-design.md#L75): the
  bullet is labelled "Test-site first", but its text and §8 both say local
  Docker comes first.

#### F. What the reports cover and which snapshot they compare against

- The design wants the daily email to show changes "since the previous day"
  and the monthly email to show changes "from the prior month". But
  [line 50](site-report-plugin-design.md#L50) and build-brief chunk 1 keep
  only **one** "last inventory" snapshot, and the daily run overwrites it,
  so the monthly diff would only cover one day.
- [site-report-plugin-design.md:19](site-report-plugin-design.md#L19)
  accepts rolling-month widget figures, while
  [line 51](site-report-plugin-design.md#L51) and build-brief chunk 3
  require the exact reporting period.
- [../local-model/build-brief.md:90](../local-model/build-brief.md#L90) says
  only the **monthly** email states the origin URL. The design and chunk 4
  require it on **every** report.
- In the build brief, chunks 4 and 5 both assemble the monthly email.

#### G. Facts and typos inside the design doc

- [site-report-plugin-design.md:10](site-report-plugin-design.md#L10): the
  recipient is misspelled `wevservant@shoalsaa.org`.
- [site-report-plugin-design.md:134](site-report-plugin-design.md#L134): the
  appendix says "All checked 15 November 2026" but lists "WordPress 7.1.5
  (Nov 20 2026)".
- The section numbers go §1 → §3; there is no §2.
- No time zone is given for the 08:00 and 07:00 schedules.
  [../readme-Docker.md:193](../readme-Docker.md#L193) sets Chicago on the
  local site only.

#### H. Automatic deploy vs. the Stage 1 gate

- [site-report-plugin-design.md:81-82](site-report-plugin-design.md#L81-L82)
  says "Complete and pass Stage 1 before installing the plugin on dev".
- [../.github/workflows/deploy.yml](../.github/workflows/deploy.yml) and
  [deploy.md](deploy.md) deploy to dev on **every** green CI run on `main`.
  CI does not run Stage 1, so any merge to `main` sends untested code to dev.
  Nothing documents that rule: work on branches and merge only after Stage 1
  passes.

#### I. Coding-standards checks: required but not wired up

- [../local-model/build-brief.md:153](../local-model/build-brief.md#L153)
  (chunk 6) says to lint all plugin PHP against the WordPress Coding
  Standards. But [../composer.json](../composer.json) does not include
  `wp-coding-standards/wpcs`, and [ci.yml](../.github/workflows/ci.yml) only
  runs `php -l`.
- [../docker/README.md:68](../docker/README.md#L68) tells the reader to
  `composer require` WPCS by hand, which would change composer.json outside
  the documented setup.
- The two documents link to different WPCS pages:
  [build-brief.md:89](../local-model/build-brief.md#L89) and
  [docker/README.md:67](../docker/README.md#L67).
- [../.gitignore](../.gitignore) does not ignore `/vendor/`, so
  `composer install` (in tests/README and docker/README) leaves the
  dependencies where they could be committed.

#### J. Who approves live: a named person vs. the office

- The design doc ([lines 75, 82, 123](site-report-plugin-design.md#L75))
  gives approval to "Rob".
- [../README.md](../README.md), [deploy.md:48, 75](deploy.md#L48) and
  [../site-report-plugin/README.md:5](../site-report-plugin/README.md#L5)
  give it to "the webservant" (the office). The README's succession section
  says the project should follow the office, not a person.

#### K. Start-up commands and Docker environment facts

- How to start the stack is described three ways:
  [compose header](../docker-compose.yml) and
  [readme-Docker.md](../readme-Docker.md) say `build`, then
  `up -d --no-build`; [docker/README.md:26](../docker/README.md#L26),
  build-brief and [ci.yml](../.github/workflows/ci.yml) say plain
  `docker compose up -d`.
- [../docker/README.md](../docker/README.md) says versions are pinned, but
  `axllent/mailpit:latest` and `php:8.4-apache` are floating tags. The design
  and build brief target PHP 8.4.27 exactly.
- [../docker/README.md:38](../docker/README.md#L38) calls the old database
  volume "MariaDB", while
  [project-history.md:75-76](project-history.md#L75-L76) says
  `shoalsaa-website_db_data` runs on `mysql:8.4`.
- [../readme-Docker.md:45](../readme-Docker.md#L45) says "Ubuntu 26.04.1 LTS
  is the host OS", but every procedure in the file is for Windows/PowerShell.
  Ubuntu probably describes the DreamHost server.

#### L. Files whose content is in the wrong place

- [README.md](README.md) (in `docs/`) says "The site-report plugin goes in
  this directory". It is a copy of the plugin folder's README and is wrong
  for `docs/`.
- [shoalsaa-performance-issues-2026-11-26.md](shoalsaa-performance-issues-2026-11-26.md)
  is general Lighthouse/DreamPress advice. The site runs on DreamHost shared
  hosting, not DreamPress, and the README says the repository is for the
  plugin only.

### Recommendations — 2026-11-27

In priority order.

Update 2026-11-27: items 1–5 are done (merged in PRs #4 and #5).
For item 3, dev.shoalsaa.org is the backup source. For item 4,
`composer.lock` is now committed. Item 5 uses separate daily and monthly
snapshots.

Update 2026-11-27: item 6 is done. Rob verified that the dev.shoalsaa.org
admin password differs from the local Docker one in `docker-compose.yml`.

Update 2026-11-27 (later): items 7–13 are done (merged in PR #6, branch
`docs/scope-cleanup`). Decisions made by Rob:

- Item 7: the two comparison docs moved to `docs/archive/` with a note;
  the nested-folder section is gone from todo.md, and the history and
  readme-Docker.md entries are marked superseded.
- Item 9: the design doc is the build specification; the build brief says
  the design wins where they differ. §2 Scope added (no renumbering, so
  references to §8 still work).
- Item 10: "read-only" is defined in design §7; the todo item is closed.
- Item 11: schedules use the site time zone (America/Chicago, to be
  confirmed on dev and live, now a todo item). Monthly usage covers an exact
  period, from the previous monthly run to this run, with rolling windows
  only as a labelled fallback.
- Item 12: approvals belong to "the webservant" in the design doc, build
  brief and plugin README.
- Item 13: the origin URL is on every email; chunk 4 is the daily email and
  shared sending, chunk 5 the monthly email; one WPCS link
  (developer.wordpress.org) in the build brief and docker/README.md; the
  dev-site test document is `docs/dev-site-test.md`.

Update 2026-11-27 (later): item 14 is done on branch `chore/wpcs-check`.
WPCS 3 is a Composer dev dependency (phpcs installer allowed); the
`phpcs.xml.dist` ruleset checks `site-report-plugin/` against the full
WordPress standard with the `shoalsaa-site-report` text domain and
`shoalsaa_site_report` prefix; CI runs `vendor/bin/phpcs` after
`composer install`. `composer lint` / `composer lint:fix` run it locally.
The manual `composer require` line is gone from docker/README.md. Also:
`composer.json` declares the MIT license, and `.gitignore` ignores the
PHPUnit result cache.

Update 2026-11-27 (later): item 14 merged in PR #7. Rob verified the
WordPress time zone is America/Chicago on dev and live.

Update 2026-11-27 (later): items 15–20 are done on branch
`docs/docker-cleanup`:

- Item 15: one start command, `docker compose up -d --build`, in
  docker/README.md, readme-Docker.md, the compose header, ci.yml, the build
  brief and the root README. docker/README.md now describes the automatic
  install (`districtone`, site title "ShoalsAA Local Test") instead of an
  install screen.
- Item 16: Mailpit pinned to v1.34.0 (the version already running). PHP
  pinned to `php:8.4.27-apache` to match the live site; the local container
  had drifted to 8.4.28 on the floating tag and returns to 8.4.27 on the
  next rebuild. Tags checked on Docker Hub.
- Item 17: readme-Docker.md is now a how-to (files, start, managing
  backups, restore, safety). Its conversation record moved, condensed, to
  the end of project-history.md, with the host-OS sentence corrected (the
  local host is Windows). The phpMyAdmin note was already in the history.
  docker/README.md's old-volume note now names both earlier volumes.
- Item 18: docs/README.md is an index of the docs folder.
- Item 19: prompt-chunking.md is plain guidance (chunks as a workflow aid,
  prompt budget, file layout matching the brief's chunks, includes and
  human-only blocks); the transcript and PDF chunk name are gone.
- Item 20: the performance notes are labelled live-site operations notes
  (outside the plugin's scope), and the DreamPress advice is replaced with
  a DreamHost shared hosting and Cloudflare note.

All 20 recommendations are now done.

**Fix now (they affect correctness or safety)**

1. **Fix the recipient typo**: `wevservant` → `webservant` in
   [site-report-plugin-design.md:10](site-report-plugin-design.md#L10). A
   model following the brief could copy it into the code.
2. **Protect dev from untested merges.** Add a "Branching and merge" rule to
   [deploy.md](deploy.md) and design §8: develop on branches, and merge to
   `main` only after Stage 1 passes. Consider protecting `main` with a
   required pull request.
3. **Choose one backup source for the local restore** (dev is the likely
   choice, since test was retired). Then make
   [../readme-Docker.md](../readme-Docker.md) steps 1 and 4,
   [../docker/README.md](../docker/README.md) and [todo.md](todo.md) agree,
   and fix `shoalaa.org`.
4. **Add `/vendor/` to [../.gitignore](../.gitignore).** Decide whether to
   commit `composer.lock` (recommended, so CI is reproducible).
5. **Fix the snapshot design**: keep separate daily and monthly snapshots,
   or a dated change log, so the monthly "changes from the prior month" is
   correct. Update design §4 and build-brief chunk 1 to match.
6. **Check the `districtone` password.** If dev uses the same username and
   the same password as the one in
   [../docker-compose.yml](../docker-compose.yml), change it on dev. The
   compose value is now public in Git history.

**Bring the documents in line with the current scope**

7. **Rewrite or retire the nested-folder material**: delete the "Reconcile
   root and nested project copies" section from [todo.md](todo.md), cut the
   nested-copy wording from readme-Docker.md, and move
   [build-brief-comparison.md](archive/build-brief-comparison.md) and
   [duplicates-subfolder.md](archive/duplicates-subfolder.md) to a `docs/archive/`
   folder (or delete them; git history keeps them).
8. **Remove the leftover PDF, REST and phase wording**: the ci.yml comment,
   "Phase 1" in the plugin README, the todo heading, and the design §6
   title ("Email" only).
9. **Settle the design doc's status.** Either call it the spec (and drop
   "not a build specification") or change the build brief's "It is the
   spec". Add a §2 or renumber.
10. **Define "read-only" precisely** in design §7: no changes to content,
    settings, users or plugins; the plugin may write only its own options
    (snapshot, version, settings) and its own cron events. Close the
    matching todo item.
11. **Name a time zone for the schedules** in design §1/§5 (America/Chicago,
    following the WordPress site setting). Decide between "exact period"
    and "rolling month" for Cloudflare and Burst, and state the choice once.
12. **Use "the webservant" for approvals** in the design doc instead of a
    named person, to match the README's succession principle.
13. **Fix the build brief**: the origin URL goes on *every* report; merge
    or clearly split chunks 4 and 5; pick one WPCS link; rename
    `Online-Test/Build_Online.md` to something for dev.

**Tidy up the tooling and Docker docs**

14. **Wire up the coding-standards check**: add `wp-coding-standards/wpcs`
    (and `allow-plugins` for the phpcs installer) to
    [../composer.json](../composer.json), add a `phpcs.xml.dist`, add a
    phpcs step to [ci.yml](../.github/workflows/ci.yml), and remove the
    manual `composer require` line from docker/README.md.
15. **Use one start-up command everywhere.** `docker compose up -d --build`
    works for docs and CI alike. Update docker/README.md (no "finish the
    install" step; mention the auto-created `districtone` admin),
    readme-Docker.md, the compose header and build-brief.
16. **Pin Mailpit** to a specific version. Either pin the PHP image to the
    patch version or state that the patch floats.
17. **Split [../readme-Docker.md](../readme-Docker.md)**: move the
    conversation record into [project-history.md](project-history.md) and
    keep a short how-to (start, restore, copy backups, safety). Fix the
    "host OS" sentence and the MariaDB/MySQL volume note.
18. **Replace [README.md](README.md) in `docs/`** with a short index of the
    docs folder (or delete it).
19. **Turn [../local-model/prompt-chunking.md](../local-model/prompt-chunking.md)
    into guidance**: keep the useful advice (prompt budget, human-only
    blocks, a prompt-assembly script) as plain guidance, and drop the
    transcript and the PDF chunk name. Otherwise fold it into the build
    brief.
20. **Move the performance notes** out of this repository, or label them as
    live-site operations notes (outside the plugin's scope) and remove the
    DreamPress-only advice.
