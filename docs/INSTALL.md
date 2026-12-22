# Install

There are two ways to install: the release ZIP with the browser installer (shared hosting, no shell needed) and a source checkout (developers and hosts with SSH).

## Requirements

- PHP 8.3 or 8.4 for both web and cron. Check them separately; panels often differ.
- Extensions: ctype, curl, dom, fileinfo, filter, hash, mbstring, openssl, pcre, pdo, pdo_mysql, session, tokenizer, xml. gd is optional.
- MySQL 8.4 or MariaDB 10.11 with InnoDB and utf8mb4, an empty database and a user with full rights on it.
- HTTPS on the address you will use.
- Optional: authenticated SMTP with TLS, and a cron entry (see [HOSTING.md](HOSTING.md)).

## Release ZIP with the browser installer

Download `clientdesk-<version>-install.zip` and its `.sha256` file from the [release page](https://github.com/sreeni90/clientdesk/releases). They are attached to every release by the `Release package` workflow. To build the ZIP yourself from a tag, run `scripts/build-release.sh <version>` (needs PHP, Composer, Node and npm), or use the source checkout below.

1. In the control panel, select PHP 8.3 or 8.4, enable HTTPS and the extensions above. Create the database and its user. Write down the full names, including any account prefix.
2. Check the download: `sha256sum -c <name>-install.zip.sha256` should print `OK`.
3. Upload and extract the ZIP into a private folder, for example `/home/account/apps/myapp`. Point the subdomain's document root to its `public/` folder. Nothing outside `public/` should be reachable from the web.
4. Create the setup secret before the first web request. On your own computer, generate at least 32 random bytes, for example `openssl rand -hex 32`. Save the value in `storage/app/private/installer/setup-secret.txt` inside the private folder (create the `installer` folder if needed) with the file manager. The installer stays locked until this file exists.
5. Open `https://your-address/install`. Paste the secret. The installer runs read-only server checks first; fix anything marked **Fix** and reload.
6. Enter the site address, database details, your owner account and optional SMTP settings. The installer checks the database connection and refuses a database that already has tables. If anything fails, nothing has been changed.
7. The installer then writes the private `.env` file with a new application key, runs the packaged migrations, creates your owner account and first workspace, removes the setup secret and closes for good. A setup that stops part way can be resumed by submitting the same details again.
8. Sign in from a second browser and run the smoke test below.

Back up the `.env` file (it holds the `APP_KEY`) somewhere outside the hosting account. Encrypted data cannot be read without it.

## Source checkout

```bash
git clone https://github.com/sreeni90/clientdesk.git myapp
cd myapp
composer install --no-dev --optimize-autoloader
npm ci && npm run build
cp .env.example .env
php artisan key:generate
# Edit DB_*, APP_URL, MAIL_* in .env. Set APP_ENV=production and APP_DEBUG=false.
php artisan migrate --force
php artisan starter:install
```

`starter:install` asks for the owner name, email, password and first workspace. Shell access already proves control of the server, so no setup secret is needed.

## Post-install smoke test

- `/install` returns "Not found".
- Requests for `/.env`, `/composer.json`, `/storage/logs/laravel.log` and `/.git/config` return 403 or 404 with no content.
- Sign in, open the workspace, upload a small text file and download it again.
- Open **Installation** and send a test email. Check that it arrived.
- Open a file's download link in a private window: it must ask you to sign in.
- Open **Contacts**, choose **Import CSV** and upload a small file with one row repeated in different capitals. The preview must flag the repeat; confirm and check that one contact was added and the counts add up.
- Qualify the contact, book a follow-up for today and check that **Today** lists it. Mark it done, close the deal as won and check **Reports**: the amount leaves open value and joins won value.

## After install

- Registration starts as invite-only. You can open it to everyone in **Installation** after a successful test email.
- Only operators can create workspaces until you change that setting.
- Add the cron entry from [HOSTING.md](HOSTING.md). Without it, the app works but failed emails are retried only when someone presses **Retry**.
