# ITOMS Test Report

Last run: 2026-12-18, after Phase 2. **775 automated checks, 0 failing**, plus 4 manual checks.

## Environment (and its limits)

| | Tested | Production |
|---|---|---|
| PHP | 8.3.6 (Apache mod_php) | 8.4.28 |
| Database | MariaDB 10.11.14 | MariaDB 11.8.10 |
| Web server | Apache 2.4.58 with the project's own `.htaccess` | InfinityFree |
| Data | Your real export imported into a local **test** database | live |

Not tested: PHP 8.4, MariaDB 11.8, InfinityFree itself, outbound e-mail, offline behaviour in a real browser. Do not read this report as "InfinityFree compatible"; that claim waits for Phase 12.

## Automated suites (`php tests/<name>.php`)

The kit lives in `tests/`, needs only PHP CLI + curl, drives the app over HTTP (so Apache rules are exercised), and **refuses to run unless the database name contains `test`**. Server URL defaults to `http://127.0.0.1:8081` (override with `ITOMS_TEST_URL`).

| Suite | Checks | Result | What it proves |
|---|---|---|---|
| `assets_test.php` | 164 | pass | Regression for the reported defect; asset routes for all 6 roles; the full lifecycle |
| `route_collision_test.php` | 56 | pass | No folder or file can shadow an application URL; every service worker precache file and manifest icon exists |
| `crawl_test.php` | 546 | pass | 45 GET routes x 6 roles: no HTTP 5xx anywhere, permissions match the role matrix |
| `errorlog_test.php` | 9 | pass | Error reference format, failing SQL named in the log, parameter values and URL tokens not logged |
| `php -l` on all PHP | 0 failures | pass | Syntax |

### Asset lifecycle covered (as IT Manager, then every other role against the same routes)

Open register (empty state) -> add location and vendor (duplicate refused) -> register asset (tag generated, duplicate serial refused, validation) -> detail -> edit (stale write refused by version lock) -> assign (double assign refused, assignee notified) -> release -> transfer -> maintenance start (cannot assign while under maintenance) -> work finished -> link to a ticket (filed by a technician) -> QR label page -> CSV export -> search and combined filters -> history entries -> dispose (typed confirmation required; disposed asset cannot be edited) -> audit log entries written. Plus: bad CSRF token, unknown and non-numeric ids, out-of-range page, hostile search strings.

### Regression for the reported defect

Anonymous `GET /assets` and `/assets/` reach the application (redirect to login) instead of `301` then `403`; `static/css/app.css`, `static/js/app.js`, `static/icons/favicon.svg` are still served directly; `itoms_private/config/local.php` is not web-readable.

## Manual checks

| Check | Result |
|---|---|
| Asset list with an empty register rendered in headless Chrome | Shows the explanation, the three steps, **Register asset** and **Add locations & vendors** buttons |
| QR label rendered in headless Chrome | Renders; decoded with OpenCV to `ITOMS-AST-000001` (matches the tag) |
| Original upload reproduced the defect on Apache | Yes: `/assets` 301 then 403, Apache log: "Cannot serve directory ... assets/" |
| Fixed build under Apache | `/assets` reaches the app |

## Defects the tests themselves found (all fixed)

1. My first fix (a rewrite rule) still returned 301; the suite caught it and I replaced it with the folder rename.
2. Expired form returned HTTP 500 on Apache (status 419 unknown to Apache). Now 403.
3. Same 419 problem in the installer. Now 403.

## Known gaps (not yet tested)

Authentication flows end to end (password reset, disabled-account behaviour), ticket and loan lifecycles, knowledge base, monitoring, backups and restore, offline queue and sync in a browser, other-role write tests outside assets. These belong to Phases 3, 5, 11 and 12. The earlier knowledge-base tests mentioned in the brief were not in the zip.

## How to run

```
mysql -e "CREATE DATABASE itoms_test CHARACTER SET utf8mb4"      # test database only
# import your schema/export into it, point config/local.php at it, serve the folder with Apache on :8081
php tests/assets_test.php && php tests/route_collision_test.php && php tests/crawl_test.php && php tests/errorlog_test.php
```

## Appendix: route x role HTTP status matrix (baseline)

200 = opened, 403 = refused by permission, 404 = record not visible to that user (owner-scoped), 302 = redirected (signed-in users leave `/login`).

| Route | super_admin | it_manager | it_technician | employee | knowledge_editor | auditor |
|---|---|---|---|---|---|---|
| `/` | 200 | 200 | 200 | 200 | 200 | 200 |
| `/notifications` | 200 | 200 | 200 | 200 | 200 | 200 |
| `/tickets` | 200 | 200 | 200 | 200 | 200 | 200 |
| `/tickets/new` | 200 | 200 | 200 | 200 | 200 | 403 |
| `/tickets/6` | 200 | 200 | 200 | 404 | 404 | 200 |
| `/assets` | 200 | 200 | 200 | 403 | 403 | 200 |
| `/assets/new` | 200 | 200 | 403 | 403 | 403 | 403 |
| `/assets/export` | 200 | 200 | 200 | 403 | 403 | 200 |
| `/assets/reference` | 200 | 200 | 200 | 403 | 403 | 403 |
| `/assets/5` | 200 | 200 | 200 | 403 | 403 | 200 |
| `/assets/5/edit` | 200 | 200 | 200 | 403 | 403 | 403 |
| `/assets/5/label` | 200 | 200 | 200 | 403 | 403 | 200 |
| `/loans` | 200 | 200 | 200 | 200 | 200 | 200 |
| `/loans/new` | 200 | 200 | 200 | 200 | 200 | 403 |
| `/loans/4` | 200 | 200 | 200 | 200 | 404 | 200 |
| `/loans/4/receipt` | 302 | 302 | 302 | 302 | 404 | 302 |
| `/knowledge` | 200 | 200 | 200 | 200 | 200 | 200 |
| `/knowledge/new` | 200 | 200 | 200 | 403 | 200 | 403 |
| `/knowledge/6` | 200 | 200 | 200 | 200 | 200 | 200 |
| `/knowledge/6/edit` | 200 | 200 | 403 | 403 | 200 | 403 |
| `/monitoring` | 200 | 200 | 200 | 200 | 403 | 200 |
| `/monitoring/1` | 200 | 200 | 200 | 200 | 403 | 200 |
| `/users` | 200 | 403 | 403 | 403 | 403 | 403 |
| `/users/new` | 200 | 403 | 403 | 403 | 403 | 403 |
| `/users/1` | 200 | 403 | 403 | 403 | 403 | 403 |
| `/roles` | 200 | 403 | 403 | 403 | 403 | 403 |
| `/reports` | 200 | 200 | 403 | 403 | 403 | 200 |
| `/reports/tickets` | 200 | 200 | 403 | 403 | 403 | 200 |
| `/reports/workload` | 200 | 200 | 403 | 403 | 403 | 200 |
| `/reports/resolution` | 200 | 200 | 403 | 403 | 403 | 200 |
| `/reports/inventory` | 200 | 200 | 403 | 403 | 403 | 200 |
| `/reports/assignments` | 200 | 200 | 403 | 403 | 403 | 200 |
| `/reports/maintenance` | 200 | 200 | 403 | 403 | 403 | 200 |
| `/reports/warranty` | 200 | 200 | 403 | 403 | 403 | 200 |
| `/reports/loans` | 200 | 200 | 403 | 403 | 403 | 200 |
| `/reports/overdue` | 200 | 200 | 403 | 403 | 403 | 200 |
| `/reports/damage` | 200 | 200 | 403 | 403 | 403 | 200 |
| `/reports/uptime` | 200 | 200 | 403 | 403 | 403 | 200 |
| `/reports/incidents` | 200 | 200 | 403 | 403 | 403 | 200 |
| `/reports/activity` | 200 | 200 | 403 | 403 | 403 | 200 |
| `/audit` | 200 | 200 | 403 | 403 | 403 | 200 |
| `/settings` | 200 | 200 | 200 | 200 | 200 | 200 |
| `/admin/settings` | 200 | 403 | 403 | 403 | 403 | 403 |
| `/admin/backups` | 200 | 403 | 403 | 403 | 403 | 403 |
| `/admin/sync` | 200 | 200 | 200 | 200 | 200 | 200 |

## Phase 3 results (helpdesk)
`php tests/tickets_test.php`: 176 checks, 0 failed. Covers: ticket creation with snapshot and location, invalid enum fallback, role matrix for every new action, 8 simultaneous two-technician claim races (exactly one winner each time, one assignment row, one history row), transition rules, pending reasons, cancel reason, version conflicts, work reports (dedupe by client id, minutes, ETA, hidden from requester unless shared), tasks (cross-ticket id rejected), watchers and notifications, links, major incident, reassign with reason and history, release, mandatory structured resolution (each missing field), requester confirm/reopen with reason, staff close/reopen, duplicates, queues, workload page, print report (internal data hidden from requester), XSS escaping, migration screen permissions, refusal to run a migration twice, outdated-schema guard (302 for Super Admin, 503 for others).
Regression: assets 164, route collision 56, crawl 582 (48 routes x 6 roles), error log 9. Fresh-install path (schema.sql then seeder then migrations) verified on an empty database: 52 tables.
Limits: tested on PHP 8.3 / MariaDB 10.11, not on production's 8.4 / 11.8. Concurrency was tested with parallel HTTP requests against Apache, not under InfinityFree's CPU limits.

## Phase 4 results (asset lifecycle)
`php tests/lifecycle_test.php`: 168 checks, 0 failed. Covers: role matrix; CSV import dry run (valid rows, unknown category/location, duplicate serial in file and in the database, bad date/cost/condition, ignored columns, wrong extension, empty file, missing header, over 1 MB, over 500 rows), nothing written before commit, token-bound commit that cannot be repeated; CSV formula and leading-tab neutralisation in exports; bulk edit (validation, disposed skipped, versions bumped); acknowledgement (confirm, dispute needs a note, someone else cannot confirm, re-assign supersedes); employee ticket from own equipment; lost/stolen and found; maintenance schedules (bounds, completion advances date and writes a record, cross-asset id rejected); documents (type and content checks, stored outside web root, role-limited download); straight-line depreciation figures; audits (scope, found/missing/wrong place, IDOR across audits, closed audits locked, CSV report); licences (seat limits, duplicates, expired, seats cannot drop below use, XSS escaping); once-a-day alerts.
Bugs found by these tests and fixed: nested transactions during import (`Database::transaction` now re-entrant); `schema_version` could go backwards if a middle migration was re-run; a view used a class that was not aliased for views.
Regression: helpdesk 176, assets 164, route collision 60, crawl 726 (fixtures added for audits, documents, licences), error log 9. Total 1,303 checks.

## Phase 5 results (knowledge base)
`php tests/knowledge_test.php`: 85 checks, 0 failed. Covers: samples page and load/remove restricted to `settings.manage`; load is idempotent (101 articles, unique keys, each published with a version row, 9 categories, IT-staff-only visibility preserved); employees cannot open IT-staff articles and do not see them in the index or in suggestions; view counts; zero-result search logging and the short-query rule; featured limit of 6, draft cannot be featured, only publishers can feature; overdue and expired banner, review resets the date, review filter shown to publishers only; once-per-day review alert reaching publishers and not employees; attachments (editor only, .php and a fake .pdf rejected, random stored name, download follows article visibility, sign-in required); markup in title, fields, tags and search term is escaped; removal keeps rated, edited and featured samples and leaves hand-written articles alone.
Crawl now includes fixtures for `/knowledge/attachments/{id}`: 762 checks (63 routes x 6 roles).
Regression: helpdesk 176, assets 164, route collision 60, lifecycle 168, error log 9. Total 1,424 checks, 0 failed.
Limits: the 101 articles are generic Windows/macOS guidance written for this release. They have been linted and loaded, and their structure is tested, but a person who knows your environment should read them before you publish them to staff. Nothing in them is a statement of your policies.

## Phase 6 results (Learning hub)
`php tests/learning_test.php`: 132 checks, 0 failed. Covers: role matrix for every page; twelve unsafe or malformed links (javascript:, data:, file:, ftp:, embedded credentials, spaces, quotes, markup, oversize, no host) refused and nothing stored; the approval workflow (submit, notify approvers, reject with reason, resubmit, approve, archive, direct publish by approvers, drafts private, authors cannot approve or edit published items); IT-staff-only visibility including the redirect route; counted click-through redirect with no-referrer and `rel="noopener noreferrer"`, and a tampered stored link is never followed; escaping of markup in title, description, tags and search; favourites, progress (invalid value ignored, labelled self-reported), feedback moving votes without double counting; reports (duplicates refused, counts visible to managers only); training requests (bad link refused, reply and notification, ten-open limit); certificates (private, owner-only delete, bad link and date refused); categories and platforms; filters; featured limit; sample load, idempotence and safe removal.
Bug found by these tests and fixed: submitting a resource straight into review did not notify approvers (only a later status change did).
Crawl now includes a learning fixture: 858 checks (71 routes x 6 roles). A fresh database built from `schema.sql` plus migrations 0002 to 0005 gives 69 tables and 0005 can be applied twice.
Regression: knowledge 85, assets 164, route collision 62, lifecycle 168, helpdesk 176, error log 9. Total 1,654 checks, 0 failed.
Limit: link health is not checked automatically. A dead link stays visible until someone reports it.

## Phase 7 results (assistant)
`php tests/assistant_test.php`: 183 checks, 0 failed. Needs no setup: it starts `tests/mock_ai.php` itself on 127.0.0.1:8090 as a stand-in provider. Covers: access for every role, sign-in and CSRF; each page in the assistant's registry exists in `routes/web.php` with the same permission; employees are never pointed to Users, Audit log, Backups or Database updates; articles and learning resources follow visibility (IT-only hidden from employees, drafts never offered); count questions are scoped (staff see totals, employees only their own); asking never creates or deletes records; the one data-changing action needs a confirmation token that is single-use, owner-only and rejects made-up tokens; escaping; the usage table has no column that could hold the question; 30 questions per minute then 429; assistant switched off or `assistant.use` removed; AI settings (bad addresses and model names refused, cannot enable without a key, key encrypted on disk and never shown or stored in the database); AI used only when rules are unsure and only the typed text plus a list of request types is sent (no user, ticket or article data); provider choosing a forbidden or unknown intent changes nothing; garbage, HTTP 500, slow (timeout), wrong key and provider-offline all fall back to rules.
Bugs found by these tests and fixed: the layout referenced the assistant class without a namespace (every page 500); the page registry listed Software licences under the wrong permission; article ranking let weak words ("will", "not") bury the right article.
Crawl now 73 routes x 6 roles = 882 checks. Full run: assistant 183, learning 132, knowledge 85, assets 164, route collision 64, crawl 882, error log 9, helpdesk 176, lifecycle 168. Total 1,863, 0 failed.
Note: one full run showed 2 lifecycle failures while the local database and web server had stopped partway through a long pause. Five reruns afterwards, including crawl then lifecycle in order, were clean. Treated as an interrupted test stack, not a product fault, but not reproduced so not proven.
Limits: the real AI path was tested only against the mock. No real provider was contacted, and InfinityFree may block outbound HTTPS, in which case the assistant silently stays on rules. Offline behaviour of the finder (menu filter) is covered by a code check, not a browser run.

## Phase 8 results (Control Centre)
`php tests/controlcentre_test.php`: 167 checks, 0 failed. Covers: every page and every POST refused for all non-Super-Admin roles; dashboard numbers match the database and show no secrets; modules (off means 404 for pages, sub-pages and form posts even for a Super Admin; menu entry and assistant stop offering it; all plain learning pages checked; core cannot be turned off; dependency rules both directions; data survives; changes audited); custom fields (definition rules, 15 per form limit, all 8 types validated server side, required enforced with no record created on error, escaping, link safety, retire vs delete, tickets and assets kept apart even with the same id number); policies (range checks, audit retention floor, colour validation and a tampered colour never printed, password minimum applied, lock threshold and lock time applied and the default restored); housekeeping (auto-close only the right ticket, system close in history and audit, idempotent; notification and audit retention; once per day on the first request); custom roles (starts read-only, duplicate and blank refused, built-in and in-use roles cannot be deleted).
Bugs found by these tests or the runs around them: none in the new code beyond test slips. A real finding in older tests: the asset lifecycle suite left about 20 "Equipment problem" tickets behind on every run, which eventually pushed the helpdesk test's new ticket onto page 2 of the unassigned queue and also made lifecycle fail intermittently. Both suites now clean those up. This is the likely cause of the two lifecycle failures I called an interrupted stack after Phase 7, so that explanation was probably wrong.
Crawl 942 checks (79 routes x 6 roles + fixtures). Full run: control centre 167, assistant 185, learning 132, knowledge 85, assets 164, route collision 64, crawl 942, error log 9, helpdesk 176, lifecycle 168. Total 2,092, 0 failed. Fresh database from `schema.sql` plus migrations 0002 to 0007 works and 0007 applies twice.
Limits: custom fields are not carried by offline-created tickets, and ticket answers are collected at creation only (staff cannot edit them afterwards yet). The monthly or daily housekeeping needs someone to sign in; on a quiet site it runs late, not never.

## Phase 9 results (ITSM)
`php tests/itsm_test.php`: 286 checks, 0 failed. Covers the role matrix for every new page, problems (status rules, known error needs cause and workaround, stale version refused, ticket linking and notifications, escaping), changes (11 kinds of invalid input, required plans, separation of duties for managers and super admin, auto-approval only for standard low-risk, scheduling rules and equipment clashes, start outside window recorded, outcome and review rules, emergency path), catalogue (validation, tampered answer fields, hidden items, deleted items keep their tickets), onboarding and offboarding (template snapshot, assignee-only ticking, equipment and account checks), module switches (404 for pages and posts, menu entry gone, nothing created while off), reports compared with independent queries, and the CA bundle.
Crawl is now 102 routes x 6 roles (1,230 checks). Assistant 197, route collision 72.
Full run, three times in a row: 2,686 checks, 0 failed (itsm 286, control centre 167, assistant 197, learning 132, knowledge 85, assets 164, route collision 72, crawl 1,230, error log 9, helpdesk 176, lifecycle 168). Fresh database from `schema.sql` plus migrations 0002 to 0008 builds, and 0008 applies twice.
Flaky test found and fixed: the asset lifecycle suite failed about once in four full runs (an asset "acknowledged" when it should be pending, a missing maintenance record). Root cause, proven by dumping the rows: `assets_test.php` truncates `assets` with foreign keys off, which restarts ids at 1 and leaves orphan acknowledgement and schedule rows; a later test then created an asset with the same id and inherited them. It is a test isolation bug, not an application bug. The assets suite now clears dependent rows. My earlier two explanations (interrupted services, leaked tickets) were wrong or incomplete.
Limits: CA bundle verified for loading and trust logic against a local TLS server, not against a public HTTPS site, because this sandbox blocks outbound hosts. Change windows are entered and shown in UTC. Problems and changes are not on the offline queue.

## Phase 10 results (UI)
`php tests/ui_test.php`: 45 checks, 0 failed. A real finding: the Control Centre table had no row headers (fixed). A screenshot pass in Chrome showed no layout problems at desktop and phone widths. Limit: this is a structure and accessibility check, not a screen-reader test.

## Phase 11 results (offline)
`php tests/sync_test.php`: 75 checks, 0 failed (transport limits, replay safety for every op type, permission rules, spoofed fields ignored, no data leaks in boot data). `node tests/browser/offline_browser.js`: 24 checks in real Chrome (service worker control, offline queueing of ticket, note, work report and KB draft, drain on reconnect with exactly one of each, logout and user-switch purge). Removing the purge made the test fail, so it does check it. Needs `puppeteer-core` and Chrome; neither is shipped.
Limits: custom fields are not carried by offline tickets; problems and changes are not queued; offline KB drafts are not submitted for review.

## Phase 12 results (security and deployment)
`php tests/security_test.php`: 70 checks, 0 failed. Turning the reset throttle off made it fail, so it does check it.
Final full run: itsm 286, control centre 167, assistant 197, learning 132, knowledge 85, assets 164, route collision 72, crawl 1,230, error log 9, helpdesk 176, lifecycle 168, UI 45, sync 75, security 70 = 2,876 checks, 0 failed, plus 24 browser checks (before Phase 13).
One test needed an update: the dashboard test still looked for a table cell that Phase 10 turned into a row header.
Demo seed: runs on an empty database only (refuses without `--yes-this-is-a-demo`, refuses when tickets or assets exist), creates 10 people at `@demo.invalid`, 18 assets, 20 tickets, a problem, 2 changes and a catalogue request. A fresh install of migrations 0002 to 0009 was verified.
Not tested: PHP 8.4 and MariaDB 11.8 (only 8.3 and 10.11 were available; a static scan for 8.4 deprecations was clean), real outbound AI calls (mock only), TLS to public hosts, and the production-environment refusal of the demo seed on its own.

## Phase 13 results (Training centre)
`php tests/learning_test.php` was rewritten: 218 checks, 0 failed. It covers page access for all six roles from the real permission lists, validation, draft privacy, author versus approver rights, department targeting, progress rules, file upload safety (disguised, oversized and script files refused), private file serving, ordering and featuring limits, categories, escaping, deletes that clean up files, the progress report and CSV export (including spreadsheet formula neutralising), starter lessons, and the backed-up cleanup (wrong confirmation does nothing, backup file and archive rows exist, users, tickets and assets untouched).
Mutation checks: removing the department filter, the typed confirmation or the file delete each made the test fail.
Other suites were updated for the new pages (assistant, control centre, crawl, UI) and all pass. Final full run: 14 files, 0 failed.
Fresh install: migrations 0002 to 0010 apply on an empty database (93 tables) and the demo seed publishes 20 lessons with progress for three demo people.
Not tested: video seeking, very large files on InfinityFree limits, and the browser pages with a screen reader.

## Migration runner hardening (after a live upgrade problem)
`php tests/migration_test.php`: 23 checks, 0 failed. Covers a skipped version below applied ones (pending, not baseline), stale duplicate files (detected, refused, both names shown), order enforcement, and that the real migrations folder has no duplicate or missing numbers and ends at ITOMS_SCHEMA_VERSION. Reverting the baseline rule made it fail.
Full run after Phase 13 and the migration hardening: 15 files, 2,985 checks, 0 failed, plus the 24-check Chrome offline test.

## Back arrow (navigation)
Every inner page now shows "Back to ..." above its title, worked out from the address (`back_target()` in `app/Helpers/forms.php`): it climbs to the nearest page that exists, with Control Centre pages going back to the Control Centre. Top-level pages and the dashboard show none. The old text breadcrumbs were removed to avoid two navigation lines. `php tests/backlink_test.php`: 64 checks, 0 failed (arrow present with the right target and label on 12 inner pages, absent on 10 top-level pages, target pages open, one arrow per page, query text never reaches the link). Full run: 16 files, 3,049 checks, 0 failed.
- Update guard: when a database update is waiting, people who are not signed in are now sent to the sign-in page (before, they got a 503 and could not reach the update screen). Checked: anonymous 302 to /login, Super Admin 302 to /admin/migrations, employee 503.

## Monitoring: certificate verification fallback
After a live report of sites showing down with "unable to get local issuer certificate", the checker now tries the bundled CA list and, if that cannot verify the site (curl errors 60 and 77), retries with the host's own list. The error text also hints at an incomplete certificate chain, the usual cause when a site opens in a browser. Suites still pass (itsm 286, security 70, crawl 1,230). NOT tested against a real failing TLS site: the address guard blocks local targets and the sandbox has no public network access.

## Phases 14 and 15, privacy merge (executed 2026-12-20)
| Suite | Result |
|---|---|
| assistant_chat_test (new, mock provider) | 67 passed |
| tests/browser/assistant_chat_browser.js (new, Chrome) | passed (rendering, XSS-inert reply, history, feedback, phone width) |
| workflow_test (new) | 106 passed |
| security_test (added employee monitoring checks) | 74 passed |
| crawl_test (now 109 routes x 6 roles) | 1,314 passed |
| assistant, assets, backlink, controlcentre, errorlog, itsm, knowledge, learning, lifecycle, migration, route_collision, sync, tickets, ui | all passed, 0 failed |
Clean install check: schema.sql plus migrations 0002-0013 on an empty scratch database gave 97 tables, schema 13, 12 migrations ok, no monitoring permission on the Employee role.
Not tested: real OpenAI traffic, real cron, PHP 8.4, MariaDB 11.8.
