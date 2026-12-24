---
title: Manejar errores de la API REST
description: Cada error de la API REST devuelve JSON con un message, y un 422 agrega un objeto errors por campo. Vea qué significa cada código de estado y cómo resolverlo.
order: 4
updated: "2026-12-24"
related: [docs/rest-api/rate-limits, docs/rest-api/authentication, docs/rest-api/overview]
source: 85f24c35e666
---

Cada error de la API REST devuelve un cuerpo JSON con un `message` que dice qué salió mal. Una validación fallida devuelve `422` y agrega un objeto `errors` cuyas claves nombran el campo o la ruta del filtro que hay que corregir.

## Gestionar un error

::::steps
1. Decida según el estado HTTP. La tabla de [códigos de estado](#códigos-de-estado) indica qué significa cada uno y qué hacer.
2. Ante un `422`, lea cada clave de `errors`, corrija el campo o la ruta del filtro que nombra y vuelva a enviar la solicitud.
3. Ante un `429`, espere los segundos que indica el encabezado `Retry-After` y vuelva a enviar la misma solicitud.
::::

## El cuerpo del error

La mayoría de los errores solo llevan un mensaje, como este `403` de un token sin el permiso:

```json
{"message": "Invalid ability provided."}
```

Un `422` agrega `errors`. Cada clave nombra un campo, o la ruta dentro de un filtro, y lista sus mensajes:

```json
{
  "message": "The per page field must not be greater than 100.",
  "errors": {
    "per_page": ["The per page field must not be greater than 100."]
  }
}
```

Lea `errors` para corregir una solicitud y muestre `message` a una persona. La [referencia de la API](/developers/api) lista los errores que puede devolver cada endpoint.

## Códigos de estado

| Estado | Significado | Qué hacer |
|---|---|---|
| `400` | Un nombre de `sort`, `include` o `fields` que el endpoint no acepta. El mensaje lista los nombres permitidos | Use un nombre del mensaje |
| `401` | Sin token, o con uno incorrecto, vencido o eliminado: `Unauthenticated.` | Envíe un token válido. Consulte [Autenticar solicitudes a la API REST](/es/developers/rest-api/authentication) |
| `402` | Solo Relaticle Cloud: el espacio de trabajo está en pausa, o se llamó a un endpoint de secuencias sin un plan de pago. El cuerpo agrega un código en `error` y una `upgrade_url` | Suscriba el espacio de trabajo y vuelva a intentarlo |
| `403` | Al token le falta el permiso del método, su miembro salió del espacio de trabajo, o el rol no puede hacer este cambio | Cree un token con el permiso, o consulte a un administrador sobre su rol |
| `404` | No hay un registro con ese ID en el espacio de trabajo del token, o no existe ese endpoint | Revise el ID y la ruta |
| `409` | Un upsert coincidió con más de un registro. El cuerpo lista hasta {{ fact:api.upsert_match_limit }} ID en `matches`, y no se escribió nada | Combine los duplicados y vuelva a intentarlo |
| `413` | Un cuerpo de consulta de más de {{ fact:api.query_body_limit }} | Divida el filtro en varias solicitudes |
| `422` | La solicitud no pasó la validación. `errors` nombra cada campo que hay que corregir | Corrija los campos nombrados |
| `429` | Se alcanzó un límite de solicitudes | Espere los segundos de `Retry-After`. Consulte [Respetar los límites de uso de la API REST](/es/developers/rest-api/rate-limits) |

## Errores de filtro

Un error de filtro es un `422` cuya clave es la ruta de la parte que hay que corregir. Un nombre de filtro desconocido es uno de ellos. Este ejemplo viene de una lista de empresas, y el mensaje lista los nombres que puede usar:

```json
{
  "message": "Unknown filter stage. Use one of: name, created_at, updated_at, creation_source, creator, accountOwner, people, opportunities, custom_attributes, $and, $or, $not.",
  "errors": {
    "filter.stage": ["Unknown filter stage. Use one of: name, created_at, updated_at, creation_source, creator, accountOwner, people, opportunities, custom_attributes, $and, $or, $not."]
  }
}
```

Estas solicitudes también devuelven `422`:

- Un operando de fecha que no es `YYYY-MM-DD` ni una fecha y hora ISO 8601.
- Un operando en blanco, como `{"$contains": "   "}`. Use `$is_empty` para encontrar registros sin valor.
- Un cuerpo de consulta que no es un objeto JSON. Eso incluye JSON truncado, una cadena o un número sueltos y un cuerpo enviado sin el tipo de contenido `application/json`. Un cuerpo vacío y una lista vacía `[]` cuentan como sin filtro.
- Una clave del cuerpo de consulta que el endpoint no acepta. El mensaje lista las claves aceptadas.
- Un filtro plano de la API anterior, como `filter[company_id]` o `filter[assignee_ids]`. El mensaje nombra el reemplazo, como `company_id was replaced. Use company (or companies) with $in.`

Un `sort` por un atributo personalizado que contiene una lista, como correo, teléfono, enlace o etiquetas, devuelve `400`, como cualquier otro orden que el endpoint no acepta.

## Límites y lo que no puede hacer

| Límite | Detalle |
|---|---|
| Idioma | Los mensajes traducidos usan el idioma predeterminado de la instalación, no el del miembro. Algunos mensajes siempre están en inglés. Relaticle Cloud responde en inglés |
| Códigos de error | No hay un código legible por máquina para cada error, salvo `workspace_subscription_required` en un `402`. Decida según el estado y las claves de `errors` |
