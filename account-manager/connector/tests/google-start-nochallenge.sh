#!/bin/bash
# Round 9 review (Codex #133/#135): with the merchant's challenge switched OFF the start must still be a same-origin POST, never a link.
# Lab only (LAB=mm-r9, LAB_URL=http://<lab ip>). Switches the Turnstile areas off, runs the checks, restores the option.
set -u; LAB=${LAB:-mm-r9}; URL=${LAB_URL:?LAB_URL=http://<lab ip>}
php_in() { docker exec -u www-data "${LAB}-web" php -r "define('WP_USE_THEMES',false);require '/var/www/html/wp-load.php';$1"; }
saved=$(php_in 'echo json_encode(get_option("mundom_turnstile"));')
restore() { php_in "update_option('mundom_turnstile', json_decode('$saved', true));" >/dev/null; }
trap restore EXIT
php_in 'update_option("mundom_turnstile", ["login"=>false,"register"=>false,"checkout"=>false,"reset"=>false,"newsletter"=>false,"lead"=>false,"google"=>false]);' >/dev/null
n=0; fail=0
ck() { n=$((n+1)); if [ "$2" = ok ]; then echo "ok   $1"; else fail=$((fail+1)); echo "FAIL $1 $3"; fi; }
head_of() { tr -d '\r'; }
toGoogle() { grep -qi '^location:.*accounts.google.com'; }
challenge() { grep -qi '^location:.*mm-g=challenge'; }
h=$(curl -s -o /dev/null -D - "$URL/?mm-google=start&purpose=login" | head_of); echo "$h" | challenge && ck 'GET with protection off is refused' ok || ck 'GET with protection off is refused' bad "$h"
h=$(curl -s -o /dev/null -D - -X POST -d 'purpose=login' "$URL/?mm-google=start" | head_of); echo "$h" | toGoogle && ck 'POST without Origin/Referer does not reach Google' bad "$h" || ck 'POST without Origin/Referer does not reach Google' ok
h=$(curl -s -o /dev/null -D - -X POST -H "Origin: $URL:8080" -d 'purpose=login' "$URL/?mm-google=start" | head_of); echo "$h" | toGoogle && ck 'same host, other port is refused' bad "$h" || ck 'same host, other port is refused' ok
h=$(curl -s -o /dev/null -D - -X POST -H "Origin: https://${URL#http://}" -d 'purpose=login' "$URL/?mm-google=start" | head_of); echo "$h" | toGoogle && ck 'same host, other scheme is refused' bad "$h" || ck 'same host, other scheme is refused' ok
h=$(curl -s -o /dev/null -D - -X POST -H "Origin: $URL" -d 'purpose=login' "$URL/?mm-google=start" | head_of); echo "$h" | toGoogle && ck 'same-origin POST starts OAuth' ok || ck 'same-origin POST starts OAuth' bad "$h"
p=$(curl -s "$URL/my-account/"); echo "$p" | grep -q 'mm-google=start&' && ck 'page has no GET link to the start' bad || ck 'page has no GET link to the start' ok
echo "$p" | grep -q 'data-mm-post=' && ck 'page offers the POST button' ok || ck 'page offers the POST button' bad
echo "$n verificações, $fail falhas"; [ $fail = 0 ]
