# Migrations
`schema.sql` is the baseline (schema version 1). Future changes go here as numbered files, e.g. `0002_add_something.sql`.
Apply pending ones with `php tools/migrate.php` (CLI) or from the installer's recovery screen. Applied versions are stored in `settings.schema_version`.
