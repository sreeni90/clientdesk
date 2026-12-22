# Shared checks

Results of the shared release cases (S-T01 to S-T10) for the starter. Each generated application repeats these with its own product cases before release.

## Run of 22 December 2026, starter 0.1.0 (pre-release)

Environment: Laravel 13.48.0, Livewire 4.4.13, PHP 8.3.6 (CLI and the PHP built-in web server), Composer 2.8.12, Node 22.24. Databases: MariaDB 10.11.14, MySQL 8.0.46 and SQLite. The automated suite (104 tests at the time, 106 now) passed on all three, including the full browser install and the restore into a second database.

Not run in this environment, and covered by CI or still open: MySQL 8.4 (CI job), PHP 8.4 (CI job), a real shared-hosting account, and a real SMTP server. The 360 px keyboard pass now runs in headless Chrome, here and in GitHub Actions (see S-T08).

| Case | Result | Evidence |
| --- | --- | --- |
| S-T01 Installer without a secret, then after setup | Pass | `InstallerTest`: locked page reveals no paths; short secrets ignored; wrong secrets rate-limited after 5 tries; failed database check writes nothing; after setup `/install`, unlock and submit all return 404 even with a new secret. Release ZIP run: `/install` 403 before the secret, 404 after setup, secret file removed, `.env` mode 600. |
| S-T02 Cross-workspace replay | Pass | `WorkspaceIsolationTest`: overlapping slugs; replayed show, settings, activity, export, download, delete, retry and transfer requests return 404; no record, email, activity or delivery change on the target. Operators get 404 on workspaces they do not belong to. |
| S-T03 Member removed with an open Livewire screen | Pass | `MembershipTest`: the next Livewire request fails while rehydrating and the change is not saved; the full page and the CSV export return 404. Exports run synchronously, so no queued export can outlive the revocation. A demoted manager is refused (403) on the next action. |
| S-T04 Hidden fields to raise privileges | Pass | `PrivilegeEscalationTest` and `RegistrationTest`: `is_operator`, `email_verified_at`, `current_workspace_id`, `owner_user_id` and `slug` are ignored; the owner role cannot be granted by invitation or role change; the locked Livewire workspace id cannot be changed. |
| S-T05 Repeat a successful public request | Pass for the starter's flows | Accepting an invitation twice creates one membership and one activity entry; each email has a unique outbox key and a sent email is not retried. The starter has no public business form; products that add one (forms, bookings, payments) must add an idempotency key and their own test. |
| S-T06 SMTP and cron disabled | Pass | `MailAndCronOutageTest`: invitations are saved when SMTP fails; the members page shows "Email not sent yet" with a Retry button; the dashboard counts waiting emails and says scheduled tasks are not running; expiry is enforced on every request without cron; retries stop after the configured limit. |
| S-T07 Disallowed upload and private path | Pass | `PrivateFilesTest`: PHP, HTML, SVG, a PHP file renamed to .png, a .txt with a script tag and an oversized PDF are rejected; nothing is written to disk. `/storage/...` paths return 404; guests are sent to sign in and non-members get 404; quarantined files are not served. Release ZIP run: `/.env`, `/composer.json`, `/storage/logs/laravel.log` and `/.git/config` return 404. |
| S-T08 Long labels, keyboard and 360 px | Pass | `InterfaceTest`: every page has a skip link, a main landmark and a viewport; every control has a label; errors use `role="alert"`, `aria-invalid` and `aria-describedby`; the mobile menu is a native disclosure that works by keyboard without scripts; long names wrap. Browser pass (`tests/Browser/run.mjs`, workflow `Browser pass`): headless Chrome at 360 x 800 with an 82-character workspace name and a 66-character owner name signs in by keyboard, walks all 9 signed-in pages and 3 guest pages with Tab only (opening the mobile menu with Enter), and sends 5 forms with bad input. Every control was reached, every focused control showed a visible change and stayed inside the 360 px view, every error was visible, tied to its field and inside the view, and no page scrolled sideways. Fixed on the way: a field with help text lost the help when it showed an error, and a wrong password in the change-password form also showed beside the email form's password field. Screenshots at 360 px and 1280 px: [docs/screenshots](screenshots/README.md). Not covered: a screen reader and a real phone. |
| S-T09 Restore a snapshot to a separate account | Pass | `BackupRestoreTest` on SQLite, MariaDB and MySQL: sign-in hash, encrypted invitation token, file bytes and every table's row count match. Release ZIP drill: backup with a password, restore into a fresh extraction and an empty MariaDB database, `/install` stays closed, owner signs in and opens the private file. Total drill time 4.4 s, restore step 0.2 s. |
| S-T10 Upgrade the previous release | Not applicable | 0.1.0 is the first release, so there is no earlier version to upgrade from. Migrations were rolled back and re-applied on MariaDB without errors. The procedure is in `docs/UPGRADE.md`. |

## Problems found and fixed during these checks

- The installer's empty-database check could see tables from other databases on the same MySQL or MariaDB server. It now lists only the target database.
- The release ZIP returned errors before setup because the framework defaults expected a database session store. Defaults are now file sessions and cache, the sync queue and MySQL.
- Source installs could leave version history inside `vendor/` in the ZIP; the release script now removes it.
- A test email sent with the log mailer counted as working email. It no longer does.

## Generated application

`scripts/new-app.sh ../linkbio "LinkBio"` produced a separate repository that installed its dependencies, built assets, migrated on MariaDB, installed an owner with `starter:install`, passed its copy of the test suite and served the sign-in page and the owner's dashboard.
