#!/usr/bin/env bash
#
# Primera instalación. Lo llama `make setup`: pregunta, enseña un resumen y solo
# entonces toca algo. Corre antes del primer `ddev start`, cuando todavía no hay
# PHP: por eso es bash, y del 3.2 que trae macOS.
#
#   bash setup.sh                    pregunta
#   bash setup.sh --nombre=tienda --motor=mysql --con=trace --no-interaction
#   bash setup.sh --help
set -euo pipefail

# Los complementos, uno por línea: clave|paquete|repositorio|qué agrega.
# Cada paquete trae su INSTALL.md, con Composer en el paso 1. Cuándo conviene cada
# uno: docs/INSTALACION.md.
ADDONS='trace|zygma/trace|https://github.com/Zagashi-SS/zygma-trace|Trazabilidad: quién cambió qué y desde dónde, sin que nadie pueda alterar el registro'

BOLD='\033[1m' GREEN='\033[0;32m' CYAN='\033[0;36m' YELLOW='\033[0;33m' RED='\033[0;31m' DIM='\033[2m' RESET='\033[0m'

say()   { echo -e "  $1"; }
step()  { say "${CYAN}→${RESET} $1"; }
ok()    { say "${GREEN}✓${RESET} $1"; }
warn()  { say "${YELLOW}!${RESET} $1"; }
error() { say "${RED}✗${RESET} $1" >&2; exit 1; }

# `sed -i` pide un sufijo en macOS y lo prohíbe en Linux.
sed_inplace() {
    if [[ "$OSTYPE" == darwin* ]]; then sed -i '' "$@"; else sed -i "$@"; fi
}

# ask VARIABLE PREGUNTA POR_DEFECTO
ask() {
    local answer
    read -r -p "  $2 [$3]: " answer || error "Me quedé sin respuestas. Pásalas como opciones: bash setup.sh --help"
    printf -v "$1" '%s' "${answer:-$3}"
}

usage() {
    cat <<HELP
Uso: bash setup.sh [opciones]

  --nombre=NOMBRE     el proyecto, y su dirección: https://NOMBRE.ddev.site
  --motor=MOTOR       postgres (por defecto), mysql o mariadb
  --con=CLAVES        complementos, separados por comas
  --no-interaction    no pregunta: lo que falte toma su valor por defecto

Complementos:
$(awk -F'|' '{ printf "  %-18s  %s\n", $1, $4 }' <<<"$ADDONS")
HELP
}

engine_name() {
    case "$1" in postgres) echo 'PostgreSQL 16' ;; mysql) echo 'MySQL 8.4' ;; mariadb) echo 'MariaDB 11.4' ;; esac
}

# zygma/trace v0.2.0 acepta MariaDB 10.11 y rechaza la 11.4. Se quita con DTR-52.
fits_engine() { [[ "$1/$ENGINE" != trace/mariadb ]]; }

valid_name() { [[ ${#1} -le 40 && "$1" =~ ^[a-z]([a-z0-9-]*[a-z0-9])?$ ]]; }

# El router de DDEV es el mismo para todos los proyectos: lo que ocupa él se comparte.
# Con Docker Desktop en Windows no ve los programas de Windows: ahí avisa DDEV.
port_taken() {
    docker port ddev-router 2>/dev/null | grep -q ":$1\$" && return 1
    (exec 3<>"/dev/tcp/127.0.0.1/$1") 2>/dev/null
}

# La primera pareja libre, de diez en diez: http y https van seguidos.
free_port() {
    local port=$1
    while port_taken "$port" || port_taken "$((port + 1))"; do port=$((port + 10)); done
    echo "$port"
}

# ── Opciones ─────────────────────────────────────────────────────────────────
NAME='' ENGINE='' WANTED='' ASK=1 ASK_ADDONS=1
for arg in "$@"; do
    case "$arg" in
        --nombre=*) NAME="${arg#*=}" ;;
        --motor=*) ENGINE="${arg#*=}" ;;
        --con=*) WANTED="${arg#*=}" ASK_ADDONS=0 ;;
        --no-interaction | -n) ASK=0 ;;
        --help | -h) usage; exit 0 ;;
        *) usage >&2; error "No conozco «$arg»." ;;
    esac
done

WANTED="${WANTED//,/ }"
for key in $WANTED; do
    grep -q "^$key|" <<<"$ADDONS" || error "No conozco el complemento «$key». Los que hay: $(cut -d'|' -f1 <<<"$ADDONS" | paste -sd' ' -)"
done
case "$ENGINE" in '' | postgres | mysql | mariadb) ;; *) error "El motor es postgres, mysql o mariadb, no «$ENGINE»." ;; esac

[[ -f .ddev/config.yaml ]] || error "Córrelo desde la raíz del proyecto, donde está .ddev/."
command -v ddev >/dev/null || error "Falta DDEV. Cómo instalarlo en tu sistema: docs/INSTALACION.md"

# ── Lo que el proyecto ya eligió ─────────────────────────────────────────────
# Quien clona un producto no elige otra vez: el nombre y el motor van en su
# repositorio, y cambiarlos aquí lo dejaría con otra base que su equipo. Tampoco
# quien repite la instalación, que ya dejó su config.local.yaml y puede tener datos.
CURRENT=$(sed -n 's/^name: *//p' .ddev/config.yaml)
if [[ "$CURRENT" != laravel-boilerplate || -f .ddev/config.local.yaml ]]; then
    [[ -z "$NAME" || "$NAME" == "$CURRENT" ]] || error "Este proyecto ya se llama $CURRENT."
    NAME=$CURRENT ASK_ADDONS=0
    FIXED_ENGINE=postgres
fi
[[ ! -f .ddev/config.mysql.yaml || ! -f .ddev/config.mariadb.yaml ]] || error 'Hay dos motores, y DDEV leería los dos: borra .ddev/config.mysql.yaml o .ddev/config.mariadb.yaml.'
for other in mysql mariadb; do
    [[ ! -f ".ddev/config.$other.yaml" ]] || FIXED_ENGINE=$other
done
if [[ -n "${FIXED_ENGINE:-}" ]]; then
    [[ -z "$ENGINE" || "$ENGINE" == "$FIXED_ENGINE" ]] || error "Este proyecto ya usa $FIXED_ENGINE. Cambiarlo borra su base: mira «Elegir el motor» en docs/INSTALACION.md."
    ENGINE=$FIXED_ENGINE
fi

# ── Preguntas ────────────────────────────────────────────────────────────────
echo
say "${BOLD}Laravel Boilerplate${RESET}"
echo

DEFAULT_NAME=$(basename "$PWD" | tr '[:upper:]_' '[:lower:]-' | sed 's/[^a-z0-9-]/-/g; s/^[^a-z]*//; s/-*$//')
valid_name "$DEFAULT_NAME" || DEFAULT_NAME=mi-producto

if [[ -z "$NAME" ]]; then
    NAME=$DEFAULT_NAME
    ((!ASK)) || ask NAME 'Nombre del proyecto' "$DEFAULT_NAME"
fi
until valid_name "$NAME"; do
    warn "«$NAME» no sirve: minúsculas, números y guiones, empieza con letra y mide 40 o menos."
    ((ASK)) || exit 1
    ask NAME 'Nombre del proyecto' "$DEFAULT_NAME"
done

if [[ -z "$ENGINE" ]] && ((ASK)); then
    echo
    say "Base de datos. Se elige una vez: cambiarla después la borra."
    say "  1  $(engine_name postgres)"
    say "  2  $(engine_name mysql)"
    say "  3  $(engine_name mariadb)"
    until [[ -n "$(engine_name "$ENGINE")" ]]; do
        ask ENGINE 'Motor' 1
        case "$ENGINE" in 1) ENGINE=postgres ;; 2) ENGINE=mysql ;; 3) ENGINE=mariadb ;; esac
    done
fi
ENGINE=${ENGINE:-postgres}

if ((ASK && ASK_ADDONS)); then
    echo
    say "Complementos. Después también se puede, pero con datos cuesta más."
    while IFS='|' read -r key package _ label <&3; do
        fits_engine "$key" || { say "$package todavía no acepta $(engine_name "$ENGINE")."; continue; }
        ask ANSWER "$label ($package). ¿Lo agrego? s/n" n
        [[ ! "$ANSWER" =~ ^[SsYy] ]] || WANTED="$WANTED $key"
    done 3<<<"$ADDONS"
fi
for key in $WANTED; do
    fits_engine "$key" || error "El complemento «$key» todavía no acepta $(engine_name "$ENGINE")."
done

VITE=5172 REVERB=8084
if [[ ! -f .ddev/config.local.yaml ]]; then
    VITE=$(free_port $VITE) REVERB=$(free_port $REVERB)
fi

# ── Resumen ──────────────────────────────────────────────────────────────────
echo
say "Proyecto      ${BOLD}$NAME${RESET}, en https://$NAME.ddev.site"
say "Base          $(engine_name "$ENGINE")"
say "Complementos  $(xargs <<<"${WANTED:-ninguno}")"
((VITE == 5172)) || say "Vite          puerto $((VITE + 1)): otro programa usa el 5173"
((REVERB == 8084)) || say "Reverb        puerto $((REVERB + 1)): otro programa usa el 8085"
echo
if ((ASK)); then
    [[ "$CURRENT" == "$NAME" ]] || say "${DIM}¿Tendrá sucursales o departamentos? Lee antes docs/patterns/company-and-branches.md.${RESET}"
    ask ANSWER '¿Empiezo? s/n' s
    [[ "$ANSWER" =~ ^[SsYy] ]] || { say 'No cambié nada.'; exit 0; }
    echo
fi

# ── Configuración ────────────────────────────────────────────────────────────
RETRY="bash setup.sh${WANTED:+ --con=$(xargs <<<"$WANTED" | tr ' ' ,)}"
trap 'warn "Se detuvo a medias. Cuando lo arregles, repite: $RETRY"' ERR

# Lo que ya existe no se toca: el .env guarda las claves de quien trabaja, y el
# archivo del motor lo que el producto haya ajustado.
RENAME="s/laravel-boilerplate/$NAME/g; s/laravel_boilerplate/${NAME//-/_}/g"
step 'Configurando el proyecto'
if [[ "$ENGINE" != postgres && ! -f ".ddev/config.$ENGINE.yaml" ]]; then
    cp ".ddev/config.$ENGINE.yaml.example" ".ddev/config.$ENGINE.yaml"
    rm -f .ddev/docker-compose.db.yaml
fi
if [[ "$CURRENT" == laravel-boilerplate ]]; then
    sed_inplace "$RENAME" .ddev/config.yaml
    [[ ! -f .ddev/docker-compose.db.yaml ]] || sed_inplace "$RENAME" .ddev/docker-compose.db.yaml
fi
if [[ ! -f .ddev/config.local.yaml ]]; then
    sed "$RENAME; s/5172/$VITE/g; s/5173/$((VITE + 1))/g; s/8084/$REVERB/g; s/8085/$((REVERB + 1))/g" \
        .ddev/config.local.yaml.example >.ddev/config.local.yaml
fi
[[ -f .env ]] || sed "$RENAME" .env.example >.env
ok 'Nombre, direcciones, base y puertos'

# ── Instalación ──────────────────────────────────────────────────────────────
step 'Arrancando DDEV (la primera vez descarga imágenes y tarda unos minutos)'
ddev start || { warn 'DDEV no arrancó. Si habla de un puerto ocupado, cámbialo en .ddev/config.local.yaml.'; false; }

step 'Dependencias de PHP'
ddev composer install --no-interaction
grep -q '^APP_KEY=.' .env || ddev artisan key:generate

step 'Dependencias de JavaScript'
ddev bun install

# AGENTS.md manda usar estas skills y .claude/ no se versiona: sin este paso, el
# agente de quien clona trabaja sin ellas. Va después de `bun install`: la de Echo
# viene en su paquete de JavaScript.
step 'Skills de Laravel Boost, en .claude/skills'
ddev artisan boost:update --no-discover --no-interaction

# Sin compilar, la primera pantalla es un error: falta el manifiesto de Vite.
step 'Estilos y JavaScript'
ddev bun run build

step 'Tablas y usuarios de prueba'
ddev artisan migrate --no-interaction --seed

# La suite usa su propia base, y DDEV solo crea la de la aplicación.
step 'Base de las pruebas, laravel_testing'
if [[ "$ENGINE" != postgres ]]; then
    ddev mysql -uroot -proot -e "CREATE DATABASE IF NOT EXISTS laravel_testing; GRANT ALL ON laravel_testing.* TO 'db'@'%';"
else
    ddev exec -s db 'export PGPASSWORD="$POSTGRES_PASSWORD"; psql -U "$POSTGRES_USER" -d "$POSTGRES_DB" -lqtA | cut -d"|" -f1 | grep -qx laravel_testing || createdb -U "$POSTGRES_USER" laravel_testing'
fi

# Sin el enlace, una foto de perfil se guarda pero se sirve con 403: el archivo
# existe en storage/app/public y nadie puede alcanzarlo desde el navegador.
step 'Enlace de los archivos públicos'
ddev artisan storage:link

step 'Hooks de git'
bash scripts/install-hooks.sh

# Al final: si uno falla, por ejemplo sin red, la aplicación ya funciona.
trap - ERR
FAILED=''
GUIDES=''
for key in $WANTED; do
    IFS='|' read -r _ package repository _ < <(grep "^$key|" <<<"$ADDONS")
    step "Complemento $package"
    if ddev composer config "repositories.${package/\//-}" vcs "$repository" &&
        ddev composer require "$package" --no-interaction; then
        GUIDES="$GUIDES vendor/$package/INSTALL.md"
    else
        FAILED="$FAILED $package"
    fi
done

# ── Listo ────────────────────────────────────────────────────────────────────
echo
say "${GREEN}${BOLD}Listo:${RESET} https://$NAME.ddev.site"
echo
say "Correos de prueba   https://$NAME.ddev.site:8026"
say "Editar estilos      make dev, en otra terminal"
say "Los demás comandos  make"
for guide in $GUIDES; do say "Falta configurar    $guide, desde el paso 2"; done
[[ -z "$(git status --porcelain 2>/dev/null)" ]] || say "Haz un commit       el nombre, el motor y los complementos van en tu repositorio"
echo

if [[ -n "$FAILED" ]]; then
    error "No se instaló:$FAILED. La aplicación funciona; para agregarlo, mira «Complementos» en docs/INSTALACION.md."
fi

# En WSL no hay navegador que abrir desde aquí.
if ((ASK)) && ! grep -qi microsoft /proc/version 2>/dev/null; then
    ddev launch
fi
