---
title: Recorrer una lista de la API REST por páginas
description: Las listas de la API REST devuelven 15 registros por página por defecto y hasta 100 con per_page. Pagine por número con page, o con un cursor.
order: 5
updated: "2026-12-04"
related: [docs/rest-api/overview, docs/rest-api/rate-limits, docs/rest-api/errors]
source: cc39464c95c3
---

Una lista de empresas, personas, oportunidades, tareas o notas de la API REST devuelve {{ fact:api.page_size }} registros por página, salvo que `per_page` fije de 1 a {{ fact:api.max_page_size }}. Pida la página siguiente por número con `page`, o envíe `cursor=true` y siga `meta.next_cursor` a lo largo de un resultado largo.

## Paginar por número

```bash
curl "https://api.relaticle.com/v1/companies?per_page=50&page=2" \
  -H "Authorization: Bearer YOUR_TOKEN" \
  -H "Accept: application/json"
```

La respuesta lleva la posición en `meta` y URL listas para usar en `links`:

| Clave | Contiene |
|---|---|
| `meta.current_page`, `meta.last_page` | Esta página y la última |
| `meta.total` | La cantidad de registros que coinciden |
| `meta.per_page`, `meta.from`, `meta.to` | El tamaño de página y las posiciones del primer y del último registro de esta página |
| `links.next`, `links.prev` | La URL de la página siguiente o anterior, o `null` |

Deténgase cuando `links.next` sea `null`. Una `page` posterior a la última devuelve `200` con una lista `data` vacía.

## Paginar con un cursor

Un cursor guarda su posición en la lista, así que un registro agregado mientras pagina nunca desplaza la página siguiente. Úselo para leer todo un espacio de trabajo, por ejemplo para una sincronización.

::::steps
1. Envíe `cursor=true` para la primera página: `GET /v1/companies?per_page=100&cursor=true`.
2. Lea `meta.next_cursor` en la respuesta.
3. Envíe la misma solicitud con `cursor` igual a ese valor. `links.next` contiene la misma URL.
4. Deténgase cuando `meta.next_cursor` sea `null`.
::::

Una respuesta con cursor no tiene `total`, `current_page` ni `last_page`. Ordena por `name` (`title` en tareas y notas), `created_at` o `updated_at`, y por defecto por `created_at` descendente.

## Paginar una consulta con filtro

Un cuerpo de `POST /v1/{resource}/query` acepta `per_page`, `page` y `cursor` como la cadena de consulta. Para obtener la página siguiente, envíe de nuevo el mismo cuerpo con la `page` siguiente, o con `cursor` igual a `meta.next_cursor`. Las URL de `links` de una consulta no se pueden obtener con `GET`, así que pagine una consulta enviando de nuevo el cuerpo.

```json
{"filter": {"name": {"$contains": "North"}}, "per_page": 100, "cursor": true}
```

## Límites y lo que no puede hacer

| Límite | Detalle |
|---|---|
| Tamaño de página | `per_page` de 1 a {{ fact:api.max_page_size }}. Un número fuera de ese rango devuelve `422` |
| `page` y `cursor` juntos | `422`. Envíe uno u otro |
| Un cursor ilegible | `422`. Envíe `true`, o un `next_cursor` de la página anterior |
| Un cursor con orden por un atributo personalizado | `400`. Ordene por un atributo personalizado solo con `page` |
| Un cursor de otro orden | Puede devolver `422`. Mantenga el mismo `sort` en cada página |
| Número de página | Hasta {{ fact:api.max_page }}. Una `page` mayor devuelve `422` |
| Lista de atributos personalizados | `GET /v1/custom-attributes` acepta `page` y `per_page`, pero no cursor |
| Solicitudes | Cada página cuenta como una lectura contra los [límites de solicitudes](/es/developers/rest-api/rate-limits) |
