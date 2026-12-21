# ITOMS 1.1 upgrade notes

## Changes delivered

- Added requester name and department snapshots from the authenticated employee account.
- Added required requester office/location to new ticket submission.
- Added estimated completion date/time (stored and displayed in UTC).
- Added a technician work report visible to the requester, separate from private internal comments and resolution notes.
- Added requester context and ETA to ticket detail and ETA to the helpdesk queue.
- Added a permission-aware site navigator named ITOMS Guide. It indexes links already rendered for the signed-in account and supports keyword/synonym search. It does not expose routes hidden by role permissions.
- Included requester location in offline ticket drafts and server-side sync validation.
- Added a submit-in-progress guard to reduce accidental double-click duplicate submissions. Existing client UUID idempotency remains in place.
- Fixed ticket update history so an invalid resolution attempt does not commit misleading history entries.
- Mirrored the application changes in both the GitHub and InfinityFree distributions.

## Validation performed

- PHP syntax: 119 PHP files checked in the GitHub package, zero syntax errors.
- PHP syntax: 104 PHP files checked in the InfinityFree private application, zero syntax errors.
- JavaScript syntax: `app.js` and `offline.js` passed Node syntax checks in both packages.

## Not yet verified

- End-to-end database-backed ticket creation, assignment, offline sync, email delivery and browser rendering were not run because no live InfinityFree URL, database credentials or running test database were supplied.
- The migration SQL was not executed against the user's database. Back up the database before applying it.
- The ITOMS Guide is an in-app, permission-aware navigation assistant, not a connected large-language-model service. It has no API key dependency and does not transmit employee or ticket data to a third party. A true generative assistant can be added later through a server-side provider integration after selecting a provider and supplying credentials.

## Existing installations

Apply `database/migrations/0002_ticket_accountability.sql` once against the existing ITOMS database using phpMyAdmin. For InfinityFree, use the updated SQL file at the package root for fresh installations. Do not apply the migration if the updated baseline schema has already created the new columns.

## Recommended production acceptance checks

1. Submit a ticket online and verify a `TKT-YYYY-######` reference, requester snapshot, location, SLA row and staff notification.
2. Submit a ticket while offline, reconnect, and verify it appears exactly once in the server queue with the same location.
3. Assign a technician, set an ETA, add a work report, and confirm the employee can see the report and ETA.
4. Add an internal note and verify it remains hidden from the requester.
5. Verify each role sees only the navigation and ticket actions permitted to that role.
6. Verify mail delivery, backup restore and scheduled/automatic monitoring from the actual hosting account.
