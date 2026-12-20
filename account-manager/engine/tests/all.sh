#!/bin/bash
# Suíte completa do motor. Com MMID_DSN/MMID_PASS usa MariaDB real; sem eles, SQLite. Uso: bash tests/all.sh
set -e; cd "$(dirname "$0")/.."
for t in run security factors webauthn lifecycle; do php -d zend.assertions=1 tests/$t.php; done
if [ -n "${MMID_DSN:-}" ]; then php tests/mariadb.php; else echo "AVISO: MariaDB real NÃO executado (defina MMID_DSN); esta rodada não vale como evidência de concorrência"; fi
