#!/usr/bin/env bash
# Build the installable release ZIP and its SHA-256 file.
#
#   scripts/build-release.sh [version]
#
# Run from a clean checkout after the tests pass. The ZIP contains production
# dependencies and compiled assets, so hosts need neither Composer nor npm.
set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
cd "$ROOT"

NAME="$(basename "$(git rev-parse --show-toplevel)")"
NAME="${RELEASE_NAME:-$NAME}"
VERSION="${1:-$(cat STARTER_VERSION)}"
OUT_DIR="$ROOT/build/release"
STAGE="$(mktemp -d)"
trap 'rm -rf -- "${STAGE:?}"' EXIT

if [ -n "$(git status --porcelain)" ]; then
    echo "The working tree has uncommitted changes. Commit or stash them first." >&2
    exit 1
fi

echo "Validating dependencies"
composer validate --strict
composer audit --locked || { echo "composer audit reported problems; fix them before releasing." >&2; exit 1; }

echo "Staging tracked files"
mkdir -p "$STAGE/app"
git archive --format=tar HEAD | tar -x -C "$STAGE/app"

cd "$STAGE/app"
echo "Building assets"
npm ci --ignore-scripts --no-audit --no-fund
npm run build
rm -rf -- "$STAGE/app/node_modules"

echo "Installing production dependencies"
composer install --no-dev --prefer-dist --optimize-autoloader --no-interaction --no-progress
composer check-platform-reqs --no-dev

# Nothing machine-specific or secret goes in the package. Source installs
# (a fallback when dist downloads fail) leave version history in vendor/.
find vendor -type d -name .git -prune -exec rm -rf -- {} +
rm -f -- .env database/database.sqlite bootstrap/cache/*.php
find storage -type f ! -name .gitignore -delete
test -f public/build/manifest.json

mkdir -p "$OUT_DIR"
ZIP="$OUT_DIR/$NAME-$VERSION-install.zip"
rm -f -- "$ZIP" "$ZIP.sha256"
(cd "$STAGE" && mv app "$NAME-$VERSION" && zip -qr -X "$ZIP" "$NAME-$VERSION")
(cd "$OUT_DIR" && sha256sum "$(basename "$ZIP")" > "$(basename "$ZIP").sha256")

echo "Built $ZIP"
cat "$ZIP.sha256"
