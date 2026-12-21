# Deploying ITOMS on InfinityFree

Layout: `index.php`, `static/`, `install/`, `.htaccess` go in `htdocs/`. `itoms_private/` sits beside them inside `htdocs/` (it is blocked by `.htaccess`) or above it if your plan allows.

## New install
1. Create a MySQL database in the panel. Note host, name, user, password.
2. Upload the zip contents to `htdocs/` by FTP. Make `itoms_private/storage/` and `uploads/` writable.
3. Open `https://your-domain/install/`. Follow the steps (database, Super Admin, `APP_KEY`). It runs `schema.sql` and all migrations.
4. After it finishes, the installer writes `storage/installed.lock` and disables itself. Delete the `install/` folder anyway.
5. Check `https://your-domain/itoms_private/config/local.php` answers 403.

## Existing site
See `MIGRATIONS_AND_BACKUP.md`. Never overwrite `itoms_private/config/local.php` or `itoms_private/storage/`.

## Free-hosting limits to expect
- No cron: daily housekeeping runs on the first signed-in request of the day.
- Outbound HTTPS from PHP may be blocked, so AI providers and uptime checks to external hosts may fail. The assistant works without AI.
- Mail may be unavailable. Admins can set a password from Users.
- Execution time and file size limits are small; keep uploads modest.
