# ITOMS Upgrade Plan

Principle: extend the existing code, never rebuild. After every phase: run all suites, check the database, check permissions, update docs, report. No phase starts until the previous one is accepted.

## Status

| Phase | Scope | Status |
|---|---|---|
| 1 | Audit and repair of the existing application | **Done** (this release) |
| 2 | Fix the Assets module | **Done**, 164/164 asset checks pass |
| 3 | Helpdesk and ticket management | **Done** |
| 4 | Asset lifecycle | **Done** |
| 5 | Knowledge base expansion | **Done**, 85 KB checks |
| 6 | Learning & Tutoring Hub | **Done**, 132 checks |
| 7 | ITOMS Intelligent Assistant | **Done**, 183 checks |
| 8 | Super Admin Control Centre | **Done**, 167 checks |
| 9 | Incident, problem, change, catalogue, lifecycle, monitoring | Planned |
| 10 | Interface redesign | Planned |
| 11 | Offline improvements | Planned |
| 12 | Security, regression, deployment testing | Planned |

## Ordering changes I recommend

1. **Migration runner first (start of Phase 3).** Everything after Phase 2 changes the database and InfinityFree has no command line. A Super Admin web screen that applies numbered migrations once, records each result and shows errors is a precondition. Without it, you would be pasting SQL into phpMyAdmin for every phase.
2. **Move the Super Admin permission matrix work earlier, in pieces.** Each phase adds permissions (`tickets.claim`, `learning.*`, ...). I will add them to `config/permissions.php` and the role matrix as each phase lands, and keep the full Control Centre UI for Phase 8.
3. **Fix monitoring TLS in Phase 9, not later.** Your two services currently report false "down" incidents (see SA-10).

## Phase 3: Helpdesk

Migration 0002; claim ticket (transaction plus `UPDATE ... WHERE assignee_id IS NULL`, assignment history); `ticket_work_logs`; mandatory structured resolution (root cause, solution, verification, outcome); all 11 statuses with an enforced transition table; requester snapshot, location, impact/urgency, estimated completion; watchers, tasks, related and duplicate tickets, major incident flag, my tickets / assigned jobs / unassigned queue / overdue / workload views; printable report; notifications. Tests: two technicians claiming the same ticket, transitions, mandatory resolution, requester confirm/reopen.

## Phase 4: Asset lifecycle

Software assets and licences with renewal alerts, CSV import (dry run first, then commit) and the **Import Assets** button (deliberately not shown yet so no button is a dead end), bulk edit, acknowledgement of assignment, maintenance schedules, depreciation, missing/stolen, physical inventory verification, lifecycle stage, documents, asset audit report.

## Phase 6: Learning & Tutoring Hub (first-class module)

Agreed direction: a real module, not a links page. It gets its own navigation group (Learning & Tutoring Hub, My Learning, Training Requests), its own tables and its own permissions, so it can be enabled, disabled and audited like any other module.

- **Roles of people:** employees browse, search, favourite, request training, report broken links, leave feedback. Technicians and managers add and edit resources; managers approve.
- **Super Admin control (your recommendation):** separate permissions `learning.view`, `learning.create`, `learning.edit`, `learning.approve`, `learning.manage` assignable to any role in the matrix, plus settings for "who may publish directly" versus "submissions need approval". Defaults: technician = create/edit (submits for approval), manager = approve, Super Admin = everything.
- **Safety:** links validated (http/https only, `javascript:` and `data:` rejected), opened with `rel="noopener noreferrer"`, no automatic iframes, trusted-domain embedding off by default.
- **Honesty rules from the brief kept:** no claim of automatic completion tracking for external courses; employees record progress and upload certificates themselves.
- **Reuse:** existing notifications, audit log, file upload service and approval pattern from the knowledge base.

## Phase 7: Assistant

Server-side PHP only. Navigation and knowledge search work **without any AI** (keyword and synonym intent matching) so the feature is useful on day one and when offline; an AI provider, if configured, only improves understanding of the request. Every action goes through an existing controller/service with the signed-in user's permissions and a confirmation step. **Decision needed from you before this phase:** which provider and model, and whether InfinityFree can reach it (free hosts often block outbound calls).

## Phase 8-12 (summary)

8 module registry, workflows, custom fields (typed, no code execution), settings screens. 9 incidents, problems, changes, service catalogue, onboarding/offboarding, reports, monitoring fixes. 10 restyle (navigation groups, tables, WCAG 2.2 AA checks, no decorative AI branding). 11 offline: expand queue, conflict screen, sync history, cache policy review. 12 full role x module tests, OWASP review, PHP 8.4 and MariaDB 11.8 test, InfinityFree dry run, backup and rollback rehearsal, GitHub demo (fictional data only).

## Risks

| Risk | Mitigation |
|---|---|
| Large scope on shared hosting limits (CPU time, memory, no cron, blocked outbound calls) | Lazy jobs on page load, small batches, user-triggered checks, no promise of background work |
| Version drift between my test stack and production | Phase 12 tests PHP 8.4 and MariaDB 11.8; until then claims are limited to what was tested |
| Schema changes on live data | Backup first, additive migrations only, rollback notes per migration |
| Scope growth | One phase at a time, with acceptance before the next |

## Questions for you (none block Phase 3)

1. Is outbound e-mail (SMTP) available to you? It decides what "e-mail notifications" can honestly mean.
2. For the assistant: preferred AI provider, or start with the no-AI version only?
3. Do you have the original knowledge-base tests mentioned in the brief? They were not in the zip.

## Status
- Phases 1-2: done. Phase 3 (helpdesk + migration runner): done. SA-07, SA-09, SEC-10, SEC-11 closed.
- Phase 4 (asset lifecycle): done.
- Phase 9 (ITSM): done. Problems (root cause, workaround, known errors, linked tickets, notifications to assignees); changes (standard/normal/emergency, risk, test and rollback plans, windows in UTC, approval by a second person, clash check on shared equipment, outcome and review); service catalogue (items ask set questions and open a normal ticket); onboarding and offboarding checklists (offboarding cannot finish while the person holds equipment or the account is active); eight new reports from real data; monitoring now ships a CA bundle (SA-10). Major incidents already existed on tickets from Phase 3, so a second incident system was not built: problems and changes link to those tickets. All four modules appear in the module registry and can be turned off.
- Phase 8 (Control Centre): done. Dashboard with real health checks and work queues; module registry that hides menu entries and answers 404 for turned-off modules (core Helpdesk cannot be turned off; dependencies enforced; data kept); custom fields (8 types, tickets and assets, no code execution, retire instead of delete once answered); security policies (password length, sign-in lock threshold and time); workflow and retention (auto-close resolved tickets, delete old read notifications, optional audit log retention of 90+ days) run once a day by the first signed-in request because InfinityFree has no scheduler; brand colour; custom roles. Not built, on purpose: a workflow designer and an integrations hub. Nothing in the app reads such settings, so a screen for them would be decoration.
- Phase 7 (assistant): done. Works with no AI. A rules engine reads the question, a permission-filtered page registry plus KB and learning search find answers, and nothing changes data without a confirmation click. An optional OpenAI-compatible provider is used only to choose one request type from a fixed list when the rules are unsure. See `docs/ASSISTANT.md`.
- Phase 6 (Learning & Tutoring Hub): done. First-class module with its own tables, five permissions, approval workflow, favourites, training requests, reports, self-reported progress and certificates. Who publishes is controlled by role permissions (below). No automatic link checking: InfinityFree should not be making outbound requests on a timer, so broken links are found by user reports.
- Phase 5 (knowledge base): done. 101 sample articles ship as files in `database/seeds/kb/` and load only when a Super Admin presses Load on Admin > Knowledge samples. They are marked Sample, are generic, and can be removed again (articles that were edited, rated or featured are kept). Review dates, expiry banner, featured (max 6), attachments, suggestions and zero-result search logging are in.
- SLA note: the clock keeps running while a ticket waits on the user or a vendor. Pausing is not implemented; say so before relying on SLA figures.

## Learning hub permissions (who can do what)
| Permission | Meaning | Default roles |
|---|---|---|
| `learning.view` | Use the hub: browse, favourite, request training, report, note progress | everyone |
| `learning.create` | Submit resources (they wait for approval unless the person also has `learning.approve`) | technician, manager, knowledge editor |
| `learning.edit` | Edit any resource, not just own drafts | manager, knowledge editor |
| `learning.approve` | Approve, reject, publish, archive, feature (max 6). Their own submissions publish directly | manager, knowledge editor |
| `learning.manage` | Requests, reports, categories, platforms | manager |
Super Admin can change any of this under Roles. Loading or removing the sample platforms needs `settings.manage`.
- Phase 10 (UI): done. Navigation is grouped (Workspace, Service management, IT operations, Learning, Reporting, Administration) and shows only what the signed-in person may open and what is switched on. Active link uses `aria-current`. `tests/ui_test.php` checks lang, viewport, one h1, skip link, unique ids, labelled fields, button names, alt text, table headers, CSRF tokens and no inline handlers on every role's pages. No framework or build step was added.
- Phase 11 (offline): done. The queue now also carries ticket work reports (`ticket.worklog`) and new knowledge drafts (`kb.draft`, always saved as a draft, never published). Caches and boot data are purged on logout, on an expired-session sign-in screen and when a different user signs in. Service worker `itoms-v1.3.0`. Fixed on the way: API refusals for a missing CSRF token returned 419, which Apache turns into a 500; they now return 403.
- Phase 12 (security and deployment): done. Password reset throttling (migration 0009), full POST-route CSRF/permission sweep, XSS/SQL injection probes, IDOR checks, upload checks, header and cookie checks (`tests/security_test.php`), a real-Chrome offline test, a fictional demo seed (`database/demo/seed_demo.php`), and the docs: README, `INFINITYFREE_DEPLOYMENT.md`, `MIGRATIONS_AND_BACKUP.md`.
- Phase 13 (Training centre): done. Learning hub rebuilt as an internal training centre (migration 0010, schema 10). Details in `docs/TRAINING_CENTRE.md`. Old content is removed only by an explicit, backed-up Super Admin action.
- Phase 14 (Assistant answer mode): done. Written answers from retrieved, permission-scoped material, with sources, history, feedback and fallback (migration 0012, schema 12). See `docs/ASSISTANT.md`, section "Answer mode".
- Phase 15 (Workflow automation): done. Triggers, conditions, actions, run history, retry, cron URL (migration 0013, schema 13). See `docs/WORKFLOWS.md`.
- Phase 16: this document set, `docs/PROGRESS.md` and release v4.
