#!/bin/bash
# Run vendor-lab.py on a lab profile. prod85 = PHP 8.5.14 + WP 7.2 + Apache (production PHP patch); the OLS script paths/user are rewritten for it.
# usage: LAB_NAME=… LAB_PROFILE=prod85 ZIPS=… OUT=… [CORE_TREE=…] bash vendor-lab-run.sh
set -eu; D=$(cd "$(dirname "$0")" && pwd); T=$(mktemp -d); S=$D/vendor-lab.py
if [ "${LAB_PROFILE:-ols83}" = prod85 ]; then
 sed -e 's#/var/www/vhosts/localhost/html#/var/www/html#g' -e "s#'nobody'#'www-data'#g" -e 's#nobody:nogroup#www-data:www-data#g' -e 's#/usr/local/lsws/lsphp83/bin/php#php#g' "$S" > $T/v.py; S=$T/v.py
fi
python3 "$S"; rm -rf "$T"
