# ITOMS

IT service management for small organisations, built for free shared hosting: plain PHP 8, MySQL/MariaDB, vanilla JavaScript, Apache `.htaccess`. No build step, no Node, no background workers.

Modules: Helpdesk (SLA, work logs, major incidents), Assets and lifecycle, Knowledge base, Training centre (internal lessons), Workflow automation, Assistant with written answers, Problems, Changes, Service catalogue, Onboarding/offboarding, Monitoring, Reports, Assistant, Control Centre, offline queue.

## Install
See `docs/INFINITYFREE_DEPLOYMENT.md`. Upgrade: `docs/MIGRATIONS_AND_BACKUP.md`.

## Configuration
`itoms_private/config/local.php` holds database and mail settings and `APP_KEY`. It is created by the installer and never committed or shipped.

## Demo data (fictional)
On an empty throw-away database only:
`php itoms_private/database/demo/seed_demo.php --yes-this-is-a-demo`
People are `@demo.invalid`; the password is printed by the script. Do not run it on a real install.

## Offline
Tickets, notes, work reports and knowledge drafts made offline are queued and sent when you reconnect. Caches are cleared on sign-out and when another person signs in.

## AI assistant
Works without AI. An AI provider is optional and set by the Super Admin; see `docs/ASSISTANT.md`.

## Tests
`tests/*_test.php` need a database whose name contains "test" (set in a local test config). `tests/browser/` needs Chrome and `puppeteer-core`.

## Security
See `docs/SECURITY_AUDIT.md`. Report issues privately.
