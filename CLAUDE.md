# CLAUDE.md

Context for Claude Code on any machine. Claude Code history does not carry
between computers, so anything a new session needs to know belongs here or in
the docs it points to.

## What this repository is

Code and documents for the AA District 1 (Area 1) website, shoalsaa.org,
owned by the `shoalsaa` GitHub organization. It is **not** the website
itself. It holds:

- Project docs (`docs/`), with the design in
  `docs/site-report-plugin-design.md`. That file is the build specification
  and wins over everything else, including `local-model/build-brief.md`.
- The **site-report WordPress plugin** (`site-report-plugin/`). Version 0.1.0
  is a skeleton (build-brief chunk 0): scheduling, the Tools → Site Report
  admin page and email delivery; the report sections come next. It sends a daily
  inventory email and a monthly plain-text status report to
  webservant@shoalsaa.org via WP-Cron and `wp_mail` (Post SMTP).
- A local Docker WordPress test stack, CI, and a DreamHost deploy workflow.

Out of scope for the plugin: REST routes, WordPress Abilities, MCP Adapter,
PDFs or attachments, and any writes outside its own options and cron events
(it is read-only by design; see design doc §2 and §7).

## Layout

| Path | Purpose |
| --- | --- |
| `docs/` | Design, `todo.md`, `project-history.md`, `deploy.md`, `claude-status.md` (review log of conflicting instructions). `docs/README.md` indexes it. `docs/archive/` is historical only. |
| `site-report-plugin/` | Plugin source. Deployed as `wp-content/plugins/shoalsaa-site-report/`. |
| `local-model/` | Brief and prompt-chunking notes for building the plugin with a local model. |
| `docker-compose.yml`, `docker/` | Local WordPress stack. Compose is the source of truth for ports, DB settings and test credentials. |
| `readme-Docker.md` | Running, managing and restoring the local site (WPvivid restores). |
| `docker/README.md` | Stage 1 plugin testing on the local site. `docker/restore-log.md` records each restore. |
| `tests/` | PHPUnit + Brain Monkey unit tests and test-stage guidance (`tests/README.md`). |
| `.github/workflows/` | `ci.yml` and `deploy.yml`. |

## Working environment

Rob works from two Windows machines (desktop `D:\Github_projects\shoalsaa-website`,
laptop `C:\GitHub\shoalsaa-website`). Give commands for PowerShell, run from the
repository root. Pull before starting work on either machine. The local Docker
site (with the restored copy) is on the desktop only; the laptop has no Docker,
so Stage 1 and anything needing the local site happen on the desktop.

## Local WordPress (Docker)

```powershell
docker compose up -d --build   # start; builds the image when docker/ changes
docker compose ps              # all three services should be running
docker compose down            # stop
```

- WordPress: <http://localhost:8080> (admin `districtone`, local-only password
  in `docker-compose.yml`). Mailpit inbox: <http://localhost:8025>.
- Pinned: WordPress 7.1.5, PHP 8.4.27, MySQL 8.4.11, Mailpit v1.34.0. Keep pins
  in step with the live site.
- `site-report-plugin/` is mounted into the container, so edits are live.
- For email tests, set Post SMTP to host `mailpit`, port `1025`, no auth/TLS.
- **Ask before running `docker compose down -v`**: it deletes the database
  and WordPress volumes.
- WPvivid backups go in `local-backups/` (git-ignored). Never commit backups;
  a restored copy contains real users and mail settings.

## Tests and lint

```powershell
composer install
composer test        # PHPUnit (vendor/bin/phpunit)
composer lint        # WordPress Coding Standards, rules in phpcs.xml.dist
composer lint:fix    # auto-fix what phpcbf can
```

Only `site-report-plugin/` is linted. Real unit tests land with the plugin;
`tests/Unit/SanityTest.php` only proves the harness runs.

CI (`ci.yml`, every push and PR): PHP 8.4 syntax lint of plugin files, WPCS
check, unit tests, and a boot check of the Docker stack.

## Workflow: test before merge

A merge to `main` is a deploy: every green CI run on `main` copies the plugin
to dev.shoalsaa.org. CI does not run Stage 1. So:

1. Do plugin work on a branch, never directly on `main`.
2. Run **Stage 1** on the local Docker site from that branch (activate the
   plugin, trigger both reports, check Mailpit, scheduling, warnings and
   unavailable-data handling; see `docker/README.md` and design doc §8).
3. Merge through a pull request only after Stage 1 passes. The merge starts
   **Stage 2** on dev (compare report data with the admin screens).
4. Docs-only changes may merge without Stage 1; they deploy nothing.

Nothing goes on the live site without Rob's (the webservant's) explicit
approval.

## Deploy (DreamHost)

`deploy.yml` rsyncs `site-report-plugin/` over SSH to DreamHost (sites sit
behind Cloudflare). Details and one-time setup: `docs/deploy.md`.

- **dev**: automatic after CI passes on `main`.
- **live**: manual only (Actions → Deploy plugin → Run workflow → `live`),
  from `main`, gated by a required reviewer.
- It never activates the plugin; activation is manual in WP Admin. It does
  nothing until `site-report-plugin/` has PHP files.

## Conventions

- Plugin code follows WordPress Coding Standards. Text domain
  `shoalsaa-site-report`; prefix globals with `shoalsaa_site_report`,
  `ShoalsAA_Site_Report` or `SHOALSAA_SITE_REPORT`. Minimum WordPress 7.1.
- No secrets in code or docs. Docker credentials are local placeholders only.
- Branch names like `docs/<topic>` or `chore/<topic>`; commit subjects like
  `Docs: ...`. Changes reach `main` through pull requests.
- Keep environment values in `docker-compose.yml`, not copied into docs.
- When docs change, keep `README.md`, `docs/README.md` and this file in step.
  Record design decisions in `docs/project-history.md` and open work in
  `docs/todo.md`. Log instruction conflicts found in a review as a dated
  entry in `docs/claude-status.md`.
- Dates in docs are written like "27 November 2026"; the site time zone is
  America/Chicago.
