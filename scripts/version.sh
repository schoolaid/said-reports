#!/usr/bin/env bash
# Prepara una versión del paquete, sin empujarla.
#
#   scripts/version.sh X.Y.Z
#
# Corre las pruebas; si pasan, pone lo que hay bajo [Unreleased] en CHANGELOG.md como la versión
# X.Y.Z de hoy, hace un commit con eso y crea la etiqueta anotada vX.Y.Z. Al final imprime el
# comando para empujarlo.
#
# Con frontend/, corre también sus pruebas y sus tipos, y cambia la versión de su package.json.
#
# Se niega fuera de main, con cambios sin commitear, si la etiqueta ya existe o si no hay nada
# anotado bajo [Unreleased]. Si algo falla antes del commit, el repo queda como estaba.

set -uo pipefail

RAIZ="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")/.." && pwd)" || exit 1
cd "$RAIZ" || exit 1

fallar() {
    echo "$*" >&2
    exit 1
}

# Falla también si git no puede responder.
arbol_limpio() {
    local cambios
    cambios="$(git status --porcelain)" && [[ -z "$cambios" ]]
}

numero='(0|[1-9][0-9]*)'

if [[ $# -ne 1 || ! "$1" =~ ^$numero\.$numero\.$numero$ ]]; then
    echo "Uso: scripts/version.sh X.Y.Z" >&2
    exit 2
fi

version="$1"
etiqueta="v$version"

[[ "$(git symbolic-ref --quiet --short HEAD)" == main ]] || fallar "Las versiones salen de main."
arbol_limpio || fallar "Hay cambios sin commitear; una versión sale de un árbol limpio."
! git rev-parse --quiet --verify "refs/tags/$etiqueta" > /dev/null || fallar "La etiqueta $etiqueta ya existe."

# Lo anotado bajo [Unreleased], sin contar los títulos.
pendiente="$(awk '/^## /{dentro = /^## \[Unreleased\]/; next} dentro && NF && !/^#/' CHANGELOG.md)"
[[ -n "$pendiente" ]] || fallar "No hay nada anotado bajo [Unreleased] en CHANGELOG.md."

commit="$(git rev-parse HEAD)" || exit 1

scripts/probar.sh todo || fallar "Las pruebas no pasaron; no se cambió nada."

if [[ -d frontend ]]; then
    { pnpm --dir frontend test && pnpm --dir frontend type-check; } \
        || fallar "Las pruebas de frontend/ no pasaron; no se cambió nada."
fi

# Lo que se etiqueta tiene que ser lo que se probó.
[[ "$(git rev-parse HEAD)" == "$commit" ]] && arbol_limpio \
    || fallar "El repo cambió mientras corrían las pruebas; no se etiquetó nada."

rutas=(CHANGELOG.md)
[[ -d frontend ]] && rutas+=(frontend/package.json)

escribir_version() {
    sed -i "s/^## \[Unreleased\].*/## [Unreleased]\n\n## [$version] - $(date +%F)/" CHANGELOG.md || return 1

    if [[ -d frontend ]]; then
        sed -i "0,/^  \"version\": \".*\"/s//  \"version\": \"$version\"/" frontend/package.json || return 1
        grep -q "^  \"version\": \"$version\"" frontend/package.json || {
            echo "frontend/package.json no tiene dónde poner la versión." >&2
            return 1
        }
    fi

    git commit --quiet --message "chore: versión $version" -- "${rutas[@]}"
}

escribir_version || {
    git restore --staged --worktree -- "${rutas[@]}"
    fallar "No se pudo hacer el commit de la versión; no se cambió nada."
}

git tag --annotate "$etiqueta" --message "$etiqueta" \
    || fallar "El commit de la versión está hecho, pero la etiqueta no se pudo crear."

echo
echo "Listo: $etiqueta. Para publicarla:"
echo
echo "  git push --atomic origin main $etiqueta"
