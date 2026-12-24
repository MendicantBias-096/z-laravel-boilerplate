#!/usr/bin/env bash
# =============================================================================
# Laravel Boilerplate — First-time project setup
# =============================================================================
# Usage:
#   bash setup.sh
#
# What it does:
#   1. Asks for your DDEV project name (→ subdomain: <name>.ddev.site)
#   2. Updates .ddev/config.yaml with that name and its URLs
#   3. Creates .env from .env.example
#   4. Starts DDEV, installs all dependencies and builds the assets
#   5. Creates the test database, runs migrations and opens the browser
# =============================================================================
set -euo pipefail

# ── Colors ────────────────────────────────────────────────────────────────────
BOLD='\033[1m'
GREEN='\033[0;32m'
CYAN='\033[0;36m'
YELLOW='\033[0;33m'
RED='\033[0;31m'
DIM='\033[2m'
RESET='\033[0m'

# ── Helpers ───────────────────────────────────────────────────────────────────
step()  { echo -e "  ${CYAN}→${RESET} $1"; }
ok()    { echo -e "  ${GREEN}✓${RESET} $1"; }
warn()  { echo -e "  ${YELLOW}!${RESET} $1"; }
error() { echo -e "  ${RED}✗${RESET} $1"; exit 1; }

# Cross-platform sed -i (macOS BSD vs Linux GNU)
sed_inplace() {
    if [[ "$OSTYPE" == "darwin"* ]]; then
        sed -i '' "$@"
    else
        sed -i "$@"
    fi
}

# ── Header ────────────────────────────────────────────────────────────────────
echo ""
echo -e "  ${BOLD}Laravel Boilerplate — Project Setup${RESET}"
echo -e "  ${DIM}PHP 8.5 · PostgreSQL or MySQL · Bun · Alpine.js · Tailwind v4${RESET}"
echo ""

# ── Check: must be run from the project root ──────────────────────────────────
if [[ ! -f ".ddev/config.yaml" ]]; then
    error "Run this script from the project root (where .ddev/ lives)."
fi

# ── Check: DDEV installed ─────────────────────────────────────────────────────
if ! command -v ddev &>/dev/null; then
    echo -e "  ${RED}DDEV not found. Install it first:${RESET}"
    echo ""
    echo -e "    ${BOLD}Mac:${RESET}          brew install ddev/ddev/ddev"
    echo -e "    ${BOLD}Windows (WSL2):${RESET} curl -fsSL https://ddev.com/install.sh | bash"
    echo ""
    exit 1
fi

ok "DDEV $(ddev version | grep 'DDEV version' | awk '{print $NF}') found"

# ── Check: already set up ─────────────────────────────────────────────────────
if [[ -f ".env" ]]; then
    warn ".env already exists — project may already be set up."
    echo -e "  ${DIM}If you want to reconfigure, delete .env first and re-run this script.${RESET}"
    echo ""
    read -r -p "  Continue anyway? [y/N] " CONTINUE
    [[ "$CONTINUE" =~ ^[Yy]$ ]] || { echo "Aborted."; exit 0; }
    echo ""
fi

# ── Ask: project name ─────────────────────────────────────────────────────────
# Default: slugified version of the current directory name
DEFAULT_NAME=$(basename "$(pwd)" | tr '[:upper:]' '[:lower:]' | tr '_' '-' | sed 's/[^a-z0-9-]/-/g' | sed 's/^-//;s/-$//')

echo -e "  ${BOLD}Project name${RESET} (becomes the DDEV subdomain)"
echo -e "  ${DIM}Rules: lowercase letters, numbers and hyphens only. Must start with a letter.${RESET}"
echo -e "  ${DIM}Leave blank to use the default: ${BOLD}${DEFAULT_NAME}${RESET}${DIM}${RESET}"
echo ""
read -r -p "  Project name [${DEFAULT_NAME}]: " PROJECT_NAME
PROJECT_NAME="${PROJECT_NAME:-$DEFAULT_NAME}"

# Validate
if [[ ! "$PROJECT_NAME" =~ ^[a-z][a-z0-9-]*$ ]]; then
    error "Invalid name '${PROJECT_NAME}'. Use only lowercase letters, numbers and hyphens, starting with a letter."
fi

echo ""
echo -e "  ┌──────────────────────────────────────────────────────┐"
echo -e "  │  ${BOLD}Project:${RESET}   ${PROJECT_NAME}"
echo -e "  │  ${BOLD}App URL:${RESET}   https://${PROJECT_NAME}.ddev.site"
VITE_PORT=$(grep -oP '(?<=https_port: )\d+' .ddev/config.local.yaml 2>/dev/null | head -1 || echo "5173")
echo -e "  │  ${BOLD}Vite HMR:${RESET}  https://${PROJECT_NAME}.ddev.site:${VITE_PORT}"
echo -e "  └──────────────────────────────────────────────────────┘"
echo ""
read -r -p "  Proceed with this configuration? [Y/n] " CONFIRM
CONFIRM="${CONFIRM:-Y}"
[[ "$CONFIRM" =~ ^[Yy]$ ]] || { echo "Aborted."; exit 0; }
echo ""

# ── 1. Crear config.local.yaml si no existe ───────────────────────────────────
if [[ ! -f ".ddev/config.local.yaml" ]]; then
    step "Creating .ddev/config.local.yaml from example"
    cp .ddev/config.local.yaml.example .ddev/config.local.yaml
    ok "config.local.yaml created — edit it if you need to change ports"
else
    ok "config.local.yaml already exists — skipping"
fi

# ── 2. Update .ddev/config.yaml ───────────────────────────────────────────────
step "Updating .ddev/config.yaml and config.local.yaml (name: ${PROJECT_NAME})"
sed_inplace "s/^name:.*/name: ${PROJECT_NAME}/" .ddev/config.yaml
# Sin https:// delante: REVERB_HOST lleva solo el dominio.
sed_inplace "s|[a-z0-9-]*\.ddev\.site|${PROJECT_NAME}.ddev.site|g" .ddev/config.yaml .ddev/config.local.yaml
ok "config.yaml y config.local.yaml actualizados"

# ── 2. Create .env ────────────────────────────────────────────────────────────
step "Creating .env from .env.example"
cp .env.example .env
sed_inplace "s|https://[a-z0-9-]*\.ddev\.site|https://${PROJECT_NAME}.ddev.site|g" .env
ok ".env created"

# ── 3. Start DDEV ─────────────────────────────────────────────────────────────
step "Starting DDEV (first run pulls Docker images — may take a few minutes)"
ddev start
ok "DDEV started → https://${PROJECT_NAME}.ddev.site"

# ── 4. PHP dependencies ───────────────────────────────────────────────────────
step "Installing PHP dependencies (composer install)"
ddev composer install --no-interaction
ok "PHP dependencies installed"

# ── 5. Generate app key ───────────────────────────────────────────────────────
step "Generating application key"
ddev artisan key:generate
ok "APP_KEY generated"

# ── 6. JS dependencies ───────────────────────────────────────────────────────
step "Installing JS dependencies (bun install)"
ddev bun install
ok "JS dependencies installed (Alpine.js · Tailwind v4 · Vite)"

# AGENTS.md manda usar estas skills y .claude/ no se versiona: sin este paso, el
# agente de quien clona trabaja sin ellas. Va después de `bun install`: la de Echo
# viene en su paquete de JavaScript.
step "Writing the agent skills (Laravel Boost)"
ddev artisan boost:update --no-discover --no-interaction
ok "Skills ready in .claude/skills"

# Sin compilar, la primera pantalla es un error: falta el manifiesto de Vite.
step "Building assets (bun run build)"
ddev bun run build
ok "Assets built"

# ── 7. Migrations ─────────────────────────────────────────────────────────────
step "Running database migrations and seeders"
ddev artisan migrate --no-interaction --seed
ok "Database ready — admin@example.com and user@example.com created"

# La suite usa su propia base, y DDEV solo crea la de la aplicación.
step "Creating the test database (laravel_testing)"
if [[ -f .ddev/config.mysql.yaml ]]; then
    ddev mysql -uroot -proot -e "CREATE DATABASE IF NOT EXISTS laravel_testing; GRANT ALL ON laravel_testing.* TO 'db'@'%';"
else
    ddev exec -s db 'export PGPASSWORD="$POSTGRES_PASSWORD"; psql -U "$POSTGRES_USER" -d "$POSTGRES_DB" -lqtA | cut -d"|" -f1 | grep -qx laravel_testing || createdb -U "$POSTGRES_USER" laravel_testing'
fi
ok "Test database ready"

# ── 8. Public storage ─────────────────────────────────────────────────────────
# Sin el enlace, una foto de perfil se guarda pero se sirve con 403: el archivo
# existe en storage/app/public y nadie puede alcanzarlo desde el navegador.
step "Linking public storage"
ddev artisan storage:link
ok "public/storage linked — uploaded media is reachable"

# ── 9. Git hooks ──────────────────────────────────────────────────────────────
step "Activating the git hooks"
bash scripts/install-hooks.sh
ok "Hooks ready"

# ── Done ──────────────────────────────────────────────────────────────────────
echo ""
echo -e "  ${GREEN}${BOLD}Setup complete!${RESET}"
echo ""
echo -e "  ${BOLD}App:${RESET}      https://${PROJECT_NAME}.ddev.site"
echo -e "  ${BOLD}Mailpit:${RESET}  https://${PROJECT_NAME}.ddev.site:8026"
echo ""
echo -e "  ${BOLD}Start Vite HMR${RESET} (open a second terminal and run):"
echo -e "    ${CYAN}ddev bun run dev${RESET}"
echo ""
echo -e "  ${BOLD}Daily workflow:${RESET}"
echo -e "    ${DIM}ddev start           # start environment${RESET}"
echo -e "    ${DIM}ddev bun run dev     # Vite HMR${RESET}"
echo -e "    ${DIM}ddev artisan migrate # run pending migrations${RESET}"
echo -e "    ${DIM}ddev stop            # stop environment${RESET}"
echo ""

# Open browser — WSL2 requires manual open, macOS/Linux can auto-launch
if grep -qi "microsoft" /proc/version 2>/dev/null; then
    echo -e "  ${CYAN}→${RESET} WSL detected — open manually in your browser:"
    echo -e "    ${BOLD}https://${PROJECT_NAME}.ddev.site${RESET}"
else
    ddev launch
fi
