# Publishing ITOMS on GitHub and running the demo

## Important: GitHub Pages is not an application host
ITOMS uses PHP 8 and MySQL/MariaDB. GitHub can host this source repository, but GitHub Pages cannot run the PHP backend or database.

## Recommended setup
1. Create a **private** GitHub repository first if you are still reviewing the code.
2. Upload the contents of this repository (the files at its root, not an enclosing `htdocs` folder).
3. Before making it public, inspect the repository for credentials, real user data, backups, logs and uploaded files.
4. Choose PHP 8-compatible hosting with MySQL/MariaDB for the live demo.
5. Create a new, empty demo database on that host.
6. Upload the application files to the hosting document root, keeping `itoms_private` protected as intended by the included `.htaccess` rules.
7. Open `/install/` and complete installation using the new demo database.
8. On the empty demo database only, run the included demo seed script as documented in `README.md`.
9. Create demo-only accounts and passwords. Never reuse production credentials.
10. Remove or disable the installer after installation and verify private paths cannot be accessed over the web.

## Configuration
`itoms_private/config/local.php` is intentionally excluded. The installer creates this file for the target hosting environment. Never commit it.

## Demo data
The demo seed script is included. Use it only on a new, throw-away demo database. Review the script and its printed demo credentials before sharing the demo URL.

## Before going public
- Review all source files for hard-coded API keys, passwords, tokens and private URLs.
- Confirm that the database contains fictional demo data only.
- Confirm that uploads and backups are not publicly accessible.
- Use a separate demo administrator account and rotate/remove it when no longer needed.
