---
title: Agregar Relaticle a un cliente MCP con un token
description: Conecte cualquier cliente MCP a Relaticle por Streamable HTTP enviando un token de acceso personal como token bearer, y pruebe la conexión con curl.
order: 5
updated: "2026-12-04"
related: [docs/mcp/overview, docs/mcp/reference, docs/rest-api/overview]
source: 5a42312ed38a
---

Apunte el cliente a `https://mcp.relaticle.com` por Streamable HTTP y envíe un token de acceso personal como `Authorization: Bearer YOUR_TOKEN` en cada solicitud. El token llega al único espacio de trabajo que eligió al crearlo, con los permisos que marcó.

## Datos de conexión

| Dato | Valor |
|---|---|
| URL | `https://mcp.relaticle.com`, o `/mcp` en su propio dominio en una instalación autoalojada |
| Transporte | Streamable HTTP. Algunos clientes lo llaman `http` o `streamable-http` |
| Encabezado | `Authorization: Bearer YOUR_TOKEN` |
| Sesiones | No son necesarias. Cada solicitud es independiente |

## Conectar y probar

::::steps
1. Cree un token para el espacio de trabajo, como describe [Crear un token de acceso personal](/es/developers/mcp#crear-un-token-de-acceso-personal), con los permisos que necesita el agente.
2. Escriba la URL y el encabezado en la configuración MCP de su cliente. Guarde el token en una variable de entorno o en el almacén de secretos del cliente, no en un archivo compartido.
3. Pruebe el token desde una terminal. Esta solicitud enumera las herramientas a las que llega:

   ```bash
   curl https://mcp.relaticle.com \
     -H 'Content-Type: application/json' \
     -H 'Accept: application/json, text/event-stream' \
     -H "Authorization: Bearer $RELATICLE_TOKEN" \
     -d '{"jsonrpc":"2.0","id":1,"method":"tools/list"}'
   ```

4. Lea la respuesta. Un token válido devuelve una lista `tools`, de {{ fact:mcp.tool_count_without_email }} herramientas para un token sin permisos de correo.
::::

Un token incorrecto, vencido o eliminado devuelve HTTP 401 con `{"message":"Unauthenticated."}` y un encabezado `WWW-Authenticate` que apunta a los metadatos de OAuth del servidor. Una herramienta para la que el token no tiene permiso devuelve `Invalid ability provided.` como resultado de error.

## Clientes que solo inician sesión con OAuth

Un cliente que no puede enviar un encabezado necesita el inicio de sesión con OAuth de Relaticle. Funciona cuando el cliente admite Dynamic Client Registration y vuelve a una dirección que Relaticle acepta, como `localhost`. [Iniciar sesión con OAuth](/es/developers/mcp#iniciar-sesión-con-oauth) da los detalles.

## Límites y lo que no puede hacer

| Límite | Detalle |
|---|---|
| Espacios de trabajo | Uno por token |
| Vigencia del token | Usted elige de 1 día a 1 año, o sin vencimiento. El predeterminado es 180 días |
| Revisión antes de escribir | Ninguna en Relaticle. Los cambios se aplican en cuanto el cliente llama a una herramienta |
| Solicitudes | 120 solicitudes de herramientas MCP por minuto por usuario |
| Transportes | Solo Streamable HTTP. Relaticle no ejecuta un servidor stdio local |
