# Build brief for a local model (Ollama)

Use this brief when asking a local coding model to build the contained
site-report plugin. The webservant reviews everything before it is
uploaded anywhere.

## Read first

`docs/site-report-plugin-design.md` — read it fully. It is the spec. This
brief turns it into build steps; where the two differ, the design document
wins.
The 20 November 2026 revision establishes the current architecture:
implement one plugin, contained entirely within WordPress, with no public
inbound endpoints. The plugin collects data internally, schedules its own
reports with WP-Cron, and sends them with `wp_mail` through Post SMTP.

The daily report is a factual inventory email sent at 08:00. The monthly
report is also plain email text, sent every Sunday only when that Sunday is
the last Sunday of the month. The first scheduled run is Sunday 29 November
2026.

Default recipient: <webservant@shoalsaa.org>. Make the recipient
configurable. Do not place any password, token, credential, or secret in
the code.

## Model choice (local environment)

This project does not require a particular model, quantization, temperature,
context size, or computer. Choose a code-capable model that fits the
implementer's available hardware when work begins. The plugin and its
acceptance criteria must not depend on this local tooling choice.

For historical reference only, Rob's current local profile (21 November
2026) is `code-specialist`, based on
`qwen2.5-coder:7b-instruct-q4_k_m`, with temperature 0.10 and a configured
4,096-token context, on a Dell XPS 8940 with a GTX 1660 Ti (6 GB VRAM).
This is an example profile, not a requirement or a guarantee that it will
remain installed or suitable. A future chair may select a different base
model and settings for their hardware.

## Prompt sizing and task chunking

There is no project-wide fixed context-window limit. Check the selected
model's actual configured context when preparing prompts. Include only the
shared requirements, task-specific design sections, relevant code, and
references needed for that task; leave room for the model's response. Use
the target model's tokenizer when available. The chunks below are a
workflow aid, not a restriction: combine or split them as appropriate for
the chosen model and task, while keeping implementation progress in files
rather than relying on chat memory.

## Verified data sources (already researched — do not re-research)

Use design Appendix C, "Data sources: verified storage and implementation
design". It was checked on 2 December 2026 against the installed plugin code
and the restored live data, and it replaces the 17 November notes that used
to be here. In short:

- **Cloudflare (C.1).** App for Cloudflare stores no analytics in WordPress.
  Read only its `app_for_cf` option (`cfZoneId`, `cloudflareAuth.token`, or
  `email` + `api_key`), then make one read-only `wp_remote_post()` GraphQL
  request to Cloudflare for the period's daily rows
  (`httpRequests1dGroups`). Sum the daily figures, but take unique visitors
  from the period total. Do not call App for Cloudflare's classes.
- **Burst (C.2).** Use `\Burst\Admin\Statistics\Statistics_Data::get_data()`
  and `get_datatables_data()`, guarded by `class_exists()` and
  `method_exists()`. Write no SQL against Burst tables and add no SQL
  fallback. There is no `burst_daily` table.
- **WPvivid (C.3).** Schedule: WP-Cron event `wpvivid_main_schedule_event`
  plus option `wpvivid_schedule_setting`. Last backup: row
  `wpvivid_last_msg` in WPvivid's own table `{base_prefix}wpvivid_options`,
  with `wp_options` as the fallback. History: option
  `wpvivid_backup_reports`. Never call `WPvivid_Option::get_option()`,
  because it can create a table.

## Shared constraints (every chunk)

- Read-only by design. No inbound REST or reporting endpoints and no code
  that updates, installs, activates, or changes anything on the site.
- No secrets, keys, tokens, or credentials anywhere in the code.
- All plugin PHP must meet the WordPress Coding Standards:
  <https://developer.wordpress.org/coding-standards/wordpress-coding-standards/php/>.
- Every email (daily and monthly) states the origin site's own URL at the
  top (never a hardcoded live URL). Any data source that cannot be reached
  is stated as not checked — never invent a number.
- Schedule times and report dates use the site's WordPress time zone
  (America/Chicago on the district sites), not UTC.
- Do not modify the design document.

## The chunks

Work through these in order, one chat (or one prompt) per chunk.

**Chunk 0 — skeleton and scheduling.** Plugin in `site-report-plugin/`, slug
`shoalsaa-site-report`, version 0.1.0, for WordPress 7.1.5 / PHP 8.4.27.
Main file with the plugin header, activation that does nothing but
record the version, and `readme.txt` with installation + testing notes.
Register the daily 08:00 WP-Cron event and a custom interval for the
Sunday 07:00 last-Sunday-of-the-month check, both in the site time zone. Provide admin buttons for manually triggering both
reports during development and testing.

**Chunk 1 — inventory and changes.** Internal inventory collection:
site URL,
WordPress / PHP / MySQL versions, active theme + version, all plugins
(name, version, active/inactive, auto-update status) including must-use,
and updates pending. WordPress APIs: `home_url()`, `get_bloginfo()`,
`phpversion()`, `$wpdb->db_version()`, `wp_get_theme()`,
`get_plugins()`, `get_mu_plugins()`, `wp_get_update_data()`.
Keep two inventory snapshots in separate WordPress options: a daily
snapshot and a monthly snapshot. The daily report diffs against the daily
snapshot and then replaces it; the monthly report diffs against the monthly
snapshot and then replaces it. Manual (admin-button) runs compare but never
replace a snapshot. The daily run must never overwrite the
monthly snapshot, so the monthly report shows changes from the prior month,
not the prior day. If a snapshot does not exist yet, say so in the report
and save the baseline. Report version moves and plugins added or removed. Store `site_url` and `taken_at` in each
snapshot; a snapshot whose `site_url` differs from `home_url()` was copied
by a DreamHost import and is treated as missing (design C.5). Content-edit
tracking is out of scope.

**Chunk 2 — backup status.** Collect WPvivid version, schedule (enabled,
recurrence, next backup), last backup (time) and last result, following
design C.3, including its last-result table (a stalled `running` backup
counts as failed). Include the same schedule-status
fields in both the daily and monthly emails. If the last backup failed,
make it prominent notification in the daily email and retain it in the
monthly email. If Schedule Status is not Enabled, add a WARNING in both
emails. Report only the displayed schedule fields; do not validate or
restore backup archives.

**Chunk 3 — usage statistics.** Collect Burst visitors, pageviews,
sessions and the top 10 pages for the reporting period through Burst's own
query class (design C.2). Collect Cloudflare figures for the same period
with one GraphQL request, using App for Cloudflare's stored zone ID and
token (design C.1): unique visitors, total requests, percent cached, data
served, data cached, threats, and how many days were returned out of how
many. The reporting period is whole days in the site time zone, from the
date of the previous monthly run through the day before this run (first
run: from the 1st of the month), as set out in design C.4. If a source,
credential or API cannot be reached, report it as not checked, with the
reason.

**Chunk 4 — daily email and sending.** Assemble the daily plain-text
inventory email: origin URL at the top, inventory, changes since the daily
snapshot, updates pending, and the WPvivid backup status (with the failed-
backup notice and disabled-schedule WARNING). Write the shared sending code
used by both reports: send to the configurable recipient with `wp_mail`
(delivered by Post SMTP).

**Chunk 5 — monthly email.** Assemble the monthly plain-text status email
and send it with the Chunk 4 sending code. Include origin URL at the top,
reporting period,
inventory, changes, updates, the exact same WPvivid backup status fields
used in the daily email, Burst figures, and the monthly Cloudflare figures
from Chunk 3 (design C.1). When Cloudflare cannot be reached, state
plainly that it was not checked instead of inventing or repeating an old
number.

**Chunk 6 — tests.** PHPUnit + Brain Monkey unit tests in `tests/Unit`
(see `tests/README.md`): snapshot diffing, report assembly, email content,
and scheduling logic. Run `composer install`, then `vendor/bin/phpunit`.
Check all plugin PHP against the WordPress Coding Standards with
`composer lint` (rules in `phpcs.xml.dist`); it must report no errors. Verify the
Docker stack, activation, scheduled-event registration, manual buttons,
email delivery, and both email formats.

## Deliverables

- The complete plugin in `site-report-plugin/`.
- `includes/` PHP classes.
- `readme.txt` with installation and testing notes.
- `BUILD-NOTES.md` in the plugin folder: public-source verification with
  links, every item still needing live verification, and a staged test
  checklist: Stage 1 local Docker basic integration (`docker/README.md`),
  followed only after it passes by Stage 2 data verification on
  dev.shoalsaa.org.
- A dev-site test document when one is needed, for example
  `docs/dev-site-test.md`. Keep it outside `site-report-plugin/`, because
  the packaging script puts everything in that folder (except `README.md`)
  into the ZIP installed on the sites.

## Test it

**Stage 1 — local Docker:** run `docker compose up -d --build` from the repo root,
open <http://localhost:8080>, activate the plugin, trigger both reports,
verify scheduling and Mailpit delivery, report structure, warnings, and
unavailable-data behavior. Do not treat local data as production data.

**Stage 2 — staging:** only after Stage 1 passes, install the
release ZIP on dev.shoalsaa.org (see `docs/deploy.md`) and compare each data source and both emails against the
admin screens. Do not install on the live site without the webservant's
explicit approval.
Use `docker-compose.yml` as the source of truth for local test environment
values; do not duplicate or assume its database credentials elsewhere.
Configure local Post SMTP to use the Mailpit service on port 1025 and
inspect captured messages at <http://localhost:8025>.

## Deprecated scope

The earlier WordPress Abilities API / MCP Adapter / REST-route split is
not part of the current build. It was phased out in the 20 November 2026
design revision. Do not add public inbound reporting endpoints. If MCP or
external reporting is revisited later, treat it as a separate design and
build phase.
