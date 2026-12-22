# ClientDesk

Built on the shared Laravel SaaS Starter 0.1.0. Replace this README with the product's own purpose, screenshot and demo before the first release.

A shared, self-hosted starting point for small Laravel SaaS applications. It provides accounts, workspaces with roles, invitations, private file uploads, an email outbox, a browser installer and portable backups, and it runs on ordinary shared hosting.

Ten independent applications are planned on top of it (LinkBio, ShortLink, FormKit, FeedBoard, DocSpace, TaskFlow, ClientDesk, InvoiceKit, SupportDesk and BookSlot). Each is generated from this starter as its own repository.

Status: **0.1.0, released 2026-12-22** ([release page](https://github.com/sreeni90/clientdesk/releases/tag/v0.1.0)). Names and the support matrix are provisional until the release checks pass on real hosts.

## What you get

- **Accounts:** registration modes (open, invite-only, closed), email verification, throttled sign-in, password reset and password confirmation.
- **Workspaces:** members, managers and an owner; invitations accepted once with the matching verified address; removal that takes effect on the next click; ownership transfer and deletion behind password confirmation.
- **Isolation:** every workspace route and Livewire action re-checks the active membership; records from other workspaces return 404.
- **Private files:** content-checked uploads stored under random names outside the web root, downloaded only through a policy check.
- **Email outbox:** saved work never depends on email. Failed emails stay visible and are retried by cron or by hand.
- **Installer:** a browser installer gated by a one-time secret file, with read-only server checks, a resumable journal and a permanent close.
- **Backups:** `starter:backup` and `starter:restore` produce and verify portable, optionally encrypted ZIPs without `mysqldump`.
- **Interface:** Blade, Livewire and Tailwind; mobile menu, dark theme, keyboard-friendly forms with labelled fields.

## Screenshots

At 360 px, from the keyboard-only browser pass (more, and 1280 px versions, in [docs/screenshots](docs/screenshots/README.md)):

<p>
<img src="docs/screenshots/workspace-overview-360.png" alt="Workspace overview at 360 px with a long workspace name" width="200">
<img src="docs/screenshots/settings-360.png" alt="Workspace settings at 360 px" width="200">
<img src="docs/screenshots/sign-in-error-360.png" alt="Sign-in error at 360 px" width="200">
</p>

## Requirements

| Component | Supported targets |
| --- | --- |
| PHP | 8.3 and 8.4 (web and CLI) |
| Laravel | 13.48 (security fixes until March 17, 2028) |
| Database | MySQL 8.4 or MariaDB 10.11, InnoDB, utf8mb4 |
| Services | SMTP recommended, cron optional. No Redis, queue worker, daemon or Docker. |

Tested in development on PHP 8.3 with MariaDB 10.11, MySQL 8.0 and SQLite. MySQL 8.4 and PHP 8.4 are covered by CI. See [docs/CHECKS.md](docs/CHECKS.md).

## Quick start for developers

```bash
composer install && npm ci && npm run build
cp .env.example .env && php artisan key:generate
# set DB_* in .env
php artisan migrate
php artisan starter:install
php artisan serve
php artisan test
```

## Documentation

- [Install](docs/INSTALL.md): release ZIP with the browser installer, or a source checkout
- [Hosting](docs/HOSTING.md): host checklist, cron, troubleshooting
- [Upgrade](docs/UPGRADE.md) and [Backup and recovery](docs/RECOVERY.md)
- [Architecture](docs/ARCHITECTURE.md) and [Generating an application](docs/GENERATING-AN-APP.md)
- [Shared checks](docs/CHECKS.md) and the [release checklist](docs/release-checklist.md)
- [Contributing](CONTRIBUTING.md), [Security policy](SECURITY.md), [Changelog](CHANGELOG.md)

## License

MIT. See [LICENSE](LICENSE) and [THIRD-PARTY-NOTICES.md](THIRD-PARTY-NOTICES.md).
