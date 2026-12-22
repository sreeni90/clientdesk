# ClientDesk

A self-hosted sales CRM for a consultant or a small agency: move from a spreadsheet of leads to a short daily list of contacts, next actions and deals, with clear ownership and pipeline totals you can reproduce.

Status: **0.1.0, not yet released.** Built on the shared [Laravel SaaS Starter](https://github.com/sreeni90/laravel-saas-starter) 0.1.0 (see `STARTER_VERSION` and `.starter-origin`). Names and the support matrix are provisional until the release checks pass on real hosts.

## The workflow

1. **Contacts and companies.** A contact has a name, a required email, an optional company and phone, an owner, a lead status and notes. Emails are compared after trimming and lowercasing, so `Avery@Example.com` and `avery@example.com` are one contact per workspace. Typing a company name always creates a new company: similar names are never merged.
2. **CSV import (managers).** Upload a UTF-8 CSV with a header row, up to 500 rows and 2 MB. Match the columns, then check a preview that marks every row as *will be added*, *will be skipped* (duplicate in the file or already in the workspace) or *rejected* (with the reason). Confirming applies exactly that preview: a changed file is refused, duplicates are checked again, existing contacts are never overwritten, and the added, skipped and rejected counts always add up to the rows in the file. Confirming twice returns the first result. The uploaded file is deleted after the import or when the preview expires (60 minutes).
3. **Pipeline.** One pipeline per workspace in one currency. Managers name and order the open stages; the *won* and *lost* outcomes always exist once each. Qualifying a lead opens its deal and records the conversion in one step; repeating the request, even at the same moment from two tabs, gives the same single deal. Losing a deal needs a reason. Reopening a closed deal puts it back in an open stage and records what it was before.
4. **Today.** Overdue and due-today follow-ups, grouped by owner, where *today* is each owner's own day in their time zone. Mark one done or move it to another date. The screen reads the data directly, so it works without cron.
5. **Reports.** Open value (deals open right now), won value and losses (deals closed in the chosen period, in the workspace time zone). A deal is in one total only, so closing a 500 deal in a 900 pipeline leaves 400 open and adds 500 to won. The owner can export contacts and deals as spreadsheet-safe CSV; each export is written to the activity log.

**Who sees what.** Sales members see and work the contacts, deals and follow-ups assigned to them; anything else is a plain 404. Managers see the whole team, import, assign owners and configure the pipeline. The owner also exports and removes contacts permanently.

### Demo

```bash
php artisan clientdesk:demo <workspace-slug>
```

Runs the handbook's demo script on synthetic data: imports three contacts including one duplicate, qualifies two leads into deals (500 and 400), books a Friday follow-up and marks it done, books another for today, then closes the 500 deal as won and prints the totals (open 400, won 500). It only runs on a workspace with no contacts. All demo names and addresses are made up.

### Limits in 0.1.0

- One pipeline and one currency per workspace. No email sync, marketing automation or customer portal: those need consent, retention and sender rules first.
- Import adds new contacts only; it never updates existing ones.
- No duplicate merge tool for contacts already in the workspace.

## What comes from the starter

Accounts with email verification, workspaces with member, manager and owner roles, invitations, private files, an email outbox, a browser installer gated by a one-time secret, and portable `starter:backup` / `starter:restore` ZIPs. All of it runs on ordinary shared hosting.

## Screenshots

At 360 px, from the keyboard-only browser pass (more, and 1280 px versions, in [docs/screenshots](docs/screenshots/README.md)):

<p>
<img src="docs/screenshots/today-360.png" alt="Today screen at 360 px with follow-ups grouped by owner" width="200">
<img src="docs/screenshots/import-preview-360.png" alt="Import preview at 360 px with a duplicate and a rejected row" width="200">
<img src="docs/screenshots/contact-360.png" alt="Contact page at 360 px with long values" width="200">
</p>

## Requirements

| Component | Supported targets |
| --- | --- |
| PHP | 8.3 and 8.4 (web and CLI) |
| Laravel | 13.48 (security fixes until March 17, 2028) |
| Database | MySQL 8.4 or MariaDB 10.11, InnoDB, utf8mb4 |
| Services | SMTP recommended, cron optional. No Redis, queue worker, daemon or Docker. |

Tested in development on PHP 8.3 with MariaDB 10.11 and SQLite. MySQL 8.4 and PHP 8.4 run in CI. See [docs/CHECKS.md](docs/CHECKS.md).

## Download and install

Each [release](https://github.com/sreeni90/clientdesk/releases) has an install ZIP, `clientdesk-<version>-install.zip`, and its `.sha256` file. The `Release package` workflow builds both from the release's tag and attaches them when the release is published. The ZIP holds production dependencies and compiled assets, so the host needs neither Composer nor npm. Follow [docs/INSTALL.md](docs/INSTALL.md) to upload it and run the browser installer.

To build the ZIP yourself from a tag, run `scripts/build-release.sh <version>` (needs PHP, Composer, Node and npm). To install from source, run `composer install --no-dev --optimize-autoloader`, then `npm ci && npm run build`, then follow "Source checkout" in [docs/INSTALL.md](docs/INSTALL.md).

## Quick start for developers

```bash
composer install && npm ci && npm run build
cp .env.example .env && php artisan key:generate
# set DB_* in .env
php artisan migrate
php artisan starter:install
php artisan clientdesk:demo <workspace-slug>   # optional synthetic demo data
php artisan serve
php artisan test
```

Set `CLIENTDESK_CURRENCY` (default `USD`) for the currency of new pipelines. Managers can change it until a deal has an amount.

## Documentation

- [Install](docs/INSTALL.md): release ZIP with the browser installer, or a source checkout
- [Hosting](docs/HOSTING.md): host checklist, cron, troubleshooting
- [Upgrade](docs/UPGRADE.md) and [Backup and recovery](docs/RECOVERY.md)
- [Architecture](docs/ARCHITECTURE.md) and [Generating an application](docs/GENERATING-AN-APP.md)
- [ClientDesk and shared checks](docs/CHECKS.md) and the [release checklist](docs/release-checklist.md)
- [Contributing](CONTRIBUTING.md), [Security policy](SECURITY.md), [Changelog](CHANGELOG.md)

## License

MIT. See [LICENSE](LICENSE) and [THIRD-PARTY-NOTICES.md](THIRD-PARTY-NOTICES.md).
