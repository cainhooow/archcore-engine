#!/bin/bash
# Do código congelado ao pacote assinado do ArchPanel, num comando (MUNDO-190). Não publica: o deploy continua em archdeploy.py.
#   tests/release.sh <rótulo> --prev <release-anterior> --core-version <Core em produção> [--serial]
# G3 e suítes funcionais rodam ao mesmo tempo (admissão por memória); desempenho roda sozinho depois. A assinatura
# (build.py) exige G3, desempenho e matriz do MESMO runtime: qualquer falta reprova.
set -u
cd "$(dirname "$0")/.." || exit 1
usage() { echo "uso: tests/release.sh <rótulo> --prev <dir> --core-version <versão> [--serial]"; exit 2; }
label=${1:-}; [ -n "$label" ] || usage; shift; prev= core= serial= resume=
while [ $# -gt 0 ]; do case $1 in --prev) prev=$2; shift 2;; --core-version) core=$2; shift 2;; --serial) serial=1; shift;; --resume) resume=1; shift;; *) usage;; esac; done
[ -d "$prev" ] && [ -n "$core" ] || usage
prev=$(cd "$prev" && pwd)
P=$(cd .. && pwd); E=$P/.codex-work/cro-claude/archpanel2; V=$P/.codex-work/2026-12-06-archpanel-production/visual-qa
OUT=$P/.codex-work/releases/$label; PKG=$E/release/$label
[ ! -e "$OUT" ] || { echo "rótulo já usado (artefatos são imutáveis): $label"; exit 2; }
[ -n "$resume" ] || [ ! -e "$PKG" ] || { echo "rótulo já usado; para continuar use --resume"; exit 2; }
W=$(mktemp -d); T0=$(date +%s); step() { echo "[$(( $(date +%s) - T0 ))s] $*"; }
export LAB_OWNER="release-$$"; G3LAB=mm-g3-$$
cleanup() { LAB_NAME=$G3LAB LAB_ENV_FILE=$W/g3.env bash "$E/lab/lab.sh" down >/dev/null 2>&1; }
trap cleanup EXIT
runtime() { python3 -c "import sys;sys.path.insert(0,'$P/.codex-work/cro-claude/deploy');from release_gate import tree_runtime;print(tree_runtime('$P/archgti-panel2'))"; }
frozen=$(runtime) || exit 2
step "runtime congelado ${frozen:0:12}"
python3 -m unittest -q tests/test_scheduler.py >"$W/contract.log" 2>&1 || { cat "$W/contract.log"; exit 2; }
g3() {
  ( export LAB_NAME=$G3LAB LAB_ENV_FILE=$W/g3.env LAB_ORDERS=hpos
    bash "$E/lab/lab.sh" up >/dev/null 2>&1 || exit 90
    cd "$V" && sh qa.sh g3 "$label" ) >"$W/g3.log" 2>&1
  local rc=$?; step "G3 terminou (rc=$rc)"
  [ "$(grep -c '"pass":true' "$W/g3.log")" -ge 3 ] || return 1
}
suites() {
  python3 tests/package.py --defer-gate --out "$PKG" >"$W/package.log" 2>&1 || { cat "$W/package.log"; return 1; }
  cp "$E/conversion-engine-business.patch" "$PKG/" && (cd "$PKG" && sha256sum conversion-engine-business.patch >>SHA256SUMS)
  rm -rf "$E/tests"; mkdir -p "$E/tests"
  find src archgti-panel2.php -name '*.php' -exec php -l {} \; >"$E/tests/php-lint.log" 2>&1
  [ "$(grep -vc 'No syntax' "$E/tests/php-lint.log")" = 0 ] || { echo "erro de sintaxe PHP"; return 1; }
  (cd web && npm test >"$E/tests/vitest.log" 2>&1) || { echo "testes unitários falharam"; return 1; }
  # screens (navegador longo, limite de 590 s) não divide CPU com o G3: roda depois, sozinha, junto do desempenho
  local all; all=$(python3 -c "import sys;sys.path.insert(0,'tests');import scheduler as s;print(','.join(n for n in s.SUITES if n!='screens'))")
  AP2_PKG=1 AP2_RELEASE_DIR=$PKG python3 tests/scheduler.py run --only "$all" --max "${QUALIFY_SLOTS:-3}" >"$W/suites.log" 2>&1
  # o veredito parcial (sem desempenho) sempre tem pendência; aqui só importam falhas das suítes pedidas
  ! grep -q '^FAIL ' "$W/suites.log"
}
if [ -n "$resume" ]; then
  # retomada: só com o mesmo pacote e o mesmo G3 deste runtime; suítes aprovadas são reaproveitadas pela impressão digital
  python3 - "$PKG/manifest.json" "$V/$label-desktop/gate.json" "$frozen" <<'EOF' || { echo "retomada recusada: pacote ou G3 de outro código"; exit 1; }
import json, sys
m, g = json.load(open(sys.argv[1])), json.load(open(sys.argv[2]))
sys.exit(0 if m['runtime_sha256'] == g['runtime_sha256'] == sys.argv[3] and g['pass'] else 1)
EOF
  step "retomada"
else
  if [ -n "$serial" ]; then g3; r1=$?; suites; r2=$?; else g3 & a=$!; suites & b=$!; wait $a; r1=$?; wait $b; r2=$?; fi
  step "suítes rc=$r2, G3 rc=$r1"; grep -E '^(ok|FAIL)' "$W/suites.log" 2>/dev/null
  [ $r1 = 0 ] && [ $r2 = 0 ] || { echo "REPROVADO; registros em $W"; exit 1; }
  [ "$(runtime)" = "$frozen" ] || { echo "REPROVADO: o código mudou durante a qualificação"; exit 1; }
fi
cleanup
python3 tests/package.py --bind --visual-gate "$V/$label-desktop/gate.json" --out "$PKG" || exit 1
AP2_PKG=1 AP2_RELEASE_DIR=$PKG python3 tests/scheduler.py run --reuse --max 1 >"$W/final.log" 2>&1; rc=$?; grep -E "^(ok|FAIL|reuse|suites)" "$W/final.log" | grep -v ^reuse; echo "reaproveitadas: $(grep -c ^reuse "$W/final.log")"; [ $rc = 0 ] || exit 1
cat "$E"/tests/storage-*.json | tr -d '\n' | sed 's/}{/,/g' >"$E/tests/storage.json"
python3 tests/matrix.py || exit 1
step "desempenho e matriz aprovados"
python3 "$P/.codex-work/cro-claude/deploy/build.py" "$label" --prev "$prev" --out "$OUT" --core-version "$core" || exit 1
step "pacote assinado em $OUT; registros em $W"
