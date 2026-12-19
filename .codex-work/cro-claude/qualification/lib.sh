# Biblioteca dos estágios canônicos. Tudo é derivado de QUALIFY_ROOT (raiz do candidato) e QUALIFY_NS (namespace da execução): nenhum nome de laboratório ou caminho fixo.
set -u
: "${QUALIFY_ROOT:?}" "${QUALIFY_NS:?}"
P=$QUALIFY_ROOT/plugins; Q=$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd); LAB=$P/.codex-work/cro-claude/archpanel2/lab/lab.sh
export LAB_OWNER=${LAB_OWNER:-qualify-$QUALIFY_NS}
# raiz comum de montagem (candidato + destinos dos links simbólicos), usada pelo WebKit no contêiner
mount_root() { python3 - "$P" <<'PY'
import os,sys
r=sys.argv[1];t={os.path.realpath(r)}
for n in os.listdir(r):
    p=os.path.join(r,n)
    if os.path.islink(p): t.add(os.path.realpath(p))
print(os.path.commonpath(sorted(t)))
PY
}
export QA_MOUNT_ROOT=$(mount_root)
lab_up() { export LAB_NAME=$QUALIFY_NS-$1 LAB_ENV_FILE=/tmp/$QUALIFY_NS-$1.env; shift; bash "$LAB" up >/dev/null 2>&1; }
lab_down() { LAB_NAME=$QUALIFY_NS-$1 LAB_OWNER=$LAB_OWNER bash "$LAB" down >/dev/null 2>&1; }
wpcli() { docker exec -u www-data "$LAB_NAME-web" php /tmp/wp-cli.phar "$@"; }
# Resolve um plugin: primeiro a árvore do candidato, depois o diretório plugins/ de qualquer ancestral (fontes de terceiros do repositório). Imprime o caminho real ou nada.
resolve_plugin() { local d=$P; while [ "$d" != / ]; do [ -d "$d/$1" ] && { (cd "$d/$1" && pwd -P); return; }; d=$(dirname "$d"); done; }
