#!/usr/bin/env bash
# Runs browser E2E on the isolated test database only. Requires MySQL up (scripts/dev-mysql.sh) and Chrome.
set -euo pipefail
cd "$(dirname "$0")/.."
export APP_ENV=testing
php artisan e2e:seed
php artisan serve --host=127.0.0.1 --port=8765 >/tmp/e2e-serve.log 2>&1 &
SERVER=$!
trap 'kill $SERVER 2>/dev/null || true' EXIT
for i in $(seq 1 30); do curl -sf -o /dev/null http://127.0.0.1:8765/login && break; sleep 1; done
for t in jobs-page admin phase3; do
  php artisan e2e:seed >/dev/null   # fresh fixtures for every script (test database only)
  (cd e2e && node "$t".e2e.mjs)
done
