# Backup and recovery

## What a backup contains

`php artisan starter:backup [path] [--password=...]` writes one ZIP with:

- `manifest.json`: app name, starter version, time, database engine, migrations and the row count of every table.
- `database/<table>.jsonl`: every row of every business table. Framework tables (sessions, cache, jobs, password reset tokens) are left out.
- `files/workspaces/...`: every private upload.

With `--password`, every entry is AES-256 encrypted. The `APP_KEY` is never included: store `.env` separately. Without the matching key, encrypted columns (such as pending invitation tokens, unused portal sign-in links and the email sync password) cannot be read: after restoring into an installation with a different key, a manager enters the mailbox password again on **Portal and email**.

No `mysqldump` is needed, so it works on hosts without shell tools for databases. You can also keep using the hosting panel's own backups.

## Restore

1. Extract the same release version into a new private folder.
2. Create an empty database. Copy the original `.env` and change only the `DB_*` values (and `APP_URL` if the address changes).
3. Run `php artisan starter:restore backup.zip --password=...`.

The restore refuses a database that already has data, creates the schema with the packaged migrations, refuses a backup from a newer version, loads the rows, copies the files and compares every table's row count with the manifest. The installer stays closed because the restored data marks the site as installed.

4. Sign in, open one private file and compare a few record counts with the manifest.

## Restore drill

Pick a backup at random every month. Restore it into an isolated database with the correct key and files. Sign in, compare counts, open one private file and record the recovery time and the age of the snapshot. The 0.1.0 drill took under five seconds for a small dataset (see [CHECKS.md](CHECKS.md)).

## Deletion and retention

- Deleting a workspace removes its members, invitations, activity, outbox rows and files at once.
- Old expired or revoked invitations are purged daily after 30 days when cron runs.
- Backups keep deleted data until the backup itself is deleted. Set a retention period for backup files with the operator.
