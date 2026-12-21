# Database Changelog

Rule for every entry: additive, safe to run once, backed up first, documented here with a rollback.

## Baseline: schema version 1 (as found)

Source of truth: your production export the production export (`if0_..._itom.sql`) (MariaDB 11.8.10, generated 2026-12-17).

- 46 tables, 45 foreign keys, InnoDB, `utf8mb4_general_ci`.
- `itoms_private/database/schema.sql` was compared with the export: same 46 tables and the same columns in every table. No drift.
- `settings.schema_version = 1`.
- Row counts of interest: users 1, departments 1, asset_categories 16, roles 6, permissions 27, role_permissions 61, monitored_services 2, assets 0, asset_locations 0, asset_vendors 0, tickets 0, kb_articles 0.

## Phases 1 and 2: no schema changes

Phase 2 fixed the Assets page without touching the database. The new locations/vendors screen writes to the existing `asset_locations` and `asset_vendors` tables. **Nothing needs to be run in phpMyAdmin for this release.**

## Planned migrations (not yet written)

Numbering continues the existing `database/migrations/NNNN_name.sql` convention and `settings.schema_version`.

| Version | Phase | Contents (summary) |
|---|---|---|
| 0002 | 3 | `ticket_work_logs`, `ticket_assignments` (claim/reassign history), `ticket_watchers`, `ticket_tasks`; new `tickets` columns (requester snapshot, building/floor/room, subcategory, impact, urgency, contact method, estimated completion, resolution fields); status enum extended to the 11 statuses; `tickets.claim`, `tickets.worklog`, `tickets.resolve` permissions |
| 0003 | 4 | Asset: lifecycle stage, depreciation fields, `software_licences`, `asset_audits`, `asset_acknowledgements`, `asset_documents`; `assets.import`, `assets.audit`, `assets.software` |
| 0004 | 5 | Knowledge: featured, expiry/review dates, reviewer, attachments (written, see Schema 4) |
| 0005 | 6 | Learning hub tables (`learning_categories`, `learning_platforms`, `learning_resources`, `learning_favorites`, `learning_requests`, `learning_progress`, `learning_certificates`, `learning_feedback`, `learning_audit_logs`) and `learning.*` permissions |
| 0006+ | 7-11 | AI settings/usage, module registry, workflows, custom fields, incident/problem/change/catalogue, sync history |

### Prerequisite (Phase 3, first task)

`tools/migrate.php` only works from a command line, which InfinityFree does not offer. A Super Admin web screen will run pending migrations one statement at a time, record each result, and refuse to run twice. Until it exists, no migration is applied.

## Schema 2 (Phase 3: helpdesk), migration `0002_helpdesk.sql`
Applied from Admin > Database updates (`/admin/migrations`) or automatically by the installer. Idempotent; safe to repeat after a failure. Recorded in `schema_migrations`.
- `tickets.status` is now `new, open, assigned, in_progress, pending_user, pending_vendor, pending_approval, resolved, closed, reopened, cancelled`. Existing `pending` rows are converted to `pending_user`. Default for new tickets is `new`.
- `tickets` new columns: requester_name, requester_email, requester_phone, requester_department (snapshot, back-filled for existing tickets), office_location, building, floor, room, subcategory, impact, urgency, contact_method, estimated_completion, assigned_manager_id, major_incident, duplicate_of_id, claimed_at, pending_reason, root_cause, solution, verification, outcome, resolved_by, reopen_reason.
- New tables: `ticket_assignments`, `ticket_work_logs`, `ticket_watchers`, `ticket_tasks`, `ticket_links`, plus `schema_migrations`.
- New permissions: `tickets.claim`, `tickets.worklog`, `tickets.resolve`, `tickets.reopen`, `system.migrate`. Technician: claim, worklog, resolve. Manager: all four ticket ones. `system.migrate` is Super Admin only. Only these slugs are added; role edits made by admins are never overwritten.
- Old `resolution_notes` is still written (copy of the solution) so reports and older screens keep working.

## Schema 3 (Phase 4: asset lifecycle), migration `0003_asset_lifecycle.sql`
- `assets.status` gains `lost` and `stolen`. New columns: useful_life_months, salvage_value, last_verified_at, last_verified_by, loss_reported_at.
- New tables: `asset_acknowledgements`, `asset_documents`, `asset_maintenance_schedules`, `asset_audits`, `asset_audit_items`, `software_licences`, `software_licence_assignments`.
- New permissions: `assets.import` (import and bulk edit), `assets.audit`, `assets.software`. Manager gets all three, technician gets `assets.audit`.
- Code change with schema impact: `Database::transaction()` now joins an outer transaction instead of failing with "already an active transaction". `MigrationService` now sets `schema_version` to the highest version with no gaps below it.
- Licences store a reference or order number only. The form tells users not to paste licence keys.

## Schema 4 (Phase 5: knowledge base), migration `0004_knowledge.sql`
- `kb_articles` new columns: featured, view_count, review_due_at, reviewed_at, reviewed_by, expires_at, is_sample, sample_key (unique). Existing articles get a review date on publish only; nothing is changed for old rows.
- New tables: `kb_attachments` (files are stored through the existing private upload service and inherit the article's visibility), `kb_search_log` (term and result count only, no user id, trimmed after 180 days).
- New setting: `kb_review_months` (default 6). No new permissions: publishing rights (`knowledge.publish`) control featuring and review; `settings.manage` controls loading and removing sample articles.
- Sample articles are not in the migration. They live in `database/seeds/kb/*.php` and are inserted by an explicit admin action, keyed by `sample_key` so repeating it adds nothing.

## Schema 5 (Phase 6: Learning & Tutoring Hub), migration `0005_learning.sql` + `.php`
- New tables: `learning_categories`, `learning_platforms`, `learning_resources`, `learning_favorites`, `learning_progress` (self-reported), `learning_feedback`, `learning_reports`, `learning_requests`, `learning_certificates` (self-recorded). Foreign keys are prefixed `fk_l6_`. Resource changes are written to the existing `audit_logs` table instead of a separate audit table.
- New permissions: `learning.view`, `learning.create`, `learning.edit`, `learning.approve`, `learning.manage`, granted to default roles by `BaseSeeder::syncPermissions` so existing role edits are not overwritten.
- Links are stored as text, limited to http(s), 500 characters, no embedded credentials. ITOMS never fetches them.
- Sample platforms and example categories are loaded only on request (`is_sample`, `sample_key`), not by the migration.

## Schema 6 (Phase 7: assistant), migration `0006_assistant.sql` + `.php`
- New table `assistant_usage` (user, intent name, source rules/ai/none, time). The text people type is never stored. Rows older than 90 days are pruned.
- New permission `assistant.use` (all default roles). New settings: `assistant_enabled` (1), `assistant_ai_enabled` (0), `assistant_ai_url`, `assistant_ai_model`.
- The AI API key is not in the database. It is encrypted (AES-256-GCM, key derived from APP_KEY) in `itoms_private/storage/secrets/assistant.key`.

## Schema 7 (Phase 8: Control Centre), migration `0007_control_centre.sql` + `.php`
- New tables: `modules` (slug, name, version, enabled, is_core, depends_on; seeded with 9 rows), `custom_fields` (entity ticket/asset, key, label, type, options, required, active), `custom_field_values` (field, entity id, value; FK to field with cascade).
- New permission `controlcentre.manage` (Super Admin only by default; no other role is granted it).
- New settings with safe defaults equal to previous behaviour: `pw_min_length` 10, `login_max_fails` 5, `login_lock_minutes` 15, `auto_close_resolved_days` 0 (off), `retention_notifications_days` 180, `retention_audit_days` 0 (keep forever), `brand_color` empty, `last_maintenance`.
- Auto-closed tickets are written with a NULL user in `ticket_history` and `audit_logs` (a system action, not a person).

## Schema 8 (Phase 9: ITSM), migration `0008_itsm.sql` + `.php`
- New tables: `problems`, `problem_tickets`, `problem_history`, `changes`, `change_assets`, `change_history`, `catalogue_items`, `catalogue_requests`, `checklist_templates`, `checklist_template_items`, `checklist_runs`, `checklist_run_items`. Foreign keys are named `fk_p9_*`. No existing table was altered.
- New permissions: `problems.view/manage`, `changes.view/create/approve/manage`, `catalogue.view/manage`, `onboarding.view/manage`. Technicians get problems view+manage, changes view+create, catalogue view and onboarding view. Managers get all. Employees get catalogue view. Auditors get problems, changes and catalogue view.
- Four rows added to `modules` (problems, changes, catalogue, onboarding).
- Sample data only when the tables are empty: 5 catalogue items and 2 checklist templates, flagged `is_sample`.

## Schema 9 (Phase 12: reset throttle), migration `0009_reset_throttle.sql`
- New table `password_reset_requests` (`id`, `email`, `ip`, `throttled`, `created_at`). Limits: 5 requests per IP per 15 minutes, 3 per mailbox per hour. Throttled requests get the same page as normal ones, send nothing and are audited as `password.reset_throttled`.
- Rows older than 7 days are removed by the daily housekeeping.
- Reset requests are no longer written to `login_attempts` as successful sign-ins.
- Checked on a fresh database: migrations 0002 to 0009 apply (87 tables, 52 permissions), and a second run applies nothing.

## Schema 10 (Phase 13: Training centre), migration `0010_training_centre.sql`
- New tables: `training_lessons`, `training_steps`, `training_faqs`, `training_files`, `training_progress`, `learning_cleanup_archive`. Foreign keys are named `fk_p13_*`. Reuses `learning_categories`.
- Module row `learning` renamed "Training centre". Permission slugs are unchanged; their meaning is described in `docs/TRAINING_CENTRE.md`.
- No data is deleted by the migration. The old `learning_*` tables stay, unused, until the cleanup action empties them.

## Schema 11 (employee privacy), migration `0011_employee_monitoring_privacy.sql`
Removes every `monitoring.*` permission from the Employee role, so employees no longer see Service status or incidents. Idempotent. Arrived with the "International Upgrade" zip and was merged in Phase 14.

## Schema 12 (Phase 14: assistant conversations), migration `0012_assistant_chat.sql`
New tables `assistant_conversations` and `assistant_messages` (per person, cascade delete, FKs `fk_p14_*`). New nullable columns `assistant_usage.prompt_tokens` and `completion_tokens`. Nothing is deleted.

## Schema 13 (Phase 15: workflows), migration `0013_workflows.sql` plus `0013_workflows.php`
New tables `workflows` and `workflow_runs` (unique key on workflow and dedupe key, FKs `fk_p15_*`). The PHP hook adds permissions `workflows.view` and `workflows.manage`, and the settings `workflow_cron_key` (random) and `workflow_last_tick`.
