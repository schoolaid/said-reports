# Filtros en cascada: `DynamicSelectCriteria`

Un select cuyas opciones vienen de un endpoint de la app (o de un arreglo) y pueden depender de
otros filtros. El paquete describe el filtro; el endpoint y el comportamiento en pantalla los pone
la app.

## Parámetros

`field, label, endpoint, valueField ('id'), labelField ('name'), options, placeholder, multiple,
searchable, default, applyToQuery (true), dependsOn, softDependsOn, filtersToSend, relation,
required, inline`.

`options` admite un arreglo o un `Closure`. También hay `setOptions()`, `setEndpoint()`,
`setApplyToQuery()`, `setDependsOn()`, `setSoftDependsOn()`, `setFiltersToSend()` y
`setRelation()`.

- `dependsOn`: al cambiar el padre, el valor del hijo se limpia (en cascada).
- `softDependsOn`: al cambiar el padre se recargan las opciones y el valor se conserva si sigue
  siendo válido.
- `filtersToSend`: claves de filtros que la pantalla manda como parámetros al endpoint.
- `applyToQuery: false`: el filtro solo acota las opciones de otros; no toca la consulta.

## Ejemplo

```php
public function filters(): array
{
    return [
        'category' => new DynamicSelectCriteria(
            field: 'category_id',
            label: 'Categoría',
            endpoint: '/api/filters/categories',
            applyToQuery: false,
        ),
        'product' => new DynamicSelectCriteria(
            field: 'product_id',
            label: 'Producto',
            endpoint: '/api/filters/products',
            dependsOn: ['category'],
            filtersToSend: ['category'],
        ),
    ];
}
```

Elegida la categoría 1, la pantalla pide `GET /api/filters/products?category=1`, y cada opción
lleva las llaves de `valueField` y `labelField`:

```json
[{ "id": 5, "name": "Cuaderno" }]
```

## Lo que entrega el detalle del reporte

Cada filtro llega en `data.filters.<clave>` con `type`, `label`, `placeholder`, `multiple`,
`searchable`, `default`, `apply_to_query`, `required`, `inline`, `value_field`, `label_field`,
`endpoint`, `options`, `relation`, `depends_on`, `soft_depends_on` y `filters_to_send`.

El endpoint debe aplicar su propia autenticación y sus permisos: el paquete no lo protege.
