#!/usr/bin/env bash
# Builds the zip that is uploaded to a host with no command line.
#
# It stages the tree, installs with --no-dev so the packaged autoloader matches what ships
# (a dev autoloader in a no-dev tree dies on a missing dev package), then zips the stage.
# Never zip the working copy directly: it carries tests, backups, local storage and dev packages.
#
# Usage: bash scripts/build-upload-zip.sh [output.zip]
set -euo pipefail

root="$(cd "$(dirname "$0")/.." && pwd)"
out="${1:-/downloads/globaljobhunter-upload.zip}"
stage="$(mktemp -d)"

cd "$root"
tar -cf - \
  --exclude=.git --exclude=node_modules --exclude=tests --exclude=backups \
  --exclude=storage/app --exclude=storage/logs --exclude=storage/framework/cache \
  --exclude=storage/framework/views --exclude=storage/framework/sessions \
  --exclude=storage/framework/testing --exclude=e2e/node_modules --exclude=.env \
  . | tar -xf - -C "$stage"

cd "$stage"
mkdir -p storage/framework/views
touch storage/framework/views/.gitignore
php "$HOME/bin/composer.phar" install --no-dev --optimize-autoloader --no-scripts --no-interaction
rm -f bootstrap/cache/*.php

rm -f "$out"
zip -q -X -r "$out" .
echo "$out $(stat -c%s "$out") bytes $(unzip -Z1 "$out" | wc -l) files"
rm -rf "$stage"
