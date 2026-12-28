# @schoolaid/reports-vue

Panel de reportes en Vue 3 para las aplicaciones que sirven reportes con `schoolaid/said-reports`.

- `@schoolaid/reports-vue` (`src/core`): catálogo, detalle, filtros, tabla y exportación.
- `@schoolaid/reports-vue/builder` (`src/builder`): el constructor de reportes personalizados.

El paquete se distribuye como fuentes (`.ts` y `.vue`): lo compila la app, con Vite y Tailwind 4.
Los componentes de interfaz son los de `@schoolaid/nadota-vue`.

## Conectarlo

### 1. Instalar

No se publica en npm. pnpm toma la carpeta `frontend/` de una etiqueta del repositorio:

```jsonc
// package.json de la app
"dependencies": {
  "@schoolaid/reports-vue": "git+https://github.com/schoolaid/said-reports.git#vX.Y.Z&path:/frontend",
  "@schoolaid/nadota-vue": "git+https://github.com/schoolaid/nadota.git#v2.1.8&path:/frontend"
}
```

nadota-vue sirve desde la 2.1.7. La app pone además las dependencias `peer` de los dos paquetes
(están en sus `package.json`); `vee-validate` y `@vee-validate/zod` son opcionales.

### 2. Alias, en Vite, Vitest y TypeScript

El paquete importa nadota como `@/modules/nadota/…`. La app define ese alias **antes** que `@`:

```ts
// vite.config.ts (y lo mismo en vitest.config.ts)
resolve: {
  alias: [
    {
      find: /^@\/modules\/nadota(?=\/|$)/,
      replacement: fileURLToPath(new URL('./node_modules/@schoolaid/nadota-vue/src/nadota', import.meta.url))
    },
    { find: '@', replacement: fileURLToPath(new URL('./src', import.meta.url)) }
  ]
}
```

```jsonc
// tsconfig de la app, en "paths", antes de "@/*"
"@/modules/nadota": ["./node_modules/@schoolaid/nadota-vue/src/nadota"],
"@/modules/nadota/*": ["./node_modules/@schoolaid/nadota-vue/src/nadota/*"]
```

nadota-vue puede pedir más alias para lo suyo: ver su README.

Si la app ya importa los reportes como `@/modules/reports/…`, puede conservar esos imports con otro
alias, también antes que `@`; en `paths` van las dos entradas, como las de nadota:

```ts
{
  find: /^@\/modules\/reports(?=\/|$)/,
  replacement: fileURLToPath(new URL('./node_modules/@schoolaid/reports-vue/src/core', import.meta.url))
}
```

### 3. Exclusión en Vite

Sin esto, `vite dev` intenta empaquetar de antemano las fuentes como si fueran dependencias:

```ts
optimizeDeps: {
  exclude: ['@schoolaid/reports-vue', '@schoolaid/nadota-vue', '@/modules/nadota']
}
```

Con el alias `@/modules/reports`, agrégalo también a esta lista. Vite compara el nombre tal como se
importa: si falta, empaqueta una segunda copia del paquete, y esa no recibe lo que se configura en
`createReports`.

### 4. Tailwind 4

El paquete no trae CSS compilado y Tailwind no mira `node_modules`. En el CSS de entrada de la app,
con las rutas relativas a ese archivo (aquí, `src/assets/index.css`):

```css
@import "tailwindcss";
@source "../../node_modules/@schoolaid/reports-vue/src";
@source "../../node_modules/@schoolaid/nadota-vue/src";
```

Los colores y sombras salen de los tokens del tema de la app, y las animaciones, de
`tw-animate-css`: el README de nadota-vue dice cuáles hacen falta.

### 5. Configurar

En el arranque de la app, con pinia, vue-i18n, vue-router y `VueQueryPlugin` ya instalados. Hay que
configurar **los dos** paquetes, `createNadota` y `createReports`:

```ts
import { createNadota } from '@/modules/nadota/runtime'
import { createReports } from '@schoolaid/reports-vue'

app.use(createNadota({ http: () => Api, i18n }))
app.use(createReports({
  http: () => Api,
  i18n,
  layout: AppLayout,
  usePageTitle,
  notify: { success: (mensaje) => toast.success(mensaje), error: (mensaje) => toast.error(mensaje) }
}))
```

| Opción | Para qué | Si no se pasa |
|---|---|---|
| `http` (obligatoria) | Función que devuelve el cliente HTTP, con `get`, `post`, `put`, `patch`, `delete` y `getBlob`: el mismo de nadota-vue. `getBlob` tiene que mandar las cabeceras que recibe (ver «El API»). | — |
| `i18n` (obligatoria) | La instancia de vue-i18n de la app. El paquete le suma sus textos, `saidReports.*`, en `es` y `en`. | — |
| `layout` (obligatoria) | Componente que envuelve cada pantalla. | — |
| `usePageTitle` (obligatoria) | Recibe el título de la pantalla (un valor, ref o getter). | — |
| `notify` (obligatoria) | `{ success(mensaje), error(mensaje) }`. | — |
| `locale` | Función con el formato de números y fechas (no el idioma de la interfaz). | `() => 'es-GT'` |
| `currency` | Función con la moneda de los montos: `{ code?, symbol? }`. | `() => ({ code: 'GTQ' })` |
| `translate` | Traduce los textos que llegan de la API. | Los deja igual |
| `showComponents` | Componentes de la app para mostrar un reporte, por nombre (ver abajo). | `{}` |
| `categoryOrder` | Orden de las categorías del listado. | El orden en que llegan |
| `listIcons` | Muestra un icono en cada reporte del listado. | `false` |
| `loadOnOpen` | Pide los datos al abrir un reporte. | `false`: espera a los filtros, salvo que el enlace ya traiga parámetros |
| `builder` | El constructor: `reportBuilder({ … })` (paso 7). | Sin constructor |

Para cambiar un texto del paquete, súmalo al i18n **después** de `createReports`
(`i18n.global.mergeLocaleMessage('es', { saidReports: { … } })`): lo que se sume antes queda pisado
por el del paquete.

`showComponents` es un mapa de nombre a carga, `{ Nombre: () => import('./Nombre.vue') }`. Cuando un
reporte pide ese nombre (`show_component`), su detalle pinta el componente en lugar de la tabla, con
las props `report`, `report-data`, `filters`, `slug` y `loading` (`true` mientras llegan los datos).

**El API.** El panel pide `/said/reports-api/…` a través del cliente `http`, así que el backend
tiene que responder ahí: `reports.api_prefix` es `said/reports-api`, descontando lo que el
`baseURL` del cliente ya ponga por delante.

Las exportaciones se piden con `getBlob(url, params, headers)`. Hacen falta dos cosas:

- Que `getBlob` mande las cabeceras del tercer argumento. Ahí va `Accept-Language` con el
  idioma del panel; sin ella, el archivo puede salir en otro.
- Que la respuesta traiga sus `headers` y el navegador deje leer `Content-Disposition`, donde viene
  el nombre del archivo. Si el API está en otro dominio o puerto, hay que exponerla por CORS:
  `'exposed_headers' => ['Content-Disposition']` en `config/cors.php`. Si no se puede leer, el
  archivo se llama como el título del reporte.

**En desarrollo.** Con `VITE_ENV=local`, el detalle muestra junto al título el identificador del
reporte (`#ventas`), y bajo `vite dev` el listado agrega una marca de «revisado» que se guarda en el
navegador. Con otro valor, o sin él, no sale ninguna de las dos.

### 6. Rutas

```ts
import { reportRoutes } from '@schoolaid/reports-vue'

const router = createRouter({ history: createWebHistory(), routes: [...rutasDeLaApp, ...reportRoutes] })
```

Son `reports` (`/reports`), con `reports-list` y `report-detail` (`/reports/:slug`). Sus `meta`
traen `title` y `breadcrumb` como claves de `saidReports.*`, y `requiresAuth`: las usa la app.

### 7. El constructor de reportes (opcional)

Hace falta también encenderlo en el backend (`reports.builder.enabled`).

```ts
import { createReports, reportRoutes } from '@schoolaid/reports-vue'
import { reportBuilder, withReportBuilder } from '@schoolaid/reports-vue/builder'

app.use(createReports({
  // …lo del paso 5
  builder: reportBuilder({
    can: (accion) => permisos.puede(accion),      // 'create', 'update' o 'delete'
    permissionsReady: () => permisos.cargados     // opcional; por defecto, true
  })
}))

const routes = [...rutasDeLaApp, ...withReportBuilder(reportRoutes)]
```

Pasa a `builder` el objeto que devuelve `reportBuilder({ … })` tal cual: sus permisos van asociados
a ese objeto, y una copia (`{ ...reportBuilder({ … }) }`) los pierde.

`withReportBuilder` agrega `report-builder-new` (`/reports/new`) y `report-builder-edit`
(`/reports/:slug/edit`) dentro de la ruta `reports`.

Para quitarlo: deja de pasar `builder` y usa `reportRoutes` sin `withReportBuilder`. Con eso la app
ya no importa nada de `./builder`.

## Probar en la app

`installReportsForTest` configura los reportes (y nadota) con un i18n vacío y un `http` que falla si
no le pasas el tuyo:

```ts
import { installReportsForTest, resetReports } from '@schoolaid/reports-vue/core/runtime/testing'

const reportes = installReportsForTest({ http: () => httpDePrueba })
mount(MiVista, { global: { plugins: [reportes] } })

afterEach(resetReports)
```

## Desarrollar el paquete

En esta carpeta:

```bash
pnpm install --frozen-lockfile
pnpm test
pnpm type-check
pnpm lint
```

Desde la raíz del repositorio, `scripts/probar.sh panel` repite pruebas y tipos con las versiones
fijadas en ese script, en copias bajo `.matriz/`, y revisa los tipos y el build de una app mínima que
instala el paquete.
