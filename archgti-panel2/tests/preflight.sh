#!/bin/bash
# Fail-fast preflight (target: seconds). Usage: preflight.sh [candidate-gate.json]. Exit non-zero with the first failing reason.
cd "$(dirname "$0")/.." || exit 1
P=$(pwd); W=$(cd .. && pwd); E=$W/.codex-work/cro-claude/archpanel2; fail() { echo "PREFLIGHT FAIL: $*" >&2; exit 2; }
ver=$(sed -n 's/^ \* Version: //p' archgti-panel2.php | head -1); [ -n "$ver" ] || fail "no plugin version"
grep -q "ARCHPANEL2_VERSION', '$ver'" archgti-panel2.php || fail "version header and ARCHPANEL2_VERSION differ"
[ -n "${SKIP_DEST:-}" ] || [ ! -e "$E/release/$ver" ] || [ -z "$(ls -A "$E/release/$ver")" ] || fail "release destination $E/release/$ver already exists (immutable); bump the version"
[ -n "${G3_GATE:-${1:-}}" ] || fail "G3_GATE (gate.json) is required"
G=${G3_GATE:-$1}; [ -f "$G" ] || fail "gate file not found: $G"
rt=$(node -e 'require("fs");' && python3 - "$W" <<'PY'
import sys; sys.path.insert(0, sys.argv[1] + '/.codex-work/cro-claude/deploy')
from release_gate import tree_runtime; print(tree_runtime(sys.argv[1] + '/archgti-panel2'))
PY
) || fail "cannot compute runtime fingerprint"
want=$(python3 -c "import json,sys;print(json.load(open(sys.argv[1]))['runtime_sha256'])" "$G") || fail "unreadable gate"
[ "$rt" = "$want" ] || fail "runtime fingerprint $rt differs from gate $want (tree changed after G3)"
command -v docker >/dev/null && docker info >/dev/null 2>&1 || fail "docker unavailable"
docker image inspect mariadb:11.4 wordpress:php8.3-apache >/dev/null 2>&1 || fail "lab images missing locally (pull needed)"
[ -n "${LAB_NAME:-}" ] && { docker inspect "$LAB_NAME-web" >/dev/null 2>&1 && fail "lab name in use: $LAB_NAME"; }
LK=$W/.codex-work/tools/.qualification.lock; exec 7>"$LK"; flock -n -s 7 || fail "qualification lock held exclusively (GC running?)"
av=$(df -Pk "$W" | awk 'NR==2{print int($4/1048576)}'); [ "$av" -ge 20 ] || fail "disk free ${av}GB < 20GB"
mem=$(awk '/MemAvailable/{print int($2/1048576)}' /proc/meminfo); [ "$mem" -ge 4 ] || fail "available memory ${mem}GB < 4GB"
[ -f "$E/lab/seed-studio.php" ] || fail "Studio layout seed missing"
(cd web && node -e 'require("@playwright/test")' 2>/dev/null || node -e 'require("playwright")' 2>/dev/null) || fail "playwright not resolvable from web/"
echo "preflight OK ($ver, runtime ${rt:0:12}, disk ${av}GB, mem ${mem}GB)"
