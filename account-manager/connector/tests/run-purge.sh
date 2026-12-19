#!/bin/bash
# Exclusão durável em MariaDB real nos dois armazenamentos de pedidos. Uso: run-purge.sh [lab-script-dir]. Labs próprios (mm-pg<orders>), removidos ao final.
set -u; D=$(cd "$(dirname "$0")" && pwd); W=$(cd "$D/../../.." && pwd); L=${AP2_LAB_SH:-$W/.codex-work/cro-claude/archpanel2/lab/lab.sh}; rc=0
for ord in hpos cpt; do
  export LAB_NAME=${QUALIFY_NS:-mmpg}-pg$ord LAB_OWNER=${QUALIFY_NS:-mmpg}-own LAB_ENV_FILE=/tmp/${QUALIFY_NS:-mmpg}-pg$ord.env LAB_ORDERS=$ord AP2_EXTRA_PLUGINS="modal-api account-manager"
  bash "$L" up >/dev/null 2>&1 || { echo "lab $ord não subiu"; rc=1; continue; }
  C=${QUALIFY_NS:-mmpg}-pg$ord-web; docker cp "$D/lab-purge.php" $C:/tmp/purge.php; docker exec $C sh -c 'echo memory_limit=512M > /usr/local/etc/php/conf.d/zz-mem.ini; chmod 644 /tmp/purge.php'
  docker exec -u www-data $C php -r 'define("WP_USE_THEMES",false);require "/var/www/html/wp-load.php";require_once ABSPATH."wp-admin/includes/plugin.php";foreach(["modal-api/plugin.php","account-manager/custom-account-shortcodes.php"] as $p)activate_plugin($p);' >/dev/null 2>&1
  echo "== $ord"; docker exec -u www-data -e EXPECT_STORAGE=$ord $C php /tmp/purge.php 2>&1 | tail -40; r=${PIPESTATUS[0]}; [ "$r" = 0 ] || rc=1
  bash "$L" down >/dev/null 2>&1
done; exit $rc
