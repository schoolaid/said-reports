# said-reports

Motor de reportes para aplicaciones Laravel: reportes escritos en código y un constructor de
reportes personalizados. Trae la API y también las pantallas: un panel en Vue 3, en `frontend/`,
que la app instala y configura.

- [frontend/README.md](frontend/README.md): conectar el panel a la app.
- [docs/reportes.md](docs/reportes.md): referencia para escribir reportes.
- [docs/filtros-dinamicos.md](docs/filtros-dinamicos.md): selects en cascada.
- [docs/api.md](docs/api.md): los endpoints.

Requiere PHP 8.3 o mayor y Laravel 12 o 13.

## Instalar

```bash
composer require schoolaid/said-reports
php artisan migrate                                   # said_reports y said_report_users
php artisan vendor:publish --provider="Said\ReportHub\ReportsServiceProvider" --tag=config   # opcional
php artisan vendor:publish --tag=said-reports-lang    # lang/vendor/said-reports (opcional)
```

El proveedor `Said\ReportHub\ReportsServiceProvider` se registra solo. La carpeta de
`reports.path_reports` (por defecto `app/Said/Reports`) no hace falta de antemano: sin ella no hay
reportes de clase. `make-report` y `make-action` escriben siempre bajo `app/Said`, diga lo que diga
`path_reports`.

El paquete no trae datos ni seeders. Con la configuración por defecto, un reporte solo se ve si
tiene una fila en `said_reports` con su slug (ver «Quién ve qué»).

Lo único que pide sesión son los middlewares de `reports.middlewares`, por defecto `web` y `auth`.
Si tu app usa otro guard (por ejemplo, una API con token), reemplaza la clave entera; con un arreglo
vacío, o con `null`, los reportes quedan abiertos a cualquiera que llegue a la URL. Las rutas `sources`,
`sources/{source}` y `custom-reports/{slug}` del constructor dependen solo de estos middlewares: no
hacen ninguna otra comprobación de acceso.

## Configurar

`config/reports.php`:

| Clave | Por defecto | Para qué |
|---|---|---|
| `path_reports` | `App\Said\Reports` | Namespace bajo `app/` (`App\...`) donde están los reportes. |
| `enum_reader` | `AttributesEnumReader` | Lee título, descripción y categoría del enum de cada reporte. |
| `enum` | `null` | Enum de la app; `make-report` lo nombra en el docblock. |
| `cache_key` | `said.reports.list` | Llave de caché de la lista de clases (no se usa en `local`). |
| `api_prefix` | `reports-api` | Prefijo de las rutas. |
| `route_name_prefix` | `''` | Se antepone a los nombres de ruta (`said.reports.list`, …). |
| `middlewares` | `['web', 'auth']` | Middlewares de todas las rutas; son lo único que pide sesión. |
| `access_middlewares` | `[ReportAccessMiddleware]` | Para detalle, datos, exportar y acciones. |
| `export_middlewares` | `[]` | Solo para exportar, después de los de acceso. |
| `pdf_logo` | `null` | Logo de los PDF; `null`, sin logo. |
| `access` | `RoleAccess` | Implementación de `ReportAccess`. |
| `use_database_filtering` | `true` | `RoleAccess` exige fila activa en `said_reports`. |
| `missing_callback_log_level` | `'warning'` | Nivel (PSR-3) del aviso de permiso sin `setAuthorizationCallback()`. |

`config/builder.php` se fusiona dentro de `reports` (en la app, `reports.builder.*`,
`reports.path_sources` y `reports.custom.*`):

| Clave | Por defecto | Para qué |
|---|---|---|
| `builder.enabled` | `false` | Enciende el constructor. |
| `path_sources` | `App\Said\ReportSources` | Dónde están las fuentes de datos. |
| `custom.max_depth` | `2` | Profundidad de relaciones. |
| `custom.max_columns` | `30` | Columnas por reporte. |
| `custom.max_filters` | `15` | Filtros por reporte. |
| `custom.preview_rows` | `20` | Filas de la vista previa. |
| `custom.export_max_rows` | `50000` | Máximo de filas al exportar. |

### Textos

Los textos del paquete son `said-reports::engine.*` y `said-reports::builder.*`, en `es` y `en`.
Para cambiar uno, publícalos o crea solo la clave en
`lang/vendor/said-reports/<idioma>/engine.php`.

Los textos de tus reportes viven en tu app, en `lang/<idioma>/reports.php`, bajo
`catalog.<slug>` (`title`, `description`, `filters.*`, `headers.*`, `export.<campo>`).

## Escribir un reporte

```bash
php artisan said:reports-hub:make-report Orders      # app/Said/Reports/OrdersReport.php
php artisan said:reports-hub:make-action Archive     # app/Said/Reports/Actions/ArchiveAction.php
```

```php
namespace App\Said\Reports;

use App\Models\Order;
use Illuminate\Database\Eloquent\Builder;
use Said\ReportHub\Contracts\Report;
use Said\ReportHub\Criteria\DateRangeCriteria;
use Said\ReportHub\Headers\CurrencyHeader;
use Said\ReportHub\Headers\TextHeader;

class OrdersReport extends Report
{
    public function query(): Builder
    {
        return Order::query();
    }

    public function filters(): array
    {
        return ['created_at' => new DateRangeCriteria('created_at', $this->trans('filters.created_at.label'))];
    }

    public function headers(): array
    {
        return [
            new TextHeader($this->trans('headers.number'), 'number'),
            new CurrencyHeader($this->trans('headers.total'), 'total'),
        ];
    }
}
```

El slug sale del nombre de la clase (`OrdersReport` da `orders`).

## El enum de reportes y `ReportEnumReader`

Un reporte puede declarar su identidad con un enum de la app, con valor por defecto y sin ser
privado (la categoría se lee de ese valor):

```php
protected ReportEnum $reportEnum = ReportEnum::ORDERS;
```

Sin él, el id del reporte es `untitled`. `reports.enum_reader` es una clase que implementa
`Said\ReportHub\Contracts\ReportEnumReader` (`title`, `description`, `category`, cada uno
`?string`). La de por defecto usa `getAttributes()` del enum.

## Quién ve qué: `ReportAccess`

La lista y el middleware preguntan a `reports.access`, que implementa
`Said\ReportHub\Access\ReportAccess`:

- `visible(Collection $entries, Request $request): Collection` filtra la lista.
- `check(Report $report, Request $request): ?AccessDenied` decide si se puede abrir
  (`new AccessDenied($mensaje, $status)`, 403 por defecto).

`RoleAccess`, la de por defecto, lee la fila de `said_reports` por slug: sin fila, 404; inactiva,
no se ve. El rol `tenant` lo ven todos, `user` solo los asignados en `said_report_users` y `admin`
quien responda `true` en `isAdmin()`; cualquier otro rol se niega. Con
`use_database_filtering => false` no mira la tabla. Para cambiar las reglas, extiéndela y
sobrescribe `records()`, `record()`, `seesInList()` o `deny()`.

Un reporte o una acción admiten además `setAuthorizationCallback()`, que **solo oculta**:

- `view-report` quita el reporte de la lista; su detalle, datos y exportación siguen abiertos.
- `execute-action` quita la acción del detalle; su ruta la ejecuta igual.

Para impedir el acceso usa `ReportAccess`; para impedir una acción, compruébalo dentro de
`execute()`. Sin callback se permite y se anota un aviso en el log, una vez por clase, con el nivel
de `missing_callback_log_level` (`warning` por defecto).

## Reportes que no son clases: `ReportProvider`

Implementa `Said\ReportHub\Contracts\ReportProvider` y regístralo en un proveedor de la app:

```php
ReportManager::addProvider(new MyReportProvider()); // Said\ReportHub\Services\ReportManager
```

`entries()` devuelve `slug => ['class' => ..., 'slug' => ...]` y `make($slug)` el reporte, o
`null` si el slug no es suyo. Las clases registradas ganan a los proveedores.

## El constructor

Con `reports.builder.enabled` se registran sus rutas y los reportes guardados (filas de
`said_reports` con `type = custom`).

La app pone:

- Las fuentes: clases que extienden `Said\ReportHub\Builder\Sources\DataSource` en `path_sources`
  (`key`, `label`, `description`, `model`, `baseQuery`, `fields`, `relations`).
- Las columnas `type`, `source`, `definition` y `created_by` en `said_reports`, con su propia
  migración: el paquete no las crea.
- Una policy para `Said\ReportHub\Builder\Models\CustomReport` (`create`, `update`, `delete`).
- El texto de la categoría `reports.categories.custom`, en su `lang/<idioma>/reports.php`. La API
  envía esa clave como `category` y su traducción como `category_label`.

### Quitarlo

El motor no depende del constructor. Para quitarlo de un fork:

1. Borra `src/Builder/`, `routes/builder.php`, `config/builder.php`, `lang/*/builder.php` y
   `tests/Builder/`.
2. En `composer.json`, saca `BuilderServiceProvider` de `extra.laravel.providers` y el namespace
   `Said\ReportHub\Builder\` de `autoload`.
3. En el panel, borra `frontend/src/builder/` y la línea `./builder` de `exports` en
   `frontend/package.json`.
4. Corre las pruebas. En el repositorio, `scripts/probar.sh sin-constructor` hace la comprobación en
   una copia (`scripts/` y `tools/` no van en el paquete instalado).

Sin quitar código basta con dejar `reports.builder.enabled` en `false`.

## Probar

```bash
scripts/probar.sh todo             # Laravel 12, Laravel 13, sintaxis PHP 8.3 (Docker), sin constructor y el panel
scripts/probar.sh panel            # el panel con las versiones fijadas en el script (node y pnpm)
scripts/probar.sh l13 --filter=Pdf # una sola combinación
composer install && vendor/bin/pest
```

Con `todo` y un filtro, la combinación donde no hay nada que correr sale como «sin pruebas para este
filtro» y no es un fallo, salvo que no haya nada en ninguna.

Las pruebas corren en orden aleatorio: ninguna puede depender de la anterior, y el estado estático
se vacía en `tests/TestCase.php`. Para repetir un orden, desde `.matriz/<combinación>`:

```bash
php8.4 vendor/bin/pest --random-order --random-order-seed=<n>
```

Sin `--random-order`, la opción de la semilla hace que la corrida termine con código 1 aunque
todas las pruebas pasen.

## Comparar una app antes y después

Las herramientas de `tools/` están en el repositorio, no en el paquete instalado.

Para comprobar que una app responde lo mismo al cambiarle el motor o la versión del paquete:

```bash
php8.4 tools/foto.php --app=<ruta> --user=<id> --out=<antes> --muestra-archivo=<archivo>
# ... se hace el cambio en la app ...
php8.4 tools/foto.php --app=<ruta> --user=<id> --out=<despues> --muestra-archivo=<archivo>
php8.4 tools/comparar.php <antes> <despues> --permitir=<archivo>
```

`foto.php` guarda la lista, el detalle de todos los reportes y, de los de la muestra, los datos y las
celdas del Excel. La muestra lleva un reporte por línea, con los filtros que mandaría el panel:
`orders?filters[created_at][from]=2026-01-01&filters[created_at][to]=2026-01-31`. Con `--tenant`,
`--host` y `--school` se escoge por dónde entra.

- Solo corre con la app en `local` y sin configuración en caché. Cada conexión SQL queda en solo
  lectura, y la caché, la sesión, la cola, el correo, los logs y el HTTP no salen del proceso. Un
  reporte que use una conexión que no se puede dejar así (MongoDB) se saca de la muestra.
- Los discos de `filesystems` no se aíslan, y lo que no pasa por un proxy de HTTP (SFTP) sí sale: un
  reporte que al responder escriba en un disco lo hace de verdad. Tampoco va en la muestra.
- Las fotos traen datos reales. `--out` tiene que estar fuera de la app y del paquete; bórralas al
  terminar.
- Toma las dos el mismo día y con los mismos datos.

`comparar.php` termina con 0 si no hay diferencias, con 1 si las hay y con 2 si no se puede comparar:
falta una foto, o a las dos les falta lo mismo de la muestra. La última línea dice cuántos detalles,
datos y Excel comparó, y cuántos de ellos no respondieron 200: míralo antes de dar el cambio por bueno.

En `--permitir` van las que se esperan, una por línea: reporte, ruta, qué cambió (`agregado`, `quitado`,
`cambiado` o `*`) y la razón, que es obligatoria. El reporte y la ruta admiten `*`:

```
orders  detalle.body.data.type  agregado  # campo nuevo
```

## Publicar una versión

Anota los cambios en `CHANGELOG.md`, bajo `[Unreleased]`, y desde `main`, sin cambios sin commitear:

```bash
scripts/version.sh X.Y.Z
```

Corre `scripts/probar.sh todo` (y las pruebas y los tipos de `frontend/`, si existe), pasa lo anotado a la versión
nueva, hace el commit y crea la etiqueta `vX.Y.Z`. No empuja: imprime el comando. Si las pruebas
fallan, no cambia nada.

## Licencia

MIT. Ver [LICENSE](LICENSE).
