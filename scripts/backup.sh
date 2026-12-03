#!/usr/bin/env bash
# Backup the production database to a timestamped, gzipped dump under backups/.
# Usage: ./scripts/backup.sh            (backs up the jobhunter database)
# Uses the same user-space MySQL as scripts/dev-mysql.sh. Never deletes anything.
set -euo pipefail
cd "$(dirname "$0")/.."
source scripts/dev-mysql.sh
DB="${DB_DATABASE:-jobhunter}"
mkdir -p backups
OUT="backups/${DB}-$(date +%Y%m%d-%H%M%S).sql.gz"
"$HOME/mysql/bin/mysqldump" -uroot -S "$HOME/mysql.sock" --single-transaction --routines --triggers "$DB" | gzip > "$OUT"
echo "$OUT"
