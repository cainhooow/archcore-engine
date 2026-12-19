#!/usr/bin/env bash
# Concurrency regression: disposable MariaDB 11.4, corrected build must pass, 0.12.8 baseline (given path) must be detected.
# usage: run.sh [baseline-ce-path]
set -u; cd "$(dirname "$0")"; CE="$(cd ../.. && pwd)"; N=ce-conc-$$; PORT=$((34000 + $$ % 1000))
docker run -d --rm --name "$N" -e MARIADB_ROOT_PASSWORD=t -e MARIADB_DATABASE=w -p 127.0.0.1:$PORT:3306 mariadb:11.4 >/dev/null
trap 'docker stop "$N" >/dev/null 2>&1' EXIT
until docker exec "$N" mariadb -uroot -pt -e 'select 1' >/dev/null 2>&1; do sleep 1; done
export CE_DB_PORT=$PORT; rc=0
echo "== corrected build"; php run.php "$CE" pass || rc=1
if [ -n "${1:-}" ]; then echo "== negative control ($1)"; php run.php "$1" fail || rc=1; fi
exit $rc
