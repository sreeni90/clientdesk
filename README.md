# ClientDesk

A self-hosted sales CRM for a consultant or a small agency: move from a spreadsheet of leads to a short daily list of contacts, next actions and deals, with clear ownership and pipeline totals you can reproduce.

Status: **0.2.0, ready to tag**. Built on the shared [Laravel SaaS Starter](https://github.com/sreeni90/laravel-saas-starter) 0.1.0 (see `STARTER_VERSION` and `.starter-origin`). Names and the support matrix are provisional until the release checks pass on real hosts.

## The workflow

1. **Contacts and companies.** A contact has a name, a required email, an optional company and phone, an owner, a lead status and notes. Emails are compared after trimming and lowercasing, so `Avery@Example.com` and `avery@example.com` are one contact per workspace. Typing a company name always creates a new company: similar names are never merged.
2. **CSV import (managers).** Upload a UTF-8 CSV with a header row, up to 500 rows and 2 MB. Match the columns, then check a preview that marks every row as *will be added*, *will be skipped* (duplicate in the file or already in the workspace) or *rejected* (with the reason). Confirming applies exactly that preview: a changed file is refused, duplicates are checked again, existing contacts are never overwritten, and the added, skipped and rejected counts always add up to the rows in the file. Confirming twice returns the first result. The uploaded file is deleted after the import or when the preview expires (60 minutes).
3. **Pipeline.** One pipeline per workspace in one currency. Managers name and order the open stages; the *won* and *lost* outcomes always exist once each. Qualifying a lead opens its deal and records the conversion in one step; repeating the request, even at the same moment from two tabs, gives the same single deal. Losing a deal needs a reason. Reopening a closed deal puts it back in an open stage and records what it was before.
4. **Today.** Overdue and due-today follow-ups, grouped by owner, where *today* is each owner's own day in their time zone. Mark one done or move it to another date. The screen reads the data directly, so it works without cron.
5. **Reports.** Open value (deals open right now), won value and losses (deals closed in the chosen period, in the workspace time zone). A deal is in one total only, so closing a 500 deal in a 900 pipeline leaves 400 open and adds 500 to won. The owner can export contacts and deals as spreadsheet-safe CSV; each export is written to the activity log.

6. **Customer portal** (0.2.0). A manager turns the portal on under **Portal and email**. On a contact page, the contact's owner or a manager ticks that the customer agreed to receive sign-in emails and gives access; the customer is emailed a link. Customers never get a password: at `/portal/<workspace>` they ask for a link sent to the address they agreed to, and each link works once, within 30 minutes. Opening a link asks for a click first, so mail scanners that open links do not use it up. In the portal a customer sees their own deals (title, stage name or *Agreed* / *Closed*, amount), the updates the team shares with them and their own messages, and can send a message, which lands on the timeline and is emailed to the contact's owner. Internal notes, other contacts and reports never show. Access ends when the team removes it, when the customer chooses **Close my portal access**, when the contact's email address changes (the consent was for the old one) or when a manager turns the portal off; any open portal session ends on its next page load. A session also ends after 2 hours without a visit. Asking for a link never reveals whether an address has access.
7. **Email sync** (0.2.0). A manager connects one IMAP mailbox, such as a shared sales inbox or an address the team copies (Bcc) on customer emails. Emails sent by a team member to a contact are copied onto each recipient contact's timeline; emails from a contact onto that contact's timeline. Only the subject and up to 2,000 characters of text are copied, with quoted replies, signatures and attachments left out; messages over 2 MB keep only their subject. Every other message is read past and stored nowhere. The mailbox is only read: nothing is marked read, moved or deleted. A contact who asked not to be tracked can be left out with the choice on their page. After the retention period (365 days by default, set per workspace) the copied text is removed and the timeline keeps the subject. The password is stored encrypted with `APP_KEY` and never shown again. With cron, sync runs every five minutes; without it, opening **Today** or **Contacts** runs it after the page is sent when the last run is over 15 minutes old, and **Sync now** runs it by hand. A run reads at most 50 messages, never overlaps another and picks up where the last one stopped; the Message-ID keeps a message from being copied twice. It is written in plain PHP and needs no `imap` extension.

**Who sees what.** Sales members see and work the contacts, deals and follow-ups assigned to them, including portal access and copied emails for those contacts; anything else is a plain 404. Managers see the whole team, import, assign owners, configure the pipeline and set up the portal and email sync. The owner also exports and removes contacts permanently.

### Demo

```bash
php artisan clientdesk:demo <workspace-slug>
```

Runs the handbook's demo script on synthetic data: imports three contacts including one duplicate, qualifies two leads into deals (500 and 400), books a Friday follow-up and marks it done, books another for today, then closes the 500 deal as won and prints the totals (open 400, won 500). It only runs on a workspace with no contacts. All demo names and addresses are made up.

### Limits in 0.2.0

- One pipeline and one currency per workspace. No marketing automation.
- Email sync reads one IMAP mailbox per workspace with a username and password (or app password). Providers that allow only OAuth sign-in, such as Microsoft 365 work accounts, are not supported yet. ClientDesk never sends email from that mailbox, and replies are written in your own mail program.
- The portal shows deals and shared messages only: no files, quotes, invoices or self-service edits of contact details.
- Import adds new contacts only; it never updates existing ones.
- No duplicate merge tool for contacts already in the workspace.

## What comes from the starter

Accounts with email verification, workspaces with member, manager and owner roles, invitations, private files, an email outbox, a browser installer gated by a one-time secret, and portable `starter:backup` / `starter:restore` ZIPs. All of it runs on ordinary shared hosting.

## Screenshots

At 360 px, from the keyboard-only browser pass (more, and 1280 px versions, in [docs/screenshots](docs/screenshots/README.md)):

<p>
<img src="docs/screenshots/today-360.png" alt="Today screen at 360 px with follow-ups grouped by owner" width="200">
<img src="docs/screenshots/contact-360.png" alt="Contact page at 360 px with long values, portal access and email sync" width="200">
<img src="docs/screenshots/portal-home-360.png" alt="Customer portal at 360 px with a deal and messages" width="200">
</p>

## Requirements

| Component | Supported targets |
| --- | --- |
| PHP | 8.3 and 8.4 (web and CLI) |
| Laravel | 13.49 (security fixes until March 17, 2028) |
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

Optional settings for the portal and email sync (defaults shown):

| Key | Default | Meaning |
| --- | --- | --- |
| `CLIENTDESK_PORTAL_LINK_MINUTES` | 30 | How long a portal sign-in link works |
| `CLIENTDESK_PORTAL_IDLE_MINUTES` | 120 | A portal session ends after this long without a visit |
| `CLIENTDESK_MAIL_SYNC` | true | Set to false to switch email sync off for the installation |
| `CLIENTDESK_MAIL_SYNC_ALLOW_PRIVATE_HOSTS` | false | Allow mail servers on private or local addresses |
| `CLIENTDESK_MAIL_SYNC_BATCH` | 50 | Messages read per run |
| `CLIENTDESK_MAIL_SYNC_MAX_BYTES` | 2097152 | Larger messages keep only their subject |
| `CLIENTDESK_MAIL_SYNC_STALE_MINUTES` | 15 | Without cron, how old the last run must be before a visit starts one |

## Documentation

- [Install](docs/INSTALL.md): release ZIP with the browser installer, or a source checkout
- [Hosting](docs/HOSTING.md): host checklist, cron, troubleshooting
- [Upgrade](docs/UPGRADE.md) and [Backup and recovery](docs/RECOVERY.md)
- [Architecture](docs/ARCHITECTURE.md) and [Generating an application](docs/GENERATING-AN-APP.md)
- [ClientDesk and shared checks](docs/CHECKS.md) and the [release checklist](docs/release-checklist.md)
- [Contributing](CONTRIBUTING.md), [Security policy](SECURITY.md), [Changelog](CHANGELOG.md)

## License

MIT. See [LICENSE](LICENSE) and [THIRD-PARTY-NOTICES.md](THIRD-PARTY-NOTICES.md).
