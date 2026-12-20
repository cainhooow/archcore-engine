#!/bin/bash
# Full qualification of the packaged candidate, parallelised in isolated labs (one unique, owner-tracked lab per group).
# Build once: the candidate is the tree whose runtime the G3 gate qualified (package.py/preflight verify the fingerprint).
# Perf is timing-sensitive and runs alone after the parallel groups. Per-group state: $E/tests/state/<group>.state
set -u
cd "$(dirname "$0")/.."
E=$(cd ../.codex-work/cro-claude/archpanel2 && pwd); L=$E/lab/lab.sh
export AP2_PKG=1
[ -n "${G3_GATE:-}" ] || { echo "G3_GATE required: path to the gate.json of the G3 (qa.sh g3 <label>); without it no package"; exit 2; }
RERUN=${RERUN:-}; ONLY_GROUPS=${ONLY_GROUPS:-a b c d e}
SKIP_DEST=${RERUN:+1}${AP2_RELEASE_LABEL:+1} bash tests/preflight.sh "$G3_GATE" || exit 2
# GC safety: shared lock for the whole run (retention_gc.py --apply aborts while held).
exec 9>"$(cd ../.codex-work/tools && pwd)/.qualification.lock"; flock -s -w 60 9 || { echo "qualification lock busy (GC running?)"; exit 4; }
VER=$(sed -n 's/^ \* Version: //p' archgti-panel2.php | head -1); OUT=$E/release/${AP2_RELEASE_LABEL:-$VER}; export AP2_RELEASE_DIR=$OUT # AP2_RELEASE_LABEL: revisão do mesmo número de versão num diretório novo (o selado nunca é reescrito)
[ -z "${AP2_RELEASE_LABEL:-}" ] || [ ! -e "$OUT" ] || [ -n "${RERUN:-}" ] || { echo "release label dir already exists: $OUT"; exit 2; }
RUN="q$$-$(date +%s)"; export LAB_OWNER="qualify-$RUN"; T0=$(date +%s)
if [ -z "$RERUN" ]; then rm -rf "$E/tests"; fi; mkdir -p "$E/tests/state" "$E/release"; [ -n "$RERUN" ] && rm -f "$E"/tests/state/{a,b,c,d,e,p}.state
groups=(a b c d e)
cleanup() { for g in "${groups[@]}" p; do LAB_NAME=mm-ap2q-$RUN-$g $L down >/dev/null 2>&1; done; }
trap cleanup EXIT
stage() { echo "$(date +%s) $*" >> "$E/tests/state/$G.state"; }
mode() { docker exec "$LAB_NAME-web" php -r 'require "/var/www/html/wp-load.php"; echo \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled()?"HPOS":"CPT";' 2>/dev/null; }
fresh() { $L down >/dev/null 2>&1; LAB_ORDERS=${1:-hpos} $L up >/dev/null 2>&1 || { stage "FAIL lab-up"; return 1; }; }
phplog() { docker exec "$LAB_NAME-web" sh -c 'grep -E "PHP (Fatal|Warning|Notice|Deprecated)" wp-content/debug.log 2>/dev/null' | sed 's/^\[[^]]*\] //' | sort | uniq -c > "$E/tests/php-$1.log"; }
# run <stage-name> <orders> <command...>: fresh lab, run with a stage timeout, record rc.
run() { local name=$1 orders=$2; shift 2; stage "start $name"; fresh "$orders" || return 1; "$@"; local rc=$?; stage "done $name rc=$rc"; return $rc; }
group() { # group <id> : executes the suites of that group sequentially (each in a fresh lab)
  G=$1; export LAB_NAME=mm-ap2q-$RUN-$G LAB_ENV_FILE=/tmp/mm-ap2q-$RUN-$G.env; local rc=0
  case $G in
    a) run api-hpos hpos bash -c 'HPOS=$(mode); node tests/api.mjs && node tests/routing.mjs; phplog api; echo "{\"hpos\":\"$HPOS\"}" > "$E/tests/storage-hpos.json"' || rc=1
       run browser-hpos hpos bash -c 'timeout 590 node tests/browser.mjs; r=$?; phplog browser; exit $r' || rc=1 ;;
    b) run api-cpt cpt bash -c 'CPT=$(mode); AP2_MODE=cpt node tests/api.mjs; r=$?; echo "{\"cpt\":\"$CPT\"}" > "$E/tests/storage-cpt.json"; exit $r' || rc=1
       run browser-cpt cpt bash -c 'AP2_MODE=cpt timeout 560 node tests/browser.mjs' || rc=1 ;;
    c) run updates hpos bash -c 'timeout 590 node tests/updates.mjs' || rc=1
       run compat hpos bash -c 'timeout 300 node tests/compat.mjs' || rc=1
       run native hpos bash -c 'LAB_PASS=$(grep LAB_PASS "$LAB_ENV_FILE" | cut -d= -f2) node tests/native.mjs && node tests/native-browser.mjs; r=$?; phplog native; exit $r' || rc=1 ;;
    d) run studio hpos bash -c 'tests/lab-plugins.sh && timeout 590 node tests/studio.mjs; r=$?; node tests/baseui.mjs || r=1; exit $r' || rc=1
       run studio-suites hpos bash -c 'r=0; for t in studio-pro studio-parity studio-library studio-zoom studio-viewports native-header-footer; do timeout 280 node tests/$t.cjs || r=1; done; exit $r' || rc=1 ;;
    e) run screens hpos bash -c 'timeout 590 node tests/screens.mjs' || rc=1
       run notify-stock hpos bash -c 'node tests/notify-delivery.mjs && docker cp tests/shared-stock.php "$LAB_NAME-web:/tmp/s.php" && docker exec -u www-data "$LAB_NAME-web" php /tmp/s.php && docker cp tests/search-attribution.php "$LAB_NAME-web:/tmp/a.php" && docker exec -u www-data "$LAB_NAME-web" php /tmp/a.php | tee /tmp/$LAB_NAME-search.log && grep -q "^tudo ok" /tmp/$LAB_NAME-search.log && docker cp tests/notify-prefs.php "$LAB_NAME-web:/tmp/np.php" && docker exec -u www-data "$LAB_NAME-web" php /tmp/np.php' || rc=1
       run lifecycle hpos node tests/pickup-lifecycle.mjs || rc=1
       run lifecycle-cpt cpt node tests/pickup-lifecycle.mjs || rc=1
       run risk hpos bash -c 'node tests/pickup-upgrade.mjs && docker cp tests/risk.php "$LAB_NAME-web:/tmp/risk.php" && docker exec -u www-data "$LAB_NAME-web" php /tmp/risk.php' || rc=1
       run notify-upgrade hpos bash -c 'docker cp tests/notify-upgrade.php "$LAB_NAME-web:/tmp/nu.php" && docker exec -u www-data "$LAB_NAME-web" php /tmp/nu.php | grep "^tudo ok"' || rc=1
       run blocks hpos bash -c 'docker cp tests/block-content.php "$LAB_NAME-web:/tmp/b.php" && docker exec -u www-data "$LAB_NAME-web" php /tmp/b.php | grep "^tudo ok"' || rc=1
       run protected hpos bash -c 'docker cp tests/content-protected.php "$LAB_NAME-web:/tmp/cp.php" && docker exec -u www-data "$LAB_NAME-web" php /tmp/cp.php | grep "^tudo ok"' || rc=1
       run returns hpos bash -c 'node tests/returns.mjs' || rc=1
       run panel-ui hpos bash -c 'tests/lab-plugins.sh >/dev/null 2>&1; docker exec "$LAB_NAME-web" sh -c "echo memory_limit=512M > /usr/local/etc/php/conf.d/zz-mem.ini; apache2ctl graceful" >/dev/null 2>&1; r=0; for t in revisions workspaces mobile-flows; do timeout 280 node tests/$t.cjs || r=1; done; node tests/store-options.mjs || r=1; node tests/vitrine.mjs || r=1; docker exec -i -u www-data "$LAB_NAME-web" php -d memory_limit=512M < tests/help.php || r=1; docker cp tests/revision-integrity.php "$LAB_NAME-web:/tmp/ri.php" && docker exec -u www-data "$LAB_NAME-web" php /tmp/ri.php | grep "^tudo ok" || r=1; docker cp tests/look-insights.php "$LAB_NAME-web:/tmp/li.php" && docker exec -u www-data "$LAB_NAME-web" php -d memory_limit=512M /tmp/li.php | grep "^tudo ok" || r=1; docker exec "$LAB_NAME-web" mkdir -p /var/www/html/wp-content/mu-plugins && docker cp tests/cron-registry-type.php "$LAB_NAME-web:/var/www/html/wp-content/mu-plugins/zz-qa-type.php" && docker cp tests/cron-registry.php "$LAB_NAME-web:/tmp/cr.php" && sleep 3 && docker exec -u www-data "$LAB_NAME-web" php -d memory_limit=512M /tmp/cr.php cron | grep "^tudo ok" || r=1; docker exec "$LAB_NAME-web" rm -f /var/www/html/wp-content/mu-plugins/zz-qa-type.php; docker cp tests/returns-window.php "$LAB_NAME-web:/tmp/rw.php" && docker exec -u www-data "$LAB_NAME-web" php /tmp/rw.php | grep "^tudo ok" || r=1; exit $r' || rc=1
       run rollback hpos bash -c 'node tests/rollback.mjs' || rc=1 ;;
  esac
  stage "END rc=$rc"; return $rc
}
export -f mode fresh phplog run stage group; export E L RUN OUT
# Static work + unit tests in the background of the labs (no lab needed).
if [ -z "$RERUN" ]; then ( find src archgti-panel2.php -name '*.php' -exec php -l {} \; > "$E/tests/php-lint.log" 2>&1; echo "lint: $(grep -vc 'No syntax' "$E/tests/php-lint.log") error(s)"
  (cd web && npm test 2>&1 | tee "$E/tests/vitest.log" | tail -3) ) & fi
# Package once from the qualified tree (refuses overwrite / runtime mismatch).
if [ -z "$RERUN" ]; then python3 tests/package.py --visual-gate "$G3_GATE" --out "$OUT" || { echo "package refused"; exit 2; }; else [ -f "$OUT/SHA256SUMS" ] && (cd "$OUT" && sha256sum -c SHA256SUMS >/dev/null) || { echo "RERUN needs the existing verified package in $OUT"; exit 2; }; fi
[ -z "$RERUN" ] && cp "$E/conversion-engine-business.patch" "$OUT/" && (cd "$OUT" && sha256sum conversion-engine-business.patch >> SHA256SUMS)
# Bounded concurrency: 3 labs at once (8 cores / ~10 GB free); groups started in descending expected duration.
pids=(); declare -A gp
for g in $ONLY_GROUPS; do
  while [ "$(jobs -rp | wc -l)" -ge 4 ]; do sleep 2; done   # 3 labs + the static/unit job
  group $g > "$E/tests/group-$g.log" 2>&1 & gp[$!]=$g
done
fail=0; for pid in "${!gp[@]}"; do wait "$pid" || { echo "GROUP ${gp[$pid]} FAILED (see $E/tests/group-${gp[$pid]}.log)"; fail=1; }; done
wait
# Timing-sensitive perf runs alone.
G=p; export LAB_NAME=mm-ap2q-$RUN-p LAB_ENV_FILE=/tmp/mm-ap2q-$RUN-p.env
[ -z "$RERUN" ] && { run perf hpos node tests/perf.mjs || fail=1; }
cat "$E"/tests/storage-*.json 2>/dev/null | tr -d '\n' | sed 's/}{/,/g' > "$E/tests/storage.json"; echo >> "$E/tests/storage.json"
python3 tests/matrix.py || fail=1   # também em RERUN: resultado parcial nunca vira aprovação
(cd "$OUT" && sha256sum -c SHA256SUMS 2>&1 | tail -3) || fail=1
echo "qualification finished in $(( $(date +%s) - T0 ))s, fail=$fail"; exit $fail
