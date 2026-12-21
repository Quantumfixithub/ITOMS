# ITOMS Security Audit (Phase 1 baseline)

Date: 2026-12-18. Method: code reading plus live tests (role matrix, CSRF, odd input). This is a baseline review by the developer, **not** a penetration test and not a certification against OWASP ASVS, ISO 27001 or anything else.

## 1. Act on these first

| ID | Sev | Issue | Action |
|---|---|---|---|
| SEC-01 | **High** | The uploaded zip contains **live production secrets**: `itoms_private/config/local.php` (database host, user and password, `APP_KEY`, mail settings) and a live PHP session file in `storage/sessions/`. I did not connect to your database and did not copy these anywhere; the working copy uses a local test config. | Treat the DB password and `APP_KEY` as exposed because they left your server: change the database password in the InfinityFree panel, update `local.php` on the server, and generate a new `APP_KEY`. Never put `local.php`, `installed.lock` or `storage/` contents in GitHub or in release zips. The upgrade package I deliver excludes them. |
| SEC-02 | Medium | The SQL export holds your real admin e-mail and password hash. | Keep it out of GitHub. The demo needs its own fictional seed data. |
| SEC-03 | Low | `itoms-infinityfree/` (docs, full schema) sits in the web root. Extension rules block `.sql` and `.md`, but it should not be deployed. | Delete it from the server. |

## 2. Findings in the application

| ID | Sev | Finding | Status |
|---|---|---|---|
| SEC-10 | Medium | Ticket `update` accepts any status value from the valid list with no transition rules (for example `new` to `closed` straight away, subject to `tickets.close`). | Open: Phase 3 (enforced transition table) |
| SEC-11 | Medium | `TicketService::assign` reads then writes without a transaction or conditional update, so two simultaneous assignments both succeed. | Open: Phase 3 (claim uses `UPDATE ... WHERE assignee_id IS NULL` inside a transaction) |
| SEC-12 | Medium | `forgot` records a *successful* login attempt row on every request and does not throttle, so one address can be sent unlimited reset e-mails once mail is enabled. | Open: add per-email and per-IP throttle (Phase 12, or earlier if mail is switched on) |
| SEC-13 | Medium | Monitoring checks fail TLS verification on your host (no CA bundle). Not a vulnerability, but it will tempt someone to disable verification. Do not disable it; ship a CA bundle instead. | Open: Phase 9 |
| SEC-14 | Low | `Content-Security-Policy` allows `style-src 'unsafe-inline'`. Scripts are `'self'` only, which is the important part. | Accept for now |
| SEC-15 | Low | Sessions: cookie is `HttpOnly`, `SameSite=Lax`, `Secure` when HTTPS, strict mode on, id regenerated at login, 60-minute idle timeout, sessions revocable. Session files live in private `storage/sessions`. | OK |
| SEC-16 | Low | Audit log is append-only by convention only (a database admin can edit it). | Accept; document |
| SEC-17 | Low | CSV export neutralises cells starting `= + - @` but not those starting with a tab or carriage return. | Open: trivial fix, planned Phase 4 with import/export work |
| SEC-18 | Info | Backups contain password hashes and are stored in `storage/backups` (blocked by `.htaccess`, downloadable only through an authorised route). | OK; tell admins to keep downloaded backups private |

## 3. Verified good (with the evidence)

| Control | Evidence |
|---|---|
| Server-side permission checks on every route | Role x route crawl: 546 checks across 6 roles match the permission matrix; the Assets suite checks 3 GET and 6 POST routes per role (employee, knowledge editor, auditor and technician are refused where they lack the permission) |
| Ownership checks (no ID probing) | Tickets and loans return 404, not 403, for records you do not own (crawl shows employee 404 on another user's ticket) |
| CSRF on every POST | Router applies `CsrfMiddleware` to all POSTs; test posts a bad token and is refused |
| SQL injection | All queries use prepared statements (`Database` wrapper, emulation off); odd search input (`' OR 1=1 --`, `%`, `\`, 5000 chars) returns normally |
| Output escaping | `e()` used throughout; Markdown renderer escapes first |
| Open redirect | `Response::redirect` rejects absolute URLs; login `_intended` is validated |
| Uploads | Extension allow-list, MIME sniffing must match, stored outside web root under random names, served only through an authorised route with `sandbox` CSP and `nosniff` |
| SSRF (monitoring) | `UrlGuard` blocks private/reserved ranges and odd ports, and pins the validated IP with `CURLOPT_RESOLVE` against DNS rebinding |
| Brute force | Login lockout per e-mail and per IP; same message for unknown user and wrong password; hash always verified |
| Last Super Admin protection | Cannot suspend or demote the last active Super Admin; only Super Admin edits the role matrix |
| Error handling | `display_errors` off; errors now logged with a reference; debug text only when `APP_DEBUG` is true (it was false in your `local.php`) |

## 4. Not assessed

Third-party library vulnerabilities (PHPMailer version not checked), host-level controls on InfinityFree, e-mail security (SPF/DKIM), denial-of-service resistance, browser-level testing of the service worker. These go on the Phase 12 list.

## 5. Status after Phase 12
| ID | Status |
|---|---|
| SEC-12 (reset throttling) | Fixed and tested (migration 0009). |
| SEC-13 (monitoring CA bundle) | Fixed: `itoms_private/lib/cacert.pem` is used. Tested against a local TLS server only. |
| SEC-11 (service worker caches internal pages) | Mitigated: caches are purged on logout and when the user changes; browser-tested. Shared computers still keep pages until sign-out. |
| SEC-01, SEC-02, SEC-03 | Yours to do: rotate the DB password and `APP_KEY`, keep the SQL export out of GitHub, delete `itoms-infinityfree/` on the server. The release zip contains none of your secrets. |
