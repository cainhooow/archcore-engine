#!/bin/bash
# Qualificação funcional do candidato empacotado. Para publicar use tests/release.sh (G3 em paralelo + assinatura).
# Build once: the candidate is the tree whose runtime the G3 gate qualified (package.py/preflight verify the fingerprint).
# As suítes rodam na fila de tests/scheduler.py; situação em tests/qstatus.sh.
set -u
cd "$(dirname "$0")/.."
E=$(cd ../.codex-work/cro-claude/archpanel2 && pwd); L=$E/lab/lab.sh
export AP2_PKG=1
[ -n "${G3_GATE:-}" ] || { echo "G3_GATE required: path to the gate.json of the G3 (qa.sh g3 <label>); without it no package"; exit 2; }
RERUN=${RERUN:-}
SKIP_DEST=${RERUN:+1}${AP2_RELEASE_LABEL:+1} bash tests/preflight.sh "$G3_GATE" || exit 2
# GC safety: shared lock for the whole run (retention_gc.py --apply aborts while held).
exec 9>"$(cd ../.codex-work/tools && pwd)/.qualification.lock"; flock -s -w 60 9 || { echo "qualification lock busy (GC running?)"; exit 4; }
VER=$(sed -n 's/^ \* Version: //p' archgti-panel2.php | head -1); OUT=$E/release/${AP2_RELEASE_LABEL:-$VER}; export AP2_RELEASE_DIR=$OUT # AP2_RELEASE_LABEL: revisão do mesmo número de versão num diretório novo (o selado nunca é reescrito)
[ -z "${AP2_RELEASE_LABEL:-}" ] || [ ! -e "$OUT" ] || [ -n "${RERUN:-}" ] || { echo "release label dir already exists: $OUT"; exit 2; }
T0=$(date +%s)
if [ -z "$RERUN" ]; then rm -rf "$E/tests"; fi; mkdir -p "$E/tests" "$E/release"
# Static work + unit tests in the background of the labs (no lab needed).
if [ -z "$RERUN" ]; then ( find src archgti-panel2.php -name '*.php' -exec php -l {} \; > "$E/tests/php-lint.log" 2>&1; echo "lint: $(grep -vc 'No syntax' "$E/tests/php-lint.log") error(s)"
  (cd web && npm test 2>&1 | tee "$E/tests/vitest.log" | tail -3) ) & fi
# Package once from the qualified tree (refuses overwrite / runtime mismatch).
if [ -z "$RERUN" ]; then python3 tests/package.py --visual-gate "$G3_GATE" --out "$OUT" || { echo "package refused"; exit 2; }; else [ -f "$OUT/SHA256SUMS" ] && (cd "$OUT" && sha256sum -c SHA256SUMS >/dev/null) || { echo "RERUN needs the existing verified package in $OUT"; exit 2; }; fi
[ -z "$RERUN" ] && cp "$E/conversion-engine-business.patch" "$OUT/" && (cd "$OUT" && sha256sum conversion-engine-business.patch >> SHA256SUMS)
wait
# Fila por custo, um laboratório por suíte (tests/scheduler.py). RERUN=1 reaproveita só o que tem impressão digital idêntica.
fail=0; python3 tests/scheduler.py run ${RERUN:+--reuse} --max ${QUALIFY_SLOTS:-4} || fail=1
cat "$E"/tests/storage-*.json 2>/dev/null | tr -d '\n' | sed 's/}{/,/g' > "$E/tests/storage.json"; echo >> "$E/tests/storage.json"
python3 tests/matrix.py || fail=1   # também em RERUN: resultado parcial nunca vira aprovação
(cd "$OUT" && sha256sum -c SHA256SUMS 2>&1 | tail -3) || fail=1
echo "qualification finished in $(( $(date +%s) - T0 ))s, fail=$fail"; exit $fail
