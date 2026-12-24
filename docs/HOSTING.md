# Hosting

The starter is built for ordinary shared hosting: PHP, MySQL or MariaDB, files and SMTP. It needs no Redis, queue worker, daemon, Docker or Node on the server.

## Runtime choices

| Service | Setting | Why |
| --- | --- | --- |
| Sessions | `SESSION_DRIVER=file` | Works on one server without extra services. |
| Cache | `CACHE_STORE=file` | Same. |
| Queue | `QUEUE_CONNECTION=sync` | No worker process. Email goes through the outbox instead. |
| Mail | `MAIL_MAILER=smtp`, `MAIL_TIMEOUT=10` | Short timeout so a slow mail server cannot hang a request. |
| Files | `storage/app/private` | Never linked into `public/`; downloads go through a policy check. |

These are also the built-in defaults when no `.env` exists, which is the state of a fresh release ZIP.

## Qualify a host

Before promising support for a provider, test a real account on the same plan:

- Map a subdomain to `public/`. Confirm HTTPS, URL rewriting (`public/.htaccess` for Apache/LiteSpeed) and that hidden files are not served.
- Check the web PHP and the cron PHP versions separately.
- Create a database and a scoped user; confirm InnoDB, utf8mb4 and that migrations run.
- Confirm `storage/` and `bootstrap/cache/` are writable without world-writable permissions.
- Send a test email from **Installation** and check a real mailbox.
- Measure upload and POST size limits and memory. The default upload limit is 5 MB (`config/starter.php`).
- Check whether the panel allows a cron entry and its smallest interval.

## Cron

```text
* * * * * cd /home/account/apps/myapp && /usr/bin/php artisan schedule:run >> /dev/null 2>&1
```

Use the panel's actual PHP binary and path. If the panel has separate time fields, paste only the part after the five stars.

| Task | With cron | Without cron |
| --- | --- | --- |
| Email retries | Every minute, bounded batches (`deliveries:retry`). | Owners see "Email not sent yet" and can press **Retry**. |
| Expired invitations | Removed daily after 30 days (`invitations:purge`). | Still refused on every request; rows stay until removed. |
| Heartbeat | Recorded every minute (`starter:heartbeat`). | Dashboard and **Installation** say scheduled tasks are not running. |
| ClientDesk email sync | Every five minutes (`clientdesk:sync-mail`), up to 50 messages a run. Also removes copied email text past each workspace's retention period. | Runs after the page is sent when someone opens **Today** or **Contacts** and the last sync is over 15 minutes old, or from **Sync now**. Old text is removed on those runs. |
| Portal sign-in links | Old used and expired links removed hourly (`clientdesk:prune-portal-links`). | Still refused on every use; rows stay until removed. |

On a five-minute plan everything still works; retries just happen less often.

## Email sync and the mail server

Email sync connects out to the workspace's IMAP server (usually port 993). Some shared hosts block outgoing connections on mail ports; ask the host if **Test connection** reports that it cannot connect. Mail servers on private or local network addresses (for example a mail server on the same machine) are refused unless you set `CLIENTDESK_MAIL_SYNC_ALLOW_PRIVATE_HOSTS=true`. Set `CLIENTDESK_MAIL_SYNC=false` to switch email sync off for the whole installation. The sync needs no `imap` PHP extension.

## Never expose the project root

If the panel cannot point the document root at `public/`, use a different plan. Do not move `.env`, `vendor/`, `storage/` or backups into the web root.

## Troubleshooting

| Symptom | First check | Next step |
| --- | --- | --- |
| Home works, other pages 404 | Document root and `public/.htaccess` | Restore the packaged `.htaccess` or ask the host to enable rewriting. |
| 500 after upload | `storage/logs/laravel.log`, PHP version, folder ownership | Fix permissions or missing extensions. Keep debug off. |
| 419 on sign-in | `APP_URL`, HTTPS, session folder writable | Correct the address and storage settings. |
| No styles | `public/build/manifest.json` | Upload the release ZIP's `public/build` folder again. |
| Emails not sent | **Installation** page, SMTP settings, cron | Fix SMTP, then press **Retry** or wait for cron. |
