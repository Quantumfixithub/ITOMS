# Progress log (read this first in a new session)
Last updated 2026-12-20. Schema version 13. A floating "Ask IT" assistant button now shows on every signed-in page. All test files pass (see TEST_REPORT.md).

## Done
Phases 1-13 (see UPGRADE_PLAN.md), merged privacy fix (0011), Phase 14 assistant answer mode (0012), Phase 15 workflows (0013), back arrows, migration safety, monitoring certificate fallback.

## Not done from the third brief (do not claim these)
- Native Gemini provider (OpenAI-compatible endpoints only).
- Dedicated Management / Executive dashboard and technician performance panels. Dashboards today follow permissions, not eight separate role layouts.
- PDF export of reports (CSV and print exist).
- AI actions that change records (only the confirm-button ticket draft exists).
- Approval workflow builder, CMDB, release management, endpoint inventory, vendor management, integrations and API tokens (second brief, Phases 14+ of the earlier plan).
- Real OpenAI calls: tested against a mock provider only. Real certificate failures: tested only by reading code.

## Next
1. Management dashboard and technician workload and SLA panels.
2. CMDB, vendors and maintenance contracts (migration 0014).
3. Release management, endpoints, integrations.

## Testing setup
Test DB `itoms_test`, Apache on :8081, `php tests/<name>_test.php`. Never point tests at production; `tests/bootstrap.php` refuses names without "test". `tests/mock_ai.php` is the fake provider (port 8090). Chrome tests: `tests/browser/*.js` with puppeteer-core.
