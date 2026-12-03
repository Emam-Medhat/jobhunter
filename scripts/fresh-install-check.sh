#!/usr/bin/env bash
# Verifies the documented fresh-install path against a throwaway database.
#
#   scripts/fresh-install-check.sh prepare   # create the DB, migrate, seed (no provider call)
#   scripts/fresh-install-check.sh import    # run the real keyless import against that DB
#   scripts/fresh-install-check.sh all       # prepare + import (the whole documented path)
#   scripts/fresh-install-check.sh drop      # remove the throwaway database
#
# Never touches jobhunter (dev) or jobhunter_test (tests). The database name defaults to
# jobhunter_fresh and can be overridden as the second argument.
#
# MySQL client: set MYSQL_BIN and MYSQL_ARGS if the client is not plain `mysql -u root`.
#   MYSQL_BIN=$HOME/mysql/bin/mysql MYSQL_ARGS="-S $HOME/mysql.sock -u root" scripts/fresh-install-check.sh all
set -euo pipefail

STEP=${1:-all}
DB=${2:-jobhunter_fresh}
MYSQL=${MYSQL_BIN:-mysql}
read -r -a MYSQL_ARGS <<< "${MYSQL_ARGS:--u root}"

case "$DB" in
    jobhunter|jobhunter_test) echo "Refusing to touch $DB: this script only works on a throwaway database." >&2; exit 2 ;;
esac

cd "$(dirname "$0")/.."

create_db() {
    "$MYSQL" "${MYSQL_ARGS[@]}" -e "DROP DATABASE IF EXISTS \`$DB\`; CREATE DATABASE \`$DB\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
    echo "created empty database $DB"
}

counts() {
    "$MYSQL" "${MYSQL_ARGS[@]}" -t -e "
        SELECT (SELECT COUNT(*) FROM \`$DB\`.jobs) AS jobs,
               (SELECT COUNT(*) FROM \`$DB\`.companies) AS companies,
               (SELECT COUNT(*) FROM \`$DB\`.sources) AS sources,
               (SELECT COUNT(*) FROM \`$DB\`.sources WHERE enabled = 1) AS sources_enabled,
               (SELECT COUNT(*) FROM \`$DB\`.source_scan_logs) AS scan_logs;"
}

case "$STEP" in
    prepare)
        create_db
        export DB_DATABASE="$DB"
        php artisan migrate --seed --force
        counts
        echo "Next: php artisan jobs:first-import   (or: $0 import $DB)"
        ;;
    import)
        export DB_DATABASE="$DB"
        php artisan jobs:first-import
        counts
        ;;
    all)
        create_db
        export DB_DATABASE="$DB"
        php artisan migrate --seed --force
        php artisan jobs:first-import
        counts
        ;;
    drop)
        "$MYSQL" "${MYSQL_ARGS[@]}" -e "DROP DATABASE IF EXISTS \`$DB\`;"
        echo "dropped $DB"
        ;;
    *)
        echo "unknown step: $STEP (use prepare, import, all or drop)" >&2
        exit 2
        ;;
esac
