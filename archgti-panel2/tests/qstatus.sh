#!/bin/bash
# Active liveness view of a running qualification: per group stage, last progress age, process/lab liveness.
E=$(cd "$(dirname "$0")/../../.codex-work/cro-claude/archpanel2" && pwd); now=$(date +%s)
for f in "$E"/tests/state/*.state; do [ -f "$f" ] || continue; g=$(basename "$f" .state); read ts rest < <(tail -1 "$f")
  start=$(head -1 "$f" | cut -d' ' -f1); age=$((now-ts)); st=ALIVE
  case "$rest" in END*) st=ENDED;; FAIL*) st=FAILED;; esac
  labs=$(docker ps --format '{{.Names}}' | grep -c "mm-ap2q-.*-$g-web$")
  [ "$st" = ALIVE ] && [ "$labs" = 0 ] && [ $age -gt 120 ] && st="DEAD?(no lab, ${age}s idle)"
  [ "$st" = ALIVE ] && [ $age -gt 700 ] && st="STALLED(${age}s)"
  echo "group $g: $st | elapsed $((now-start))s | last: $rest (${age}s ago)"; done
