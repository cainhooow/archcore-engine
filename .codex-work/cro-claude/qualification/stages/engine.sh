#!/bin/bash
# Motor de identidade (SQLite) + MariaDB real em contêiner efêmero com namespace da execução.
source "$(dirname "$0")/../lib.sh"; N=$QUALIFY_NS-mdb
docker rm -f $N >/dev/null 2>&1; docker run -d --name $N --label com.archgti.lab-owner=$LAB_OWNER -e MARIADB_ROOT_PASSWORD=q$$pw -e MARIADB_DATABASE=mmid -p 127.0.0.1::3306 mariadb:11.4 >/dev/null
trap 'docker rm -fv $N >/dev/null 2>&1' EXIT
for i in $(seq 1 60); do docker exec $N mariadb -uroot -pq$$pw -e 'select 1' >/dev/null 2>&1 && break; sleep 1; done
PORT=$(docker port $N 3306/tcp | head -1 | sed 's/.*://')
cd "$P/account-manager/engine" && MMID_DSN="mysql:host=127.0.0.1;port=$PORT;dbname=mmid;charset=utf8mb4" MMID_USER=root MMID_PASS=q$$pw bash tests/all.sh 2>&1
