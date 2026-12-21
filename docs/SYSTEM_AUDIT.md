# ITOMS System Audit (Phase 1)

Date: 2026-12-18. Scope: the uploaded `ITOMS.zip` (v1.0.0) and the database export zip.
The original upload was kept untouched; all work was done on a copy.

## 1. How the audit was done

| Method | What it covered |
|---|---|
| Read the code | All 11 controllers, 12 services, core classes, middleware, helpers, routes, permissions config, installer, tools, service worker, offline JS, the asset views |
| `php -l` on every PHP file | 0 syntax errors |
| Route check script | 86 routes: every controller method exists, every permission slug exists, no duplicates |
| Real database | Your SQL export imported into MariaDB 10.11 (46 tables, 45 foreign keys) |
| Real web server | Apache 2.4.58 + mod_php 8.3 with your unmodified `.htaccess`, which is what exposed the Assets defect |
| Route x role crawl | Every GET route opened as all 6 roles: 0 server errors |
| Headless Chrome | Rendered the asset list, the empty state and the QR label; the QR decoded back to the asset tag |

Environment limits (be aware of these): production runs PHP 8.4.28 and MariaDB 11.8.10 on InfinityFree. I tested PHP 8.3.6, MariaDB 10.11.14 and Apache 2.4.58. InfinityFree itself, outbound mail, and real browser offline behaviour were **not** tested.

## 2. Architecture

Custom lightweight MVC, no framework, no Composer (PHPMailer vendored).

- `index.php` front controller, `Router` (regex routes in `routes/web.php`, each with a permission slug), `AuthMiddleware`, `PermissionMiddleware`, `CsrfMiddleware`.
- `Controllers/` (thin) call `Services/` (business rules, transactions). `Models/` are one-line active records.
- Views are plain PHP with `e()` escaping; layouts `app`, `auth`, `bare`.
- Private code lives in `htdocs/itoms_private/` protected by `.htaccess` deny rules (InfinityFree has no folder above `htdocs`).
- Offline: `service-worker.js` (shell cache) + `offline.js` (IndexedDB queue, `/api/sync`).
- Config: `config/local.php` written by the installer (not in source control).

## 3. Existing-functionality inventory (nothing below may be removed)

| Module | What exists today |
|---|---|
| Authentication | Login with lockout (5 failures/email, 25/IP per 15 min), logout, forgot/reset password (hashed one-hour token, no user enumeration), suspended accounts blocked, session revocation, Argon2id/bcrypt, `Session::regenerate()` on login |
| Dashboard | KPI/overview page, notifications list, mark read |
| Helpdesk | Submit ticket (subject, description, category, priority, optional asset/service/KB article), list with filters, detail, comments (internal notes for staff), history, attachments (4 MB, type allow-list), assign, update with optimistic version lock, resolve with notes, requester confirm/reopen with 1-5 rating, SLA timers per priority, lazy escalation of overdue tickets, offline create/comment/update |
| Assets | Register, edit (version lock), search/filter, CSV export, detail with history, assign/release, location/department transfer, maintenance and repair log, disposal with typed confirmation, QR label, link from tickets and loans |
| Equipment loans | Request, approve/reject, checkout, return with condition report, cancel, receipt, overdue detection, offline request |
| Knowledge base | Draft, in review, published, archived; versions; tags; categories (parent/child); feedback (helpful or not); visibility everyone/IT staff; edit-requires-reapproval; search; related articles |
| Monitoring | Services (website/cloud/API), manual checks, external ingest by per-service token, uptime %, incidents with updates, SSRF guard (`UrlGuard`) |
| Reports | 13 database-backed reports with CSV export |
| Administration | Users (create, edit, suspend, last-Super-Admin protection), role matrix editor, departments, system settings, SMTP test, backups (resumable, verify, download, delete), audit log |
| Offline | Shell caching, queue with client UUIDs, duplicate protection, sync centre page |
| Notifications | In-app plus optional e-mail (PHPMailer) |

Data in your export: 1 user (Super Admin), 1 department, 16 asset categories, 6 roles, 27 permissions, 2 monitored services, 0 assets, 0 locations, 0 vendors, 0 tickets, 0 articles.

## 4. Findings

Severity: Critical = feature unusable or data at risk; High = wrong behaviour users will hit; Medium = should fix; Low = polish.

| ID | Sev | Finding | Status |
|---|---|---|---|
| SA-01 | **Critical** | **Assets page does not open.** The static files folder was named `assets/`, the same as the URL `/assets`. Apache sees a real directory, answers `301 /assets -> /assets/` and then `403 Forbidden` ("No matching DirectoryIndex", `Options -Indexes`). The PHP dev server hides the problem. `POST /assets` (Register form) was broken by the same redirect. `/assets/new` and `/assets/12` worked, which is why the module looked half alive. | **Fixed** in Phase 2: static folder renamed to `static/` |
| SA-02 | High | Service worker treated every URL containing `/assets/` as a static file (cache first). So `/assets/new`, `/assets/12`, `/assets/12/label` were served from cache: stale data and stale CSRF tokens (forms then fail with "form expired"). | **Fixed**: only `/static/` is cached that way; cache version bumped so old caches are deleted |
| SA-03 | Medium | Expired form / CSRF failure returned HTTP **500** on Apache (Apache does not know status 419 and converts it). Same in the installer. | **Fixed**: sent as 403 with the same page |
| SA-04 | Medium | No screen anywhere to create asset locations or vendors, so on a fresh install Register and Transfer could not use them. | **Fixed**: `/assets/reference` (permission `assets.edit`) |
| SA-05 | Medium | Errors were logged as a bare message; no reference for the user, no failing SQL, and nothing logged at all if `storage/logs` was not writable. | **Fixed**: `ERR-YYYYMMDD-XXXXXX` reference shown on the error page, full detail in the log, PHP `error_log` fallback |
| SA-06 | Low | Empty register and "filters matched nothing" showed the same one-line message. | **Fixed**: separate empty states |
| SA-07 | Medium | Migrations are CLI-only (`tools/migrate.php`), run a whole file with no guard against partial failure, and docs refer to an installer "recovery screen" that does not exist. InfinityFree has no CLI. Every later phase needs migrations. | **Open**: web migration runner is the first task of Phase 3 (see UPGRADE_PLAN) |
| SA-08 | Medium | No automated tests were in the upload although the docs mention a suite. | **Partly fixed**: `tests/` now has 4 suites (see TEST_REPORT). Any earlier knowledge-base tests are not in the zip, so they cannot be preserved or run; please send them if you have them |
| SA-09 | High | Helpdesk gaps vs. the brief: ticket status transitions are not validated (any value allowed), assignment is not atomic and there is no claim, 6 of the 11 statuses exist, resolution notes only need to be non-empty, no work logs, no requester snapshot fields, no estimated completion. | Open: Phase 3 |
| SA-10 | Medium | Monitoring: both of your services show **down** with "SSL certificate problem: unable to get local issuer certificate". The host's cURL has no usable CA bundle, so every HTTPS check fails and raises false incidents. | Open: ship a CA bundle (`CURLOPT_CAINFO`) in Phase 9 |
| SA-11 | Medium | Service worker caches HTML of `/tickets`, `/assets`, `/loans` pages for offline reading. On a shared computer these remain after sign-out unless logout clears them (logout clears the IndexedDB data; the page cache clearing was not browser-tested). | Open: review in Phase 11 |
| SA-12 | Low | Navigation is one flat list; no grouping, no Learning section, no Incidents/Problems/Changes/Catalogue. Admin has no module registry, workflows or custom fields. | Open: Phases 8-10 |
| SA-13 | Low | Roles: technicians have no `tickets.assign` (so cannot claim), no `tickets.close`. Permission list lacks the suggested `tickets.claim`, `learning.*`, `ai.manage`, etc. | Open: Phases 3, 6, 7, 8 |
| SA-14 | Low | The upload contains a stray `itoms-infinityfree/` folder inside the web root (docs and a full schema dump). Blocked by extension rules, but it should not be on the server. | Open: delete it on the server |
| SA-15 | Info | Duplicate/unused code was only assessed by reading, not by a coverage tool. Models are one-liners and services are small; no large duplication was seen. | Noted |

Things that were checked and are fine: no PHP exceptions or SQL errors on any of 45 GET routes for any role (546 checks); `schema.sql` matches your live export table-for-table and column-for-column; all 45 foreign keys present; the asset query, joins and aliases are correct for the real schema (the empty register was not a query problem).

## 5. Feature gaps against the brief (not defects)

Asset: software assets/licences, CSV import, bulk edit, assignment acknowledgement, maintenance schedules, depreciation, missing/stolen reports, physical audit, lifecycle stage, documents. Knowledge: featured/popular, expiry and review reminders, attachments, reviewer fields, the ~100 starter articles. Everything in sections 10-12 of the brief (Learning Hub, AI assistant, Super Admin Control Centre, Incident/Problem/Change, Service Catalogue, lifecycle, dashboards) is new work. See `UPGRADE_PLAN.md`.
