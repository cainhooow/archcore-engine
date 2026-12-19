#!/bin/bash
# Roda os cenários de MM_IDENTITY_KEY em processos separados (PHP do PATH ou PHP=docker...).
set -e; D=$(cd "$(dirname "$0")" && pwd); export MMKEY_STATE=$(mktemp); PHP=${PHP:-php}
for s in seal nokey wrongkey samekey fresh-nokey; do $PHP "$D/key-contract.php" $s; done; rm -f "$MMKEY_STATE"; echo "key-contract: 8 checks passed"
