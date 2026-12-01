#!/usr/bin/env bash
# Start the user-space MySQL 8 used for local development (no root needed).
# Usage: source scripts/dev-mysql.sh   (must be re-run in every shell/command session here)
export LD_LIBRARY_PATH="$HOME/libaio/usr/lib/x86_64-linux-gnu:${LD_LIBRARY_PATH:-}"
export PATH="$HOME/bin:$PATH"
if ! "$HOME/mysql/bin/mysqladmin" -uroot -S "$HOME/mysql.sock" ping >/dev/null 2>&1; then
  nohup "$HOME/mysql/bin/mysqld" --datadir="$HOME/mysqldata" --basedir="$HOME/mysql" \
    --socket="$HOME/mysql.sock" --port=3306 --bind-address=127.0.0.1 --mysqlx=OFF \
    --innodb-buffer-pool-size=128M --performance-schema=OFF --max-connections=30 > "$HOME/mysqld.log" 2>&1 &
  for i in $(seq 1 40); do "$HOME/mysql/bin/mysqladmin" -uroot -S "$HOME/mysql.sock" ping >/dev/null 2>&1 && break; sleep 1; done
fi
