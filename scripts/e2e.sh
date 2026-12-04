#!/usr/bin/env bash
# Runs browser E2E on the isolated test database only. Requires MySQL up (scripts/dev-mysql.sh) and Chrome.
set -euo pipefail
cd "$(dirname "$0")/.."
export APP_ENV=testing
php artisan e2e:seed
php artisan serve --host=127.0.0.1 --port=8765 >/tmp/e2e-serve.log 2>&1 &
SERVER=$!
CACHE_STORE=file php artisan queue:work --sleep=1 --tries=2 >/tmp/e2e-queue.log 2>&1 &   # real queue worker, as in production
WORKER=$!
trap 'kill $SERVER $WORKER 2>/dev/null || true' EXIT
for i in $(seq 1 30); do curl -sf -o /dev/null http://127.0.0.1:8765/login && break; sleep 1; done
for t in ${E2E_ONLY:-jobs-page admin phase3 phase4 phaseb phasec phased phaseD2 phasee phasef phaseg phasei phasej phasek phasel phasem phasen phaseo phasep phasep3 batch1 screens}; do
  php artisan e2e:seed >/dev/null   # fresh fixtures for every script (test database only)
  (cd e2e && node "$t".e2e.mjs)
done
