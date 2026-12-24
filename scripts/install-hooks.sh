#!/usr/bin/env bash
#
# Activa los hooks de .githooks en este clon. Lo llama setup.sh; en un clon que
# ya existía se corre a mano.
#
# Si la máquina ya tiene sus hooks en core.hooksPath, ese valor se respeta: uno
# local lo taparía y dejaría de correr lo que mira el usuario en todos sus repos.
set -euo pipefail
cd "$(dirname "${BASH_SOURCE[0]}")/.."

# Descargado sin git, o dentro de otro repo: no hay config propia que tocar.
if [[ "$(git rev-parse --show-toplevel 2>/dev/null)" != "$(pwd -P)" ]]; then
    echo 'esta carpeta no es la raíz de un repo de git: sin hooks'
    exit 0
fi

current=$(git config --get core.hooksPath || true)

if [[ -z "$current" || "$current" == .githooks ]]; then
    git config core.hooksPath .githooks
    echo 'hooks activos: .githooks'
    exit 0
fi

# Permiso para los hooks de máquina que encadenan al del repo.
git config hooks.chainLocal true
echo "core.hooksPath ya apunta a $current y se respeta."
echo 'Los hooks del proyecto corren si los de ahí llaman a .githooks/<nombre>.'
