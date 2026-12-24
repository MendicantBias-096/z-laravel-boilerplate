#!/usr/bin/env bash
#
# Todas las verificaciones del proyecto. Lo llaman `make check`, los hooks de
# git y el CI: así lo que pasa en local pasa también allá.
#
#   scripts/check.sh                      todas
#   scripts/check.sh pint phpstan         solo esas
#   scripts/check.sh --files=a.php,b.php pint arch-lint
#   scripts/check.sh --list               sus nombres
#
# Donde hay DDEV corre dentro de él, también desde un worktree que viva dentro
# del proyecto; en el CI y con Herd, con el PHP de la máquina: si hay de los dos,
# DDEV gana cuando el proyecto está arriba. PHPUNIT_CONFIG elige otro phpunit.xml.
#
# Sale 1 si algo falla y 3 si no hay dónde correr.

set -uo pipefail
cd "$(dirname "${BASH_SOURCE[0]}")/.." || exit 2

STEPS=(arch-lint composer-audit pint phpstan arch-check tests bun-audit build generator)
CONFIG="${PHPUNIT_CONFIG:-phpunit.xml}"
FILES=''
WANTED=()

for arg in "$@"; do
    case "$arg" in
        --list) printf '%s\n' "${STEPS[@]}"; exit 0 ;;
        --files=*) FILES="${arg#*=}" ;;
        *)
            [[ " ${STEPS[*]} " == *" $arg "* ]] || { echo "no conozco «$arg»: ${STEPS[*]}" >&2; exit 2; }
            WANTED+=("$arg")
            ;;
    esac
done

((${#WANTED[@]})) || WANTED=("${STEPS[@]}")

run_step() {
    case "$1" in
        arch-lint) scripts/arch-lint.sh ${FILES:+"--files=$FILES"} ;;
        composer-audit) composer audit --locked ;;
        pint)
            local php=()
            # Sin lo que publican los paquetes: Pint se lo salta solo si no lleva ruta.
            IFS=, read -ra php <<<"$(tr ',' '\n' <<<"$FILES" | grep '\.php$' | grep -vE '(^|/)vendor/|\.blade\.php$' | paste -sd, -)"
            [[ -n "$FILES" && ${#php[@]} -eq 0 ]] || vendor/bin/pint --test ${php[@]+-- "${php[@]}"} || {
                echo 'se arregla con: ddev exec vendor/bin/pint --dirty'
                return 1
            }
            ;;
        phpstan) vendor/bin/phpstan analyse --no-progress --memory-limit=1G ;;
        arch-check) php artisan arch:check ;;
        tests) php artisan test --compact --no-ansi --configuration="$CONFIG" ;;
        # Solo altos y críticos: un aviso menor en una herramienta de build, que
        # no llega al navegador, no detiene una entrega.
        bun-audit) bun audit --audit-level=high ;;
        build) bun run build ;;
        generator) scripts/probar-generador.sh ;;
    esac
}

logs=$(mktemp -d)
trap 'rm -rf "$logs"' EXIT
failed=0

report() {
    local step=$1 pid=$2
    if wait "$pid"; then
        echo "✓ $step"
    else
        failed=1
        echo "✗ $step"
        # Sin colores ni las líneas de lo que sí pasó.
        sed $'s/\x1b\\[[0-9;]*m//g' "$logs/$step" | grep -avE '^[ .⨯]*$|✓|\.php +listo|\.\. +listo' | sed 's/^/    /'
    fi
}

nowhere() {
    echo "$1" >&2
    ((failed)) && exit 1
    exit 3
}

uses_ddev() {
    [[ "${IS_DDEV_PROJECT:-}" != true ]] && command -v ddev >/dev/null || return 1
    main=$(dirname "$(git rev-parse --path-format=absolute --git-common-dir)")
    ! command -v php >/dev/null || (cd "$main" && ddev exec true) >/dev/null 2>&1
}

# El texto se revisa en el host: dentro de DDEV, el .git de un worktree apunta
# a una ruta que no existe.
if uses_ddev; then
    inside=()
    for step in "${WANTED[@]}"; do [[ $step == arch-lint ]] || inside+=("$step"); done

    if ((${#inside[@]} < ${#WANTED[@]})); then
        run_step arch-lint >"$logs/arch-lint" 2>&1 &
        report arch-lint $!
    fi
    ((${#inside[@]})) || exit "$failed"

    tree=$PWD
    [[ "$tree/" == "$main/"* ]] || nowhere "este árbol vive fuera de $main y DDEV no lo ve"
    cd "$main" || exit 3
    # --raw: sin él, bash lee el comando otra vez y un archivo llamado `$(…)` corre.
    ddev exec --raw -d "/var/www/html${tree#"$main"}" -- env PHPUNIT_CONFIG="$CONFIG" \
        scripts/check.sh ${FILES:+"--files=$FILES"} "${inside[@]}" && exit "$failed"
    ddev exec true >/dev/null 2>&1 || nowhere 'DDEV está parado: ddev start'
    exit 1
fi

# A la vez, menos los dos que tocan lo que los demás leen: el build vacía
# public/build y el generador escribe un módulo de muestra en app/.
pids=()
for step in "${WANTED[@]}"; do
    [[ $step == build || $step == generator ]] && continue
    run_step "$step" >"$logs/$step" 2>&1 &
    pids+=("$step $!")
done
for pair in ${pids[@]+"${pids[@]}"}; do report "${pair% *}" "${pair#* }"; done

for step in "${WANTED[@]}"; do
    [[ $step == build || $step == generator ]] || continue
    run_step "$step" >"$logs/$step" 2>&1 &
    report "$step" $!
done

exit "$failed"
