# ShoalsAA Site Report Plugin

Code and documents for the AA District 1 (Area 1) website, shoalsaa.org.
Maintained by the District 1 Web-Committee Chair (webservant@shoalsaa.org).

This project is for a WordPress plugin that runs the site's reporting workflow
and email delivery itself:

- Send a self-contained daily email with the site's status and inventory.
- Generate and email a monthly plain-text status summary, including usage
  statistics.

The plugin is being built: version 0.1.0 is a skeleton with scheduling, an
admin page and email delivery, but no report sections yet. Development and testing happen in the local
Docker site first, then on <https://dev.shoalsaa.org>; nothing goes to the
live site until it has been tested and approved.

## Project files

- `site-report-plugin/` — plugin source as it is built.
- `docs/site-report-plugin-design.md` — the design (revised 20 November 2026:
  no phasing, fully contained in the plugin, no inbound endpoints).
- `docs/todo.md` and `docs/project-history.md` — open work and what has been
  done so far.
- `local-model/build-brief.md` — the brief for building the plugin with a
  local model; `local-model/prompt-chunking.md` covers how to feed it in parts.
- `docker-compose.yml` + `docker/` — authoritative local WordPress test
  environment (WordPress 7.1.5, PHP 8.4.27, MySQL 8.4.11, Mailpit v1.34.0),
  including its ports and test-only database configuration. Start it with
  `docker compose up -d --build`. See `docker/README.md` for plugin testing
  and `readme-Docker.md` for running, managing and restoring the local site.
- `tests/` — PHPUnit + Brain Monkey unit tests (run `composer install`, then
  `vendor/bin/phpunit`) and the staged integration test guidance.
- `.github/workflows/ci.yml` — CI: PHP lint, WordPress Coding Standards
  check (`composer lint`), unit tests, a boot check of the Docker stack, and
  a build of the plugin ZIP installed there with WordPress's upload
  installer, on every push and pull request. A `vX.Y.Z` tag publishes the
  ZIP as a GitHub Release.
- `site-report-plugin-to-zipfile.ps1` + `docs/deploy.md` — packages the
  plugin as `build/shoalsaa-site-report.zip`, which is installed by hand in
  WP Admin (Plugins → Add Plugin → Upload Plugin): dev first, live only with
  the webservant's approval. No SSH or secrets.

The plugin's reporting and delivery are self-contained. Earlier integration
approaches (WordPress Abilities / MCP Adapter / REST routes) are deferred and
are not part of the current scope.

## Documents that do NOT live here

The website manual (v3.3, Word, with screenshots) stays in Word for now;
versioned copies live on the webservant's OneDrive. The website succession
plan covers more than the website and has its own repository.

## Ownership and succession

This repository lives in the District 1 GitHub organization (`shoalsaa`), not
in any one person's account, so it moves with the office. The organization
should always have at least two owners, so the code and documents are never
stranded with a single account.
