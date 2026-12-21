#!/bin/bash
# Round 9 regression: a Core without the challenge service must never leave the Google start open.
# Lab only (LAB=mm-r9). Deactivates the Core, expects GET and POST start to be refused, then restores the active plugin list.
set -u; LAB=${LAB:-mm-r9}; URL=${LAB_URL:?LAB_URL=http://<lab ip>}
php_in() { docker exec -u www-data "${LAB}-web" php -r "define('WP_USE_THEMES',false);require '/var/www/html/wp-load.php';$1"; }
saved=$(php_in 'echo json_encode(get_option("active_plugins"));')
restore() { php_in "update_option('active_plugins', json_decode('$saved', true));" >/dev/null; }
trap restore EXIT
php_in '$a=array_values(array_filter(get_option("active_plugins"),fn($p)=>strpos($p,"archgti-mundom-core/")!==0));update_option("active_plugins",$a);' >/dev/null
n=0; fail=0
ck() { n=$((n+1)); if [ "$2" = ok ]; then echo "ok   $1"; else fail=$((fail+1)); echo "FAIL $1 $3"; fi; }
loc=$(curl -s -o /dev/null -D - "$URL/?mm-google=start&purpose=login" | tr -d '\r'); echo "$loc" | grep -qi '^location:.*accounts.google.com' && ck 'GET on an old Core does not reach Google' bad "$loc" || ck 'GET on an old Core does not reach Google' ok
loc=$(curl -s -o /dev/null -D - -X POST -H "Origin: $URL" -d 'purpose=login' "$URL/?mm-google=start" | tr -d '\r'); echo "$loc" | grep -qi '^location:.*accounts.google.com' && ck 'POST on an old Core does not reach Google' bad "$loc" || ck 'POST on an old Core does not reach Google' ok
echo "$n verificações, $fail falhas"; [ $fail = 0 ]
