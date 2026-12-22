# Generating an application

Each product is its own repository generated from this starter. Copying does not carry later fixes, so every app records where it came from.

```bash
scripts/new-app.sh ../linkbio "LinkBio"
cd ../linkbio
git config user.name "<your name>" && git config user.email "<your email>"
composer install && npm ci && npm run build
cp .env.example .env && php artisan key:generate
# create the database named in .env, then:
php artisan migrate && php artisan test
git add -A && git commit -m "Generate LinkBio from starter 0.1.0"
```

The script copies tracked files only, sets the Composer package name and app name, writes `STARTER_VERSION` and `.starter-origin`, starts a fresh changelog and a new git history.

## Keeping apps up to date

- Keep a list of apps and the starter version each one is on.
- For a starter fix, open a patch in every affected app, rerun its tests and the shared checks, and release a maintenance version.
- Keep product-specific code out of the starter until at least two products need the same stable behavior.
