---
title: Autenticar solicitudes a la API REST
description: Envíe un token de acceso personal como token Bearer en cada solicitud a la API REST. El token llega a un espacio de trabajo, con los permisos que marcó.
order: 2
updated: "2026-12-06"
related: [docs/rest-api/overview, docs/rest-api/errors, docs/mcp/any-mcp-client]
source: 4a64ad316940
---

Envíe un token de acceso personal en cada solicitud a la API REST como `Authorization: Bearer YOUR_TOKEN`. El token llega al único espacio de trabajo que eligió al crearlo, y solo a los endpoints que sus permisos permiten.

:::who
Cada miembro de un espacio de trabajo puede crear un token para él, y el token actúa con el rol de ese miembro. El formulario ofrece **Crear**, **Actualizar** y **Eliminar** solo a un rol que puede cambiar registros. {{ fact:roles.can.records.create }}
:::

## Crear un token

El mismo token sirve para la API REST y el [servidor MCP](/es/developers/mcp).

::::steps
1. En Relaticle, abra el menú de su avatar y seleccione **Tokens de acceso**.
2. En **Crear token de acceso**, escriba un **Nombre del token** y elija el **Espacio de trabajo**.
3. Elija un **Vencimiento**. El valor predeterminado es **180 días**, y también se ofrece **Sin vencimiento**.
4. En **Permisos**, deje marcado **Leer** y marque **Crear**, **Actualizar** o **Eliminar** según las escrituras que haga su integración. Marque **Leer correo**, **Redactar borradores de correo** o **Enviar correo** solo para un agente MCP que administre correo.
5. Haga clic en **Crear** y copie el token de la ventana **Token de acceso**. Relaticle lo muestra una sola vez.
::::

## Probar la autenticación

Compruebe el token con `GET /v1/user`, que devuelve el miembro con el que actúa:

```bash
curl https://api.relaticle.com/v1/user \
  -H "Authorization: Bearer YOUR_TOKEN" \
  -H "Accept: application/json"
```

Un token válido devuelve `200` con su nombre y su correo. Un token ausente, incorrecto, vencido o eliminado devuelve `401` con `{"message":"Unauthenticated."}`. Guarde el token en una variable de entorno o en un almacén de secretos, nunca en código que comparta.

## Permisos del token de acceso

Cada endpoint necesita un permiso, que casi siempre sigue el método HTTP. Un token sin él recibe `403` con `{"message":"Invalid ability provided."}`.

| Permiso | Permite |
|---|---|
| **Leer** | Solicitudes `GET` y los endpoints de filtro `POST /v1/{resource}/query` |
| **Crear** | Solicitudes `POST` que crean un registro |
| **Actualizar** | Solicitudes `PUT` y `PATCH` |
| **Eliminar** | Solicitudes `DELETE` |

Un upsert, `POST /v1/people/upsert` o `POST /v1/companies/upsert`, necesita **Crear** y **Actualizar**. Los tres permisos de correo, **Leer correo**, **Redactar borradores de correo** y **Enviar correo**, solo se aplican al [MCP server](/es/developers/mcp), porque la API REST no tiene endpoints de correo.

## Administrar sus tokens

**Administrar tokens de acceso**, debajo del formulario, lista cada token con su espacio de trabajo, sus permisos, su vencimiento y su último uso. Cada fila tiene dos botones:

- El botón del candado, **Editar permisos**, abre los permisos del token. Marque o desmarque los que quiera y haga clic en **Enviar**. El cambio se aplica a la siguiente solicitud.
- El botón de eliminar, y después **Borrar** en la confirmación, revocan el token al instante.

El espacio de trabajo y el vencimiento de un token no se pueden cambiar. Cree un token nuevo y elimine el anterior.

## Límites y lo que no puede hacer

| Límite | Detalle |
|---|---|
| Espacios de trabajo | Uno por token. Un miembro de varios espacios de trabajo crea un token para cada uno |
| Vencimiento | De 1 día a 1 año, o sin vencimiento. El valor predeterminado es 180 días |
| Se muestra una vez | Relaticle solo guarda un hash. Un token perdido se reemplaza, no se recupera |
| Rol | El token nunca hace más de lo que permite su rol. Un cambio de rol se aplica a los tokens existentes |
| Salir de un espacio de trabajo | Sus tokens dejan de funcionar con `403` |
