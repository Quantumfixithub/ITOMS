# Applying the Phase 1 + 2 update to your live site

No database changes. Takes about ten minutes. **Do not overwrite** `itoms_private/config/local.php` or anything in `itoms_private/storage/` (the package does not contain them).

## 1. Back up first
Admin > Backups > Start backup, then Verify, then Download. Also download your current `htdocs` by FTP.

## 2. Upload
Upload the contents of the zip over your existing `htdocs/` (FTP, overwrite; the zip root is the same layout as your original ITOMS.zip). New or changed:
- `static/` (new folder: CSS, JS, icons; replaces `assets/`)
- `.htaccess` (unchanged in behaviour, comment added), `index.php`, `manifest.json`, `offline.html`, `service-worker.js`
- `install/index.php`
- `itoms_private/app/...` and `itoms_private/routes/web.php`
- `docs/` and `tests/` are optional (they are blocked from the web either way)

## 3. Delete the old folder (important)
On the server, **delete the old `htdocs/assets/` folder**. If it is left behind, Apache will again answer `/assets` with 403 and the Assets page will stay broken. This is the actual cause of your problem: a folder named `assets` hides the page called `/assets`.

Also delete `htdocs/itoms-infinityfree/` if it exists.

## 4. Rotate secrets (recommended)
The zip you shared contained your live database password and `APP_KEY`. In the InfinityFree panel change the MySQL password, edit `itoms_private/config/local.php` on the server to match, and replace `APP_KEY` with a new random 64-character hex string. Everyone will be signed out once.

## 5. Check
1. Sign in and click **Assets**. You should see "No assets have been registered yet" with **Register asset**.
2. Click **Locations & vendors**, add one of each, then **Register asset**. Open it, print the QR label.
3. In a private window open `https://your-domain/itoms_private/config/local.php`: it must say 403.
4. Browsers that visited the site before will fetch the new service worker automatically (cache name `itoms-v1.0.1`). If a page looks old, reload once.

## Rollback
Restore the `htdocs` copy from step 1 (including the old `assets/` folder). The database was never touched.
