# Migrations, backup and rollback

## Before upgrading
Admin > Backups > Start backup, Verify, Download. Also download `htdocs` by FTP.

## Upgrade
1. Upload the new files over the old ones, except `itoms_private/config/local.php` and `itoms_private/storage/`.
2. Delete the old `htdocs/assets/` folder and any `itoms-infinityfree/` folder.
3. Sign in as Super Admin. Admin > Migrations (`/admin/migrations`) lists pending migrations; apply them. Each file in `itoms_private/database/migrations/` runs once and is recorded. Current schema version: 10.
4. Check Control Centre health and the Assets page.

## Rollback
Migrations only add tables, columns and rows. To roll back, restore the pre-upgrade backup into the database and re-upload the old files. Partial rollback is not supported.

## Rotate secrets
Change the MySQL password in the panel, update `local.php`, and generate a new `APP_KEY`. Stored secrets encrypted with the old key (AI keys, if set) must be entered again.

## Things that can go wrong (seen on a real site)
- **Two files with the same number** (for example an old `0002_something.sql` left on the server next to the new `0002_helpdesk.sql`). Only one can run, so the other upgrade is silently skipped. The Database updates page now lists duplicates and refuses to run them. Delete the stale file.
- **A skipped version hidden by "Baseline".** If the stored schema number is higher than a version that never ran, older versions used to be shown as Baseline. A version is now Baseline only when nothing newer has been applied, so a skipped one shows as Pending, and the site keeps non-admins on the "being updated" page until you run it.
- **Folder named `assets` in `htdocs/`.** It blocks the `/assets` page. Delete it.
- **Missing `.htaccess`** (dotfiles are skipped by some zip tools). Pretty addresses then return 404.
