#!/usr/bin/env bash
# Genera un módulo de muestra con make:module y make:crud, y le pasa lo mismo
# que al código escrito a mano: formato, arquitectura, tipos y sus pruebas.
#
#   ddev exec scripts/probar-generador.sh
#
# Al salir quita la muestra y deja como estaban los dos archivos compartidos.
# PHPUNIT_CONFIG elige otro phpunit.xml.
set -uo pipefail
cd "$(dirname "$0")/.."

MODULE=app/Modules/SampleSales
SHARED=(bootstrap/providers.php config/menu.php)
CONFIG="${PHPUNIT_CONFIG:-phpunit.xml}"

if [[ -e "$MODULE" ]]; then
    echo "Ya existe $MODULE: la muestra se escribe ahí y se borra al terminar." >&2
    exit 2
fi

work=$(mktemp -d)
cp --parents "${SHARED[@]}" "$work"
restore() {
    rm -rf "$MODULE"
    cp -r "$work/bootstrap" "$work/config" .
    rm -rf "$work"
}
trap restore EXIT

generate() {
    php artisan make:module SampleSales --es=Ventas --icon=lucide-receipt --no-interaction &&
    # Todos los tipos, y cada uno también opcional.
    php artisan make:crud SampleSales Invoice --es=factura/facturas --no-interaction --fields="\
        folio:string, contact:email, notes:text, pieces:integer, weight:decimal, total:money, \
        issued_at:date, paid:boolean, status:enum(draft=Borrador/in_review=En revisión)=Estado, \
        alias:string?, billing_email:email?, comment:text?, boxes:integer?, volume:decimal?, \
        discount:money?, due_at:date?, origin:enum(web/store=Tienda)?" &&
    # Uno mínimo en el mismo módulo: sin filtros, sin enums y con dos palabras.
    php artisan make:crud SampleSales CreditNote "--es=nota de crédito/notas de crédito" --fields=code:string --no-interaction
}

format() {
    local files
    mapfile -t files < <(find "$MODULE" -name '*.php' ! -name '*.blade.php')
    vendor/bin/pint --test "${files[@]}" "${SHARED[@]}"
}

lint() {
    local output
    output=$(scripts/arch-lint.sh)
    echo "$output"
    [[ "$output" == *'arch-lint: pasa'* ]] && return

    # R36 pide un tag del repositorio, y el contenedor no ve el git de un
    # worktree. No dice nada de lo generado.
    [[ $(grep '✗' <<<"$output") == *'✗ R36'* && $(grep -c '✗' <<<"$output") == 1 ]]
}

# La base de la suite queda con las tablas de la muestra: es donde arch:check
# puede mirar las claves y las FK que se acaban de generar. Sin base solo avisa
# y sale con 0: aquí eso es una falla.
behaviour() {
    local database output code
    database=$(sed -n '/name="DB_DATABASE"/{s/.*value="\([^"]*\)".*/\1/p;q;}' "$CONFIG")
    php artisan test --compact -c "$CONFIG" "$MODULE" tests/Feature || return 1
    output=$(DB_DATABASE="$database" php artisan arch:check)
    code=$?
    echo "$output"
    ((code == 0)) && [[ "$output" != *'sin base de datos'* ]]
}

types() { vendor/bin/phpstan analyse --no-progress --memory-limit=1G; }

generate || exit 1

declare -A jobs_by_name
for name in format lint types behaviour; do
    "$name" >"$work/$name.log" 2>&1 &
    jobs_by_name[$name]=$!
done

failed=0
for name in format lint types behaviour; do
    if wait "${jobs_by_name[$name]}"; then
        echo "✓ $name"
    else
        echo "✗ $name"
        cat "$work/$name.log"
        failed=1
    fi
done

exit "$failed"
