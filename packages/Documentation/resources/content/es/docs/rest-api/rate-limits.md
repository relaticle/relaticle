---
title: Respetar los límites de uso de la API REST
description: La API REST limita las solicitudes por minuto de un espacio de trabajo y de cada token. Al superar un límite responde 429 con un encabezado Retry-After.
order: 3
updated: "2026-12-04"
related: [docs/rest-api/errors, docs/rest-api/pagination, docs/rest-api/authentication]
source: 98e80d547fe7
---

Cada espacio de trabajo puede hacer {{ fact:api.workspace_limit }} solicitudes a la API REST por minuto, y cada token {{ fact:api.read_limit }} lecturas y {{ fact:api.write_limit }} escrituras, con límites más altos en los planes mayores de Relaticle Cloud. Al superar un límite, la API responde `429` con un encabezado `Retry-After` que indica los segundos que debe esperar.

## Límites de uso por minuto

{{ fact:api.limits }}

Cada solicitud cuenta en dos de tres contadores: el del espacio de trabajo y uno de los contadores de su token. El contador del espacio de trabajo suma todos los tokens del espacio de trabajo. Cada token tiene un contador de lecturas para las solicitudes `GET` y los endpoints de filtro `POST /v1/{resource}/query`, y un contador de escrituras para cualquier otro `POST` y para cada `PUT`, `PATCH` y `DELETE`. Cuenta toda solicitud que pase las comprobaciones del token y del espacio de trabajo, incluso una que falle la validación. Un token que agotó sus escrituras puede seguir leyendo mientras al espacio de trabajo le queden solicitudes.

## Leer los encabezados

Cada respuesta a una solicitud que pasa esas comprobaciones lleva un contador:

```
x-ratelimit-limit: 300
x-ratelimit-remaining: 299
```

Los encabezados muestran el contador al que le quedan menos solicitudes. Suele ser el contador de lecturas o de escrituras del token, y el del espacio de trabajo cuando otros tokens ya gastaron la mayor parte.

## Manejar un 429

Una solicitud por encima de un límite devuelve:

```
HTTP/2 429
retry-after: 23
x-ratelimit-limit: 60
x-ratelimit-remaining: 0
x-ratelimit-reset: 1796382857

{"message": "Too Many Attempts."}
```

::::steps
1. Lea `Retry-After`, los segundos hasta que el contador se reinicia. `X-RateLimit-Reset` indica el mismo momento como marca de tiempo Unix.
2. Espere ese tiempo y vuelva a enviar la solicitud. No se escribió nada, así que una escritura repetida nunca se ejecuta dos veces.
3. Reparta un trabajo masivo en el tiempo en lugar de reintentar de inmediato. Cuando `X-RateLimit-Remaining` se acerque a `0`, vaya más despacio.
::::

Una consulta con filtro cuenta como lectura. Para obtener muchos registros con menos solicitudes, pida hasta {{ fact:api.max_page_size }} por página, como explica [Recorrer una lista por páginas](/es/developers/rest-api/pagination).

## Límites y lo que no puede hacer

| Límite | Detalle |
|---|---|
| Ventana | Un minuto, contado por espacio de trabajo y por token |
| Subir un límite | En Relaticle Cloud, un plan con mayor capacidad sube los tres contadores en el mismo factor |
| Instalaciones autoalojadas | La tabla muestra los límites de la instalación, iguales para cada espacio de trabajo |
| Comprobaciones fallidas | Una solicitud sin token válido (`401`) o fuera del espacio de trabajo del token (`403`) no cuenta |
| MCP server | Tiene su propio límite de {{ fact:mcp.limits }} solicitudes de herramientas por minuto por usuario, más alto en planes mayores y separado de estos |
| Créditos de IA | La API REST nunca los gasta |
