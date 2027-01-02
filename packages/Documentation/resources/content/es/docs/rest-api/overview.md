---
title: Leer y escribir registros con la API REST
description: La API REST de Relaticle lee y escribe las empresas, personas, oportunidades, tareas y notas de un espacio de trabajo, con un token de acceso personal.
order: 1
updated: "2026-12-25"
related: [docs/rest-api/authentication, docs/rest-api/pagination, docs/mcp/overview]
source: 27f72f65b695
---

La API REST de Relaticle en `https://api.relaticle.com/v1` lee, crea, actualiza y elimina las empresas, personas, oportunidades, tareas y notas de un espacio de trabajo. Autentique sus solicitudes con un token de acceso personal.

La [referencia de la API](/developers/api) enumera cada endpoint, parámetro y respuesta, y la especificación OpenAPI está en [/openapi.json](/openapi.json). Use la API para sincronizar registros con otro sistema o para crear su propia integración. Un agente de IA se conecta a través del [MCP server](/es/developers/mcp).

## Haga su primera solicitud

::::steps
1. Cree un token de acceso personal con el permiso **Leer**, como describe [Autenticar solicitudes a la API REST](/es/developers/rest-api/authentication).
2. Liste las empresas del espacio de trabajo del token:

   ```bash
   curl https://api.relaticle.com/v1/companies \
     -H "Authorization: Bearer YOUR_TOKEN" \
     -H "Accept: application/json"
   ```

3. Lea la respuesta. Es JSON con la forma de [JSON:API](https://jsonapi.org/). `data` contiene las primeras {{ fact:api.page_size }} empresas, de la más reciente a la más antigua, cada una con los valores de sus atributos personalizados en `custom_attributes`. `meta` y `links` llevan a la página siguiente, como explica [Recorrer una lista por páginas](/es/developers/rest-api/pagination).
::::

## URL base

Relaticle Cloud ofrece la API en `https://api.relaticle.com/v1`. Una instalación autoalojada la ofrece en `{APP_URL}/api/v1`, o en su propio dominio cuando `API_DOMAIN` está definido.

## Recursos

| Recurso | Ruta |
|---|---|
| Empresas | `/v1/companies` |
| Personas | `/v1/people` |
| Oportunidades | `/v1/opportunities` |
| Tareas | `/v1/tasks` |
| Notas | `/v1/notes` |
| Atributos personalizados | `/v1/custom-attributes` (solo lectura) |
| Secuencias | `/v1/sequences` para leer, guardar, publicar, copiar y archivar secuencias de seguimiento, `/v1/sequences/runs` para los registros inscritos en ellas, y `/v1/sequences/{id}/report` para los totales y las tasas de una secuencia. En Relaticle Cloud necesitan un plan de pago. Consulte la [referencia de la API](/developers/api) |
| Autenticación | `/v1/user`, el miembro como el que actúa un token. Consulte [Autenticar solicitudes a la API REST](/es/developers/rest-api/authentication) |

Cada recurso de registros admite listar (`GET /v1/companies`), crear (`POST`), leer (`GET /v1/companies/{id}`), actualizar (`PUT` o `PATCH`) y eliminar (`DELETE`). Una creación devuelve `201` con el registro nuevo, y una eliminación devuelve `204` sin cuerpo. Escriba un atributo personalizado por su código dentro de `custom_attributes`, tal como los lista `GET /v1/custom-attributes`:

```bash
curl https://api.relaticle.com/v1/companies \
  -H "Authorization: Bearer YOUR_TOKEN" \
  -H "Content-Type: application/json" \
  -d '{"name": "Northwind Logistics", "custom_attributes": {"domains": ["northwind.io"], "icp": true}}'
```

Un atributo de registro acepta una lista de IDs de registros, y la lista reemplaza todos los vínculos del atributo. Envíe la lista completa. `[]` o `null` quita todos los vínculos. Algunos vínculos permiten que un registro pertenezca a un solo registro. Nombrar un registro que ya tiene otro registro devuelve `422` con el nombre de ese registro. Para moverlo, envíe `{"ids": ["01JZ8K3M5N7P9Q2R4S6T8V0W1X"], "replace": true}`.

## Filtrar una lista

Los endpoints de lista de empresas, personas, oportunidades, tareas y notas aceptan un objeto `filter`. Puede combinar campos nativos, atributos personalizados y registros vinculados con `$and`, `$or` y `$not`. La [referencia del MCP server](/es/developers/mcp/reference#filtrar-registros) describe la gramática completa, y el MCP server y Rela, el asistente de IA integrado, leen el mismo filtro.

`GET /v1/companies?filter[name][$contains]=North` envía un filtro en la cadena de consulta, con corchetes anidados. La cadena de consulta transmite cada valor como texto, y Relaticle lo convierte al tipo del campo.

Un filtro largo puede superar el límite de longitud de la URL, así que envíelo en el cuerpo de la solicitud. Cada uno de los cinco recursos de registros tiene un endpoint `query`:

```
POST /v1/companies/query
POST /v1/people/query
POST /v1/opportunities/query
POST /v1/tasks/query
POST /v1/notes/query
```

El cuerpo es un objeto JSON. Acepta `filter`, `sort`, `include`, `fields`, `per_page`, `page` y `cursor`. Todas las claves son opcionales, y un objeto vacío devuelve la primera página de registros. `include` es una cadena separada por comas o una lista de nombres. Una consulta es una lectura: solo necesita el permiso **Leer** y cuenta contra el límite de lecturas.

```bash
curl https://api.relaticle.com/v1/opportunities/query \
  -H "Authorization: Bearer YOUR_TOKEN" \
  -H "Content-Type: application/json" \
  -d '{
    "filter": {
      "custom_attributes": {"amount": {"$gte": 10000}},
      "company": {"custom_attributes": {"icp": {"$eq": true}}}
    },
    "sort": "-created_at",
    "include": "company",
    "per_page": 25,
    "page": 1
  }'
```

La respuesta tiene la misma forma que la lista `GET` correspondiente, e `include` agrega los registros vinculados en `included`. [Recorrer una lista por páginas](/es/developers/rest-api/pagination) explica cómo obtener la página siguiente de una consulta.

Un operando de fecha es `YYYY-MM-DD` o una fecha y hora ISO 8601 como `2026-10-01T09:30:00Z`. Una fecha y hora con desfase, como `2026-10-01T13:00:00+05:00`, se lee como el mismo instante en UTC. Una fecha sin hora abarca todo ese día en UTC.

Un cuerpo vacío cuenta como sin filtro. También `{}` y una lista vacía `[]`, que es lo que PHP envía para un arreglo vacío. Los espacios alrededor de un operando se ignoran. Use `$is_empty` para encontrar registros sin valor.

`sort` acepta un campo nativo o un atributo personalizado que contiene un solo valor. Anteponga `-` para el orden descendente. Los registros sin valor en un atributo personalizado quedan al final en ambas direcciones. [Manejar errores de la API REST](/es/developers/rest-api/errors) indica qué devuelve un filtro, un orden o un cuerpo mal formados.

## Formatos de valor

Relaticle guarda algunos valores de atributos personalizados en una sola forma, sin importar cómo los escriba una solicitud. Una lectura devuelve la forma guardada.

| Campo | Se guarda como |
|---|---|
| Teléfono | E.164, como `+14155550100`. Una extensión se conserva como `;ext=12` |
| Un campo de dominio, como los `domains` de una empresa | El host sin más, en minúsculas, sin esquema, `www.` ni ruta |
| Otros enlaces | La URL, con el host en minúsculas |
| Fecha y hora | El instante en UTC. `2026-10-01T13:00:00+05:00` se guarda como 08:00 UTC |

Un teléfono necesita el código de país. Un teléfono sin él devuelve `422`.

## Upsert de una persona o empresa

`POST /v1/people/upsert` y `POST /v1/companies/upsert` actualizan el registro que ya contiene un valor, o crean uno cuando ninguno lo tiene. Indique un atributo personalizado marcado como único y el valor que se debe buscar:

```json
{
  "match": {"field": "emails", "value": "grace.okafor@northwind.io"},
  "name": "Grace Okafor"
}
```

El valor coincide sin distinguir mayúsculas de minúsculas, también dentro de campos con varios valores. Un dominio coincide con o sin esquema y `www.`. La API devuelve `201` cuando crea un registro y `200` cuando actualiza uno. Cuando más de un registro contiene el valor, no escribe nada y devuelve `409` con hasta {{ fact:api.upsert_match_limit }} de los ID coincidentes. Un upsert necesita los permisos **Crear** y **Actualizar**.

## Límites y lo que no puede hacer

| Límite | Detalle |
|---|---|
| Espacios de trabajo | Uno por token |
| Solicitudes | {{ fact:api.workspace_limit }} por minuto por espacio de trabajo, y {{ fact:api.read_limit }} lecturas y {{ fact:api.write_limit }} escrituras por token, más en planes mayores. Consulte [Respetar los límites de uso de la API REST](/es/developers/rest-api/rate-limits) |
| Tamaño de página | De 1 a {{ fact:api.max_page_size }} registros, {{ fact:api.page_size }} por defecto |
| Cuerpo de consulta | {{ fact:api.query_body_limit }} |
| Atributo de registro | {{ fact:links.max_ids }} IDs de registros en un valor |
| Atributos personalizados | Solo lectura. Créelos y cámbielos en la aplicación |
| Correo y reuniones | Sin endpoints. El correo llega a los agentes a través del [MCP server](/es/developers/mcp) |
| Relaticle Cloud | Funciona para un espacio de trabajo con suscripción o con una prueba en curso. Un espacio de trabajo en pausa responde `402` |
| Créditos de IA | Las solicitudes no gastan ninguno. Un [texto de IA en una secuencia](/es/help/sequences/create-a-sequence#deje-que-la-ia-escriba-una-parte-del-correo) usa 1 crédito cuando vence su paso, incluso cuando una solicitud inscribió a la persona |
| Instalaciones autoalojadas | La API está incluida sin costo |
