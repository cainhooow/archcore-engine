#!/bin/bash
# Remote quarantine of historical deploy entrypoints (MUNDO-190). Run by the operator on the production host (or via ssh).
# Default = inventory only. --apply removes execute/read permission from archdeploy*.py inside ~/mm-rc* / ~/ap2-rc* (files are KEPT as evidence),
# except the rollback directory named in --keep (default: the current production release dir). Never deletes anything.
set -u
KEEP=${KEEP:-mm-rc24-20261209}; APPLY=0; [ "${1:-}" = "--apply" ] && APPLY=1
cd ~ || exit 1
for d in mm-rc* ap2-rc*; do [ -d "$d" ] || continue
  for f in "$d"/archdeploy*.py "$d"/*/archdeploy*.py; do [ -f "$f" ] || continue
    if [ "$d" = "$KEEP" ]; then echo "KEEP (current rollback): $f ($(stat -c %a "$f"))"; continue; fi
    echo "$([ $APPLY = 1 ] && echo QUARANTINE || echo WOULD-QUARANTINE): $f ($(stat -c %a "$f"))"
    [ $APPLY = 1 ] && chmod 000 "$f" && echo "QUARANTINED-BY-OPERATOR $(date -u +%FT%TZ)" >> "$d/QUARANTINED.txt"
  done
done
