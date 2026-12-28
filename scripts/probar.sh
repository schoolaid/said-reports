#!/usr/bin/env bash
# Prueba el paquete con las combinaciones que usan las aplicaciones.
#
#   scripts/probar.sh [l12|l13|php83|sin-constructor|panel|todo] [args de pest]
#
#   l12    Laravel 12 + maatwebsite/excel 3.1
#   l13    Laravel 13 + maatwebsite/excel 4
#   php83  solo la sintaxis de src/ con PHP 8.3 (en Docker)
#   sin-constructor
#          Laravel 13, con el constructor borrado de la copia: corre tests/Core, o las rutas que
#          se le pasen. Sin filtro, además el panel: una copia de frontend/ sin src/builder ni su
#          línea de `exports`, con sus pruebas y sus tipos
#   panel  frontend/ con las versiones que tiene cada aplicación (panel-ma y panel-sa): instala,
#          comprueba lo instalado, pruebas, tipos y, con una app mínima que instala el paquete, los
#          tipos de cada entrada que documenta frontend/README.md y el build. No recibe args de pest
#   todo   las cinco (es lo que corre sin argumentos)
#
# Cada combinación trabaja en su copia del repo, en .matriz/<nombre>/: el vendor/ y el
# composer.json del repo no se tocan. El vendor/ de la copia se reutiliza mientras no cambien
# composer.json ni las versiones pedidas; para traer versiones nuevas, borra .matriz/. Dos corridas
# de la misma combinación se esperan. frontend/ no se copia con el resto: tiene sus propias
# pruebas, que corren sin-constructor (en .matriz/sin-constructor-panel/) y panel (en
# .matriz/panel-ma/ y .matriz/panel-sa/). Ninguna toca frontend/node_modules ni su lockfile.
#
# Con un filtro (una ruta, --filter, --group, --exclude-group o --testsuite), `todo` no falla por la
# combinación donde no hay ninguna prueba que correr, salvo que no la haya en ninguna. El filtro
# es de pest, así que con él no se prueba el panel, y se dice.
#
# PHP=<binario> cambia el PHP con el que corren composer y pest (por defecto, php8.4).

set -uo pipefail

RAIZ="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")/.." && pwd)" || exit 1
PHP="${PHP:-php8.4}"

# Lo que devuelve una combinación donde el filtro no deja ninguna prueba.
SIN_PRUEBAS=3

# Estas variables harían que composer escribiera fuera de la copia.
unset COMPOSER COMPOSER_VENDOR_DIR

# Las versiones que tiene hoy cada aplicación que usa el panel. Exactas: si una no se puede instalar,
# se cambia la herramienta que solo sirve para probar, no la versión de la aplicación. Las tres
# últimas de cada lista son las de sus herramientas de build.
VERSIONES_PANEL_MA=(
    vue-router=5.0.7 @vueuse/core=14.3.0 vite=7.3.3 typescript=5.9.3 reka-ui=2.9.8 vue=3.5.34
    vue-i18n=11.4.4 lucide-vue-next=0.577.0 @schoolaid/nadota-vue=2.1.8
    @vitejs/plugin-vue=6.0.7 tailwindcss=4.3.0 @tailwindcss/vite=4.3.0
)
VERSIONES_PANEL_SA=(
    vue-router=4.6.4 @vueuse/core=13.9.0 vite=8.4.2 typescript=5.8.3 reka-ui=2.10.3 vue=3.5.47
    vue-i18n=11.4.27 lucide-vue-next=0.541.0 @schoolaid/nadota-vue=2.1.7
    @vitejs/plugin-vue=6.1.1 tailwindcss=4.3.3 @tailwindcss/vite=4.3.3
)

uso() {
    echo "Uso: scripts/probar.sh [l12|l13|php83|sin-constructor|panel|todo] [args de pest]" >&2
}

composer_en_copia() {
    "$PHP" "$(command -v composer)" --no-interaction --no-ansi "$@"
}

# Deja la copia como quedaría el repo sin el constructor. rsync repone todo en la corrida
# siguiente. Solo se llama desde dentro de la copia.
quitar_constructor() {
    rm -rf src/Builder routes/builder.php config/builder.php lang/*/builder.php tests/Builder || return 1

    "$PHP" -r '
        $composer = json_decode(file_get_contents("composer.json"));
        $composer->extra->laravel->providers = array_values(array_filter(
            $composer->extra->laravel->providers,
            fn ($proveedor) => ! str_contains($proveedor, "Builder"),
        ));
        file_put_contents("composer.json", json_encode($composer, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n");
    '
}

# Deja en `args` lo que recibe pest dentro de la copia, y en `hay_filtro` si algo de eso escoge
# pruebas. Una ruta que está en el repo y no en la copia (tests/Builder, sin el constructor) no es un
# error de quien llama: aquí no hay nada que correr. Solo se llama desde dentro de la copia.
leer_argumentos() {
    local argumento presentes=0 ausentes=0
    args=()
    hay_filtro=0

    for argumento; do
        case "$argumento" in
            --filter* | --group* | --exclude-group* | --testsuite*) hay_filtro=1 ;;
            -*) ;;
            *)
                if [[ -e "$argumento" ]]; then
                    presentes=1
                    hay_filtro=1
                elif [[ -e "$RAIZ/$argumento" ]]; then
                    ausentes=1
                    continue
                fi
                ;;
        esac
        args+=("$argumento")
    done

    if ((presentes == 0 && ausentes == 1)); then
        return "$SIN_PRUEBAS"
    fi

    if [[ "$nombre" == sin-constructor && "$presentes" == 0 ]]; then
        args=(tests/Core "${args[@]}")
    fi
}

# probar_combinacion <nombre> <versión de laravel> <versión de excel> [args de pest]
probar_combinacion() {
    local nombre="$1" laravel="$2" excel="$3"
    shift 3
    local copia="$RAIZ/.matriz/$nombre"
    local marca="$copia/vendor/.probar-marca"
    local junit="$copia/vendor/.probar-junit.xml"
    # hay_filtro no es local: quien llama decide con él si prueba también el panel.
    local firma instalados paquete args

    echo "== $nombre: laravel/framework $laravel, maatwebsite/excel $excel =="

    mkdir -p "$copia" || return 1

    # --delete quita de la copia lo que ya no está en el repo; lo excluido se conserva.
    rsync --archive --checksum --delete \
        --exclude=/.git --exclude=/.matriz --exclude=/.superpowers \
        --exclude=/vendor --exclude=/composer.lock --exclude=/frontend \
        "$RAIZ/" "$copia/" || return 1

    cd "$copia" || return 1

    if [[ "$nombre" == sin-constructor ]]; then
        quitar_constructor || return 1
    fi

    leer_argumentos "$@" || return

    firma="$laravel $excel $(sha256sum composer.json)" || return 1

    if [[ -f vendor/autoload.php && -f "$marca" && "$(<"$marca")" == "$firma" ]]; then
        echo "Se reutiliza el vendor/ de .matriz/$nombre."
    else
        # La marca se escribe solo si la instalación termina bien.
        rm -f "$marca"
        composer_en_copia update --no-progress \
            --with "laravel/framework:$laravel" \
            --with "maatwebsite/excel:$excel" || return 1
        echo "$firma" > "$marca" || return 1
    fi

    instalados="$(composer_en_copia show)" || {
        echo "composer show falló." >&2
        return 1
    }
    for paquete in laravel/framework maatwebsite/excel; do
        grep -E "^$paquete " <<< "$instalados" || {
            echo "composer no dice qué versión de $paquete quedó instalada." >&2
            return 1
        }
    done

    rm -f "$junit"
    "$PHP" vendor/bin/pest --log-junit="$junit" "${args[@]}" && return 0

    # Pest termina igual si falló una prueba que si no encontró ninguna; el reporte los distingue. Si
    # quedó vacío, pest ni siquiera empezó: fue otro error.
    if ((hay_filtro)) && [[ -s "$junit" ]] && ! grep -q '<testcase' "$junit"; then
        return "$SIN_PRUEBAS"
    fi

    return 1
}

# El panel como quedaría sin el constructor: se borra su carpeta y su línea de `exports`.
probar_panel_sin_constructor() {
    local copia="$RAIZ/.matriz/sin-constructor-panel"

    echo "== sin-constructor: el panel =="

    mkdir -p "$copia" || return 1
    rsync --archive --checksum --delete --exclude=node_modules "$RAIZ/frontend/" "$copia/" || return 1
    cd "$copia" || return 1

    rm -rf src/builder || return 1
    node -e '
        const fs = require("fs")
        const paquete = JSON.parse(fs.readFileSync("package.json"))
        delete paquete.exports["./builder"]
        fs.writeFileSync("package.json", JSON.stringify(paquete, null, 2) + "\n")
    ' || return 1

    # Con CI=true, si hay que rehacer node_modules en la copia no pregunta.
    CI=true pnpm install --frozen-lockfile || return 1
    pnpm exec vitest run || return 1
    pnpm type-check
}

probar_sin_constructor() {
    local hay_filtro=0

    probar_combinacion sin-constructor '^13' '^4.0' "$@" || return

    if ((hay_filtro)); then
        echo "sin-constructor: con un filtro de pest no se prueba el panel."
        return 0
    fi

    probar_panel_sin_constructor
}

# Corre un paso del panel de una aplicación (`nombre` es de quien llama) y, si falla, dice cuál fue.
paso() {
    local que="$1"
    shift

    echo "-- $nombre: $que"
    "$@" || {
        echo "$nombre: FALLÓ el paso «$que»" >&2
        return 1
    }
}

# Instala el paquete como lo recibe una aplicación (lo que deja `pnpm pack`) en una app mínima,
# dentro de consumidor/. Solo se llama desde dentro de la copia, como las dos que siguen. El
# package.json de consumidor/ es el de la app: sin él, el paquete se resolvería a sí mismo por su
# nombre y se revisaría la copia, no lo instalado.
instalar_consumidor() {
    local instalado=node_modules/@schoolaid/reports-vue

    rm -rf consumidor "$instalado" || return 1
    mkdir -p consumidor "$instalado" || return 1
    cp "$RAIZ"/scripts/panel/{package.json,app.ts,entrada.ts,estilos.css,vite.config.mjs} consumidor/ || return 1
    cp "$RAIZ/scripts/panel/tsconfig.json" tsconfig.consumidor.json || return 1
    pnpm pack --out consumidor/paquete.tgz || return 1
    tar -xzf consumidor/paquete.tgz -C "$instalado" --strip-components=1
}

construir_consumidor() {
    # Un @source que apunta a nada no hace fallar el build: se revisa aquí.
    [[ -d node_modules/@schoolaid/reports-vue/src && -d node_modules/@schoolaid/nadota-vue/src ]] || return 1

    pnpm exec vite build --config consumidor/vite.config.mjs
}

# probar_panel_app <nombre> <paquete=versión>…
probar_panel_app() (
    nombre="$1"
    shift
    copia="$RAIZ/.matriz/$nombre"

    echo "== $nombre =="

    mkdir -p "$copia" || exit 1
    paso "copiar frontend/" rsync --archive --checksum --delete \
        --exclude=node_modules --exclude=/consumidor --exclude=/tsconfig.consumidor.json "$RAIZ/frontend/" "$copia/" || exit 1
    cd "$copia" || exit 1

    # Con CI=true, si hay que rehacer node_modules en la copia no pregunta.
    paso "fijar versiones" node "$RAIZ/scripts/panel/versiones.mjs" fijar "$@" || exit 1
    paso "instalar" env CI=true pnpm install --no-frozen-lockfile || exit 1
    paso "versiones instaladas" node "$RAIZ/scripts/panel/versiones.mjs" comprobar "$@" || exit 1
    paso "pruebas" pnpm exec vitest run || exit 1
    paso "tipos" pnpm type-check || exit 1
    paso "instalar en una app" instalar_consumidor || exit 1
    paso "tipos de la app" pnpm exec vue-tsc --noEmit -p tsconfig.consumidor.json || exit 1
    paso "build" construir_consumidor
)

# Las dos aplicaciones, aunque la primera falle.
probar_panel() {
    local hay_filtro args nombre=panel estado=0

    cd "$RAIZ" || return 1
    leer_argumentos "$@" || return
    if ((hay_filtro)); then
        echo "panel: con un filtro de pest no se prueba el panel."
        return "$SIN_PRUEBAS"
    fi

    probar_panel_app panel-ma "${VERSIONES_PANEL_MA[@]}" || estado=1
    probar_panel_app panel-sa "${VERSIONES_PANEL_SA[@]}" || estado=1
    return "$estado"
}

probar_sintaxis() {
    echo "== php83: sintaxis de src/ con PHP 8.3 =="

    # Un solo contenedor revisa todos los archivos, y sigue después del primero que falle.
    docker run --rm -v "$RAIZ":/app:ro -w /app php:8.3-cli sh -c '
        find src -type f -name "*.php" -exec sh -c '\''
            for archivo; do
                echo "$archivo" >> /tmp/revisados
                salida=$(php -l "$archivo" 2>&1) || {
                    echo "$salida"
                    echo "$archivo" >> /tmp/fallidos
                }
            done
        '\'' sh {} + || {
            echo "find no pudo recorrer src/ entero."
            exit 1
        }

        if [ ! -s /tmp/revisados ]; then
            echo "No se encontró ningún archivo PHP en src/."
            exit 1
        fi

        echo "Archivos revisados: $(wc -l < /tmp/revisados)"

        if [ -s /tmp/fallidos ]; then
            echo "Con errores de sintaxis:"
            sed "s/^/  /" /tmp/fallidos
            exit 1
        fi
    '
}

# Corre un modo en un subshell, para que ni el cambio de carpeta ni el candado pasen al siguiente.
correr() (
    modo="$1"
    shift

    mkdir -p "$RAIZ/.matriz" || exit 1
    exec 9> "$RAIZ/.matriz/$modo.lock" || exit 1
    flock --nonblock 9 || {
        echo "Hay otra corrida de $modo; esperando a que termine."
        flock 9 || exit 1
    }

    case "$modo" in
        l12) probar_combinacion l12 '^12' '^3.1' "$@" ;;
        l13) probar_combinacion l13 '^13' '^4.0' "$@" ;;
        php83) probar_sintaxis ;;
        sin-constructor) probar_sin_constructor "$@" ;;
        panel) probar_panel "$@" ;;
    esac
)

modo="${1:-todo}"
[[ $# -gt 0 ]] && shift

case "$modo" in
    l12 | l13 | php83 | sin-constructor | panel)
        correr "$modo" "$@"
        estado=$?
        if ((estado == SIN_PRUEBAS)); then
            echo "$modo: sin pruebas para este filtro" >&2
        fi
        exit "$estado"
        ;;
    todo)
        resumen=()
        estado=0
        con_pruebas=0

        for cada in l12 l13 php83 sin-constructor panel; do
            correr "$cada" "$@"
            case $? in
                0)
                    resumen+=("$cada: bien")
                    [[ "$cada" == php83 ]] || con_pruebas=1
                    ;;
                "$SIN_PRUEBAS") resumen+=("$cada: sin pruebas para este filtro") ;;
                *)
                    resumen+=("$cada: FALLÓ")
                    estado=1
                    ;;
            esac
            echo
        done

        if ((estado == 0 && con_pruebas == 0)); then
            resumen+=("Ninguna combinación corrió pruebas.")
            estado=1
        fi

        echo "== Resumen =="
        printf '%s\n' "${resumen[@]}"
        exit "$estado"
        ;;
    *)
        uso
        exit 2
        ;;
esac
