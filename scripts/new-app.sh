#!/usr/bin/env bash
# Generate a new application repository from this starter.
#
#   scripts/new-app.sh <target-directory> "<App Name>"
#
# The new repository gets its own history and records the starter version it
# came from in STARTER_VERSION, so later template fixes can be tracked.
set -euo pipefail

if [ $# -lt 2 ]; then
    echo "Usage: scripts/new-app.sh <target-directory> \"<App Name>\"" >&2
    exit 1
fi

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
TARGET="$1"
APP_NAME="$2"
STARTER_VERSION="$(cat "$ROOT/STARTER_VERSION")"
STARTER_COMMIT="$(git -C "$ROOT" rev-parse --short HEAD)"

if [ -e "$TARGET" ]; then
    echo "$TARGET already exists." >&2
    exit 1
fi

# Copy tracked files only (no vendor, node_modules, .env or local data).
mkdir -p "$TARGET"
git -C "$ROOT" ls-files -z | (cd "$ROOT" && xargs -0 tar -cf -) | tar -xf - -C "$TARGET"

cd "$TARGET"
SLUG="$(printf '%s' "$APP_NAME" | tr '[:upper:]' '[:lower:]' | tr -cs 'a-z0-9' '-' | sed 's/^-//; s/-$//')"

php -r '
$name = $argv[1]; $slug = $argv[2];
$json = json_decode(file_get_contents("composer.json"), true);
$json["name"] = "sreeni90/".$slug;
$json["description"] = $name.", a self-hosted Laravel application.";
file_put_contents("composer.json", json_encode($json, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)."\n");
$env = file_get_contents(".env.example");
$env = preg_replace("/^APP_NAME=.*$/m", "APP_NAME=\"".addcslashes($name, "\"\\\\\$")."\"", $env);
$env = preg_replace("/^DB_DATABASE=.*$/m", "DB_DATABASE=".str_replace("-", "_", $slug), $env);
file_put_contents(".env.example", $env);
' "$APP_NAME" "$SLUG"

# Point links at the new repository and retitle the README.
grep -rlF 'sreeni90/laravel-saas-starter' README.md SECURITY.md CONTRIBUTING.md docs .github composer.json 2>/dev/null \
    | xargs -r sed -i "s#sreeni90/laravel-saas-starter#sreeni90/$SLUG#g"
sed -i "1s/.*/# $APP_NAME/" README.md
sed -i "2a\\
Built on the shared Laravel SaaS Starter $STARTER_VERSION. Replace this README with the product's own purpose, screenshot and demo before the first release.\\
" README.md

# The package name is part of composer.lock's content hash.
if command -v composer > /dev/null; then
    composer update --lock --no-install --no-scripts --no-interaction --quiet || echo "Run 'composer update --lock' to refresh composer.lock." >&2
fi

printf '%s\n' "$STARTER_VERSION" > STARTER_VERSION
printf 'Generated from laravel-saas-starter %s (%s) on %s.\n' "$STARTER_VERSION" "$STARTER_COMMIT" "$(date -u +%Y-%m-%d)" > .starter-origin

cat > CHANGELOG.md <<CHANGELOG
# Changelog

## Unreleased

- Generated from the shared starter $STARTER_VERSION.
CHANGELOG

git init -q -b main
echo "Created $TARGET for $APP_NAME from starter $STARTER_VERSION."
echo "Next: set your git identity, run composer install, npm ci, npm run build, then php artisan test."
