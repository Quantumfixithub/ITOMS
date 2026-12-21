# ITOMS interface and access update

## Included
- Employee role no longer has `monitoring.view`; service status and incident pages are hidden from Employees and denied server-side.
- Migration `0011_employee_monitoring_privacy.sql` removes the permission from existing Employee role assignments. Apply it from **Administration → Database updates** after taking a backup.
- AI provider test now uses the same permission-filtered intent map as normal requests. AI routing is consulted more often when built-in rules are not highly confident.
- Added reduced-motion-aware interface transitions, hover/focus states, dialog/toast animation and clearer assistant copy.

## AI behaviour
The current Assistant is an intent router, not a free-form generative chatbot. The configured AI provider classifies the request into a permitted ITOMS action; ITOMS itself retrieves records and checks permissions. It does not send ticket, employee, asset or knowledge-base records to the provider. A full generative assistant would require a separate, permission-scoped retrieval and response layer.

To enable AI routing: open **Administration → Assistant settings**, enable the provider, enter the exact HTTPS Chat Completions endpoint, model ID and API key, save, then run **Test the provider**. Ensure the host allows outbound HTTPS/cURL and has a valid CA bundle.

## Deployment
1. Back up the database and existing site files.
2. Keep your existing `itoms_private/config/local.php` on the server; it is deliberately excluded from this release archive.
3. Upload the release files, replacing application files but preserving your live `local.php`, uploads and any other user data.
4. Sign in as Super Admin and open **Administration → Database updates**. Apply migration 0011.
5. Test with an Employee account: Service status must not appear in navigation and direct access to `/monitoring` must be denied.
6. Test AI provider settings and assistant behaviour.

## Important security action
The source archive supplied for this update contained a live database password and application key. Treat both as exposed. Change the database password in the hosting control panel, update `local.php` on the server, and rotate `APP_KEY`. Rotating `APP_KEY` can invalidate encrypted values such as the saved assistant API key; re-enter that key after rotation. Never distribute `local.php`, database exports, backups, session files or installed lock files.
