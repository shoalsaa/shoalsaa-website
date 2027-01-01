# Stage 1: Local test site (Docker)

A throwaway copy of WordPress on your own machine for basic integration
testing of the site-report plugin before it is deployed to dev.shoalsaa.org,
without touching dev or the live site. The stack pins WordPress 7.2,
PHP 8.4.29 (matching the live site; set in `docker/Dockerfile`), MySQL
8.4.13 and Mailpit v1.34.0. When the live site's PHP or MySQL version moves,
update the pins to match. The MySQL image matches upstream 8.4.13; its
Ubuntu package build suffix on the live site is distribution-specific.

The root `docker-compose.yml` is the authoritative source for the local
services, ports, database configuration, and test-only credentials. Keep
environment values there rather than maintaining separate copies in docs.
Setup notes and the WPvivid restore procedure are in `readme-Docker.md`.

## Prerequisites

- Docker Desktop installed and running.
- This repository cloned locally.

## Start it

From the repo root, in PowerShell:

```powershell
docker compose up -d --build
```

`--build` builds the local WordPress image the first time and rebuilds it
only when `docker/` changes. To also refresh the base images, run
`docker compose build --pull` first. Check that all three services are
running with `docker compose ps`.

On first start with an empty database, WordPress installs itself: site
title "ShoalsAA Local Test" and administrator `districtone`, with the
local-only password set in `docker-compose.yml`. There is no install screen.
Open <http://localhost:8080/wp-admin> and sign in. These credentials are for
this local stack only; the bootstrap never changes an already-installed
site, so a restored backup keeps its own users and passwords.

Install Post SMTP in the local WordPress site and configure its SMTP host as
`mailpit`, port `1025`, with no authentication or encryption. This uses the
internal Docker service and avoids the real SMTP relay. Configure this before
testing email; the Mailpit container by itself does not redirect WordPress
mail. Open http://localhost:8025 to view captured messages.

The database uses the `mysql_data` volume. Volumes from earlier Compose
versions (an early MariaDB volume, and `shoalsaa-website_db_data` from a
`mysql:8.4` revision) are not used and are left untouched; check what they
hold before deleting them (`docker volume ls`).

## Test the plugin

This is Stage 1 of the testing plan. Complete it before Stage 2 on
`dev.shoalsaa.org`, as described in `docs/site-report-plugin-design.md` §8.

1. Put the plugin code in `site-report-plugin/` (it is mounted into the
   container at `wp-content/plugins/shoalsaa-site-report`, so edits are live).
2. In the local WP Admin: Plugins > ShoalsAA Site Report > Activate.
3. Use the plugin's admin buttons to trigger the daily and monthly email
   reports.
4. Verify message delivery in Mailpit, report structure and local origin
   URL. Check scheduling, the failed-backup notification, disabled-schedule
   warning, and unavailable-data behavior. 

## Notes

- A bare install has no site content, Burst, or WPvivid data. Either install
  Burst Statistics and WPvivid Backup from Plugins > Add New, or restore a
  WPvivid migrate backup of dev.shoalsaa.org (see `readme-Docker.md`). A
  restored copy holds real users, form entries and mail settings: keep backup
  files in `local-backups/` (git-ignored), never commit them, and point Post
  SMTP at Mailpit before any test run. Local figures are still not production
  figures.
- WordPress calls itself at `http://localhost:8080` for loopback, REST API
  and WP-Cron requests. Inside the container `localhost` is the container
  itself, so the image has Apache listen on 8080 as well as 80
  (`docker/Dockerfile`). Without it, Site Health reports critical REST API
  and loopback errors and scheduled events do not run on their own.
  Rebuild after pulling this change: `docker compose up -d --build`.
- Expected Site Health items on a restored copy: "Background updates are not
  working as expected" is deliberate (Webcraftic Updates Manager blocks all
  updates on the district sites, including minor core updates), and the
  no-HTTPS, caching and inactive plugin/theme notices are normal locally.
- Changing the WordPress pin does not update an existing local site: core
  lives in the `wordpress_data` volume, which the image fills only when it is
  empty. Update WordPress and the plugins in the local WP Admin; `docker
  compose up -d --build` applies the PHP and MySQL pins. Dump the database
  first.
- Stop with `docker compose down`. Add `-v` to wipe the database and start
  completely fresh: `docker compose down -v`. ASK for permission before doing this.
- Nothing here talks to shoalsaa.org, dev.shoalsaa.org, or DreamHost directly.
- All plugin code should meet the WordPress coding standards (see <https://developer.wordpress.org/coding-standards/wordpress-coding-standards/php/>). Set up VS Code with the recommended extensions (`.vscode/extensions.json`).
- Check the plugin against the standards with `composer lint` (rules in `phpcs.xml.dist`); `composer lint:fix` fixes what it can automatically. WPCS is already a dev dependency, so `composer install` sets it up. CI runs the same check.
