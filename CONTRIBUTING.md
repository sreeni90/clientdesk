# Contributing

Thanks for helping. This starter is the base for several independent applications, so changes should stay small, tested and easy to copy into generated apps.

## Local setup

Requirements: PHP 8.3 or 8.4 with the extensions in [docs/HOSTING.md](docs/HOSTING.md), Composer 2, Node 22, and MySQL 8.4 or MariaDB 10.11 (SQLite works for quick test runs).

```bash
composer install
npm ci
npm run build
cp .env.example .env
php artisan key:generate
# set DB_* in .env, then:
php artisan migrate
php artisan starter:install --name="Dev" --email=dev@example.org --workspace="Dev workspace"
php artisan serve
```

## Tests

```bash
php artisan test                      # SQLite in memory
DB_CONNECTION=mariadb DB_DATABASE=starter_test DB_USERNAME=... DB_PASSWORD=... php artisan test
```

The full browser-install and restore tests need extra empty databases. Set `INSTALLER_TEST_DB_DRIVER`, `INSTALLER_TEST_DB_DATABASE`, `INSTALLER_TEST_DB_USERNAME`, `INSTALLER_TEST_DB_PASSWORD` (and `_HOST`, `_PORT` if needed) and `RESTORE_TEST_DB_DATABASE`. Without them those two tests are skipped on MySQL and MariaDB.

## Coding style

- Run `vendor/bin/pint` before committing.
- One action class per state-changing use case in `app/Actions`.
- Validate in a Form Request or the Livewire action, then pass only validated values to the action.
- Every workspace route and Livewire method checks the active membership and a policy. Inaccessible records return 404; disallowed actions return 403.
- Never store message bodies, tokens or passwords in logs, activity metadata or deliveries.

## Pull requests

Use the pull request template. Describe the expected behavior, list the shared checks (S-T01 to S-T10) you ran, and add tests for every new policy or flow. Use the issue templates for bugs and planned work.
