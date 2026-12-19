#!/bin/bash
# OpenLiteSpeed + MariaDB + WordPress + LiteSpeed Cache 7.9.4 isolated lab (MUNDO-234). Pinned images; no host changes.
# usage: LAB_NAME=mm-ols bash ols-lab.sh up|down|wp <args>|curl <path>
set -u
N=${LAB_NAME:-mm-ols}; CPUS=${LAB_CPUS:-}; HERE=$(cd "$(dirname "$0")" && pwd)
PLUG=${LS_ZIP:-$HERE/litespeed-cache.7.9.4.zip}; PLUG_SHA=${LS_SHA:-}
DB=mariadb:11.4
# LAB_PROFILE=ols83 (default, cache lab: OpenLiteSpeed+LiteSpeed Cache, PHP 8.3) | prod85 (vendor/compat lab: PHP 8.5.14 + Apache, same PHP patch as production; no page cache)
PROFILE=${LAB_PROFILE:-ols83}
if [ "$PROFILE" = prod85 ]; then IMG=wordpress:php8.5-apache; ROOT=/var/www/html; WPU=www-data; else IMG=litespeedtech/openlitespeed:1.8.3-lsphp83; ROOT=/var/www/vhosts/localhost/html; WPU=nobody; fi
wp() { docker exec -u $WPU -w $ROOT $N-web php -d memory_limit=512M /tmp/wp-cli.phar --path=$ROOT "$@"; }
up_prod85() {
 for i in $(seq 60); do docker exec $N-db mariadb -plab -e 'select 1' >/dev/null 2>&1 && break; sleep 2; done
 docker cp "${WPCLI_PHAR:?WPCLI_PHAR (offline wp-cli.phar) required}" $N-web:/tmp/wp-cli.phar
 docker exec $N-web sh -c 'cp -n /usr/src/wordpress/wp-config-docker.php /var/www/html/ 2>/dev/null; chown -R www-data:www-data /var/www/html; a2enmod rewrite >/dev/null; apachectl graceful' >/dev/null 2>&1
 wp config create --dbname=wp --dbuser=root --dbpass=lab --dbhost=$N-db --skip-check --force >/dev/null
 wp core install --url=http://127.0.0.1:$PORT --title=lab --admin_user=admin --admin_password=lab-admin-pass --admin_email=a@example.test --skip-email >/dev/null
 wp option update permalink_structure '/%postname%/' >/dev/null; wp rewrite flush --hard >/dev/null 2>&1
 echo "profile prod85 php $(docker exec $N-web php -r 'echo PHP_VERSION;') wp $(wp core version) port $PORT"
}
case "${1:-}" in
up)
 docker network create $N >/dev/null 2>&1
 docker run -d --name $N-db --network $N ${CPUS:+--cpuset-cpus $CPUS} -e MARIADB_ROOT_PASSWORD=lab -e MARIADB_DATABASE=wp $DB >/dev/null
 docker run -d --name $N-web --network $N ${CPUS:+--cpuset-cpus $CPUS} -p 127.0.0.1:0:80 $IMG >/dev/null
 PORT=$(docker port $N-web 80/tcp | head -1 | sed 's/.*://'); echo "PORT=$PORT" > /tmp/$N.env
 if [ "$PROFILE" = prod85 ]; then up_prod85; exit $?; fi
 for i in $(seq 60); do docker exec $N-db mariadb -plab -e 'select 1' >/dev/null 2>&1 && break; sleep 2; done
 docker cp "${WPCLI_PHAR:?WPCLI_PHAR (offline wp-cli.phar) required}" $N-web:/tmp/wp-cli.phar
 docker exec $N-web sh -c 'cd /var/www/vhosts/localhost/html && rm -rf * && chown -R nobody:nogroup /var/www/vhosts/localhost'
 C=$(docker create wordpress:php8.3-apache); docker cp $C:/usr/src/wordpress/. - 2>/dev/null | docker cp - $N-web:/var/www/vhosts/localhost/html/ ; docker rm $C >/dev/null; docker exec $N-web chown -R nobody:nogroup /var/www/vhosts/localhost/html
 wp config create --dbname=wp --dbuser=root --dbpass=lab --dbhost=$N-db --skip-check >/dev/null
 wp core install --url=http://127.0.0.1:$PORT --title=lab --admin_user=admin --admin_password=lab-admin-pass --admin_email=a@example.test --skip-email >/dev/null
 docker cp "$PLUG" $N-web:/tmp/ls.zip; wp plugin install /tmp/ls.zip --force >/dev/null
 wp plugin activate litespeed-cache >/dev/null 2>&1
 wp option update permalink_structure '/%postname%/' >/dev/null; wp litespeed-option set cache true >/dev/null 2>&1
 # cache module on the OLS virtual host
 docker exec $N-web sh -c 'grep -q "^module cache" /usr/local/lsws/conf/httpd_config.conf && echo has-module'
 echo up port $PORT;;
down) docker rm -f $N-web $N-db >/dev/null 2>&1; docker network rm $N >/dev/null 2>&1; rm -f /tmp/$N.env; echo down;;
wp) shift; wp "$@";;
curl) shift; . /tmp/$N.env; curl -s -m 20 -D - "http://127.0.0.1:$PORT$1" "${@:2}";;
*) echo "usage: up|down|wp|curl"; exit 1;;
esac
