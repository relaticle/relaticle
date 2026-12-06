---
title: Conectar un agente de IA al MCP server
description: Con el MCP server de Relaticle, un agente de IA lee y cambia los registros de un espacio de trabajo, con la pantalla de consentimiento o un token.
order: 1
updated: "2026-12-04"
related: [docs/mcp/reference, help/ai-assistant/connect-claude-or-chatgpt, docs/mcp/any-mcp-client]
source: e732ee3c004a
---

El MCP server de Relaticle en `{{ fact:mcp.url }}` permite que un agente de IA busque, cree, actualice y elimine empresas, personas, oportunidades, tareas y notas de un espacio de trabajo. Claude, ChatGPT y Claude Code pueden iniciar sesión en la pantalla de consentimiento de Relaticle, y un cliente que envía un encabezado se conecta con un token de acceso personal.

## Elegir su cliente

| Cliente | Cómo inicia sesión | Configuración |
|---|---|---|
| Claude, Claude Desktop | Pantalla de consentimiento | [Conectar Claude o ChatGPT](/es/help/ai-assistant/connect-claude-or-chatgpt) |
| ChatGPT | Pantalla de consentimiento | [Conectar Claude o ChatGPT](/es/help/ai-assistant/connect-claude-or-chatgpt) |
| Claude Code | Pantalla de consentimiento o token | [Agregar Relaticle a Claude Code](/es/developers/mcp/claude-code) |
| Cursor | Token | [Agregar Relaticle a Cursor](/es/developers/mcp/cursor) |
| VS Code | Token | [Agregar Relaticle a VS Code](/es/developers/mcp/vs-code) |
| Un agente de Laravel para Slack o Telegram | Token | [Crear un agente de CRM con Laravel Agent Kit](/es/developers/mcp/laravel-agent-kit) |
| Cualquier otro cliente MCP | Token | [Agregar Relaticle a un cliente MCP con un token](/es/developers/mcp/any-mcp-client) |

La [referencia](/es/developers/mcp/reference) enumera cada herramienta, el lenguaje de filtros de las herramientas de lista, los recursos de esquema y los pasos de solución de problemas.

## Lo que puede hacer un agente

- Buscar en todos los tipos de registro y obtener un registro con sus relaciones
- Listar, crear, actualizar y eliminar empresas, personas, oportunidades, tareas y notas, incluidos sus atributos personalizados
- Vincular tareas y notas a empresas, personas y oportunidades
- Leer el esquema de cada tipo de registro, un resumen del espacio de trabajo y su actividad reciente
- Cargar un archivo en el contenido de texto enriquecido de un registro
- Leer, redactar y enviar correo, en una conexión que recibió acceso al correo

Las escrituras se aplican en cuanto llegan. La tarjeta de aprobación pertenece a Rela, el asistente de IA integrado, así que un cliente MCP depende de sus propias confirmaciones. Un correo enviado es la única excepción: primero se retiene, y usted puede cancelarlo en Relaticle o a través del agente. {{ fact:mcp.email }}

## Crear un token de acceso personal

Un token llega a un espacio de trabajo y actúa como usted, con su rol en ese espacio de trabajo y los permisos que marque.

::::steps
1. En Relaticle, abra el menú de su avatar y seleccione **Tokens de acceso**.
2. En **Crear token de acceso**, escriba un **Nombre del token** y elija el **Espacio de trabajo**.
3. Elija un **Vencimiento**. El predeterminado es **180 días**, y también se ofrece **Sin vencimiento**.
4. En **Permisos**, deje **Leer** marcado y marque **Crear**, **Actualizar** o **Eliminar** según lo que deba cambiar el agente. Marque **Leer correo**, **Redactar borradores de correo** o **Enviar correo** solo para un agente que administre correo.
5. Haga clic en **Crear** y copie el token de la ventana **Token de acceso**. Relaticle lo muestra una sola vez.
::::

El cliente envía el token como `Authorization: Bearer YOUR_TOKEN` en cada solicitud. Un token sin permisos de correo no ve las herramientas de correo, y una herramienta para la que el token no tiene permiso devuelve `Invalid ability provided.` La [referencia](/es/developers/mcp/reference) enumera cada herramienta.

## Iniciar sesión con OAuth

Los clientes compatibles con OAuth 2.1 solo necesitan la URL del servidor. Una solicitud sin token recibe HTTP 401 con un encabezado `WWW-Authenticate` cuyo `resource_metadata` indica la dirección de los metadatos del servidor. Para un servidor en la raíz del dominio, como `https://mcp.relaticle.com`, es `/.well-known/oauth-protected-resource`. Para un servidor en `/mcp`, es `/.well-known/oauth-protected-resource/mcp`. Los metadatos del servidor de autorización están en `/.well-known/oauth-authorization-server` en el mismo dominio en ambos casos.

- El cliente se registra mediante Dynamic Client Registration (RFC 7591) y usa PKCE con `S256`.
- El inicio de sesión acepta una lista fija de direcciones de retorno, que incluye Claude, ChatGPT y los clientes que escuchan en `localhost`, como Claude Code. Un cliente fuera de esa lista se conecta con un token.
- Un parámetro `resource` (RFC 8707) debe nombrar este servidor, o la solicitud se rechaza con `invalid_target`.
- En la pantalla de consentimiento usted elige un espacio de trabajo y hace clic en **Autorizar**. Para cambiar de espacio de trabajo más tarde, revoque el conector y conéctelo de nuevo. Un espacio de trabajo en pausa no se puede elegir hasta que vuelva a tener suscripción.
- La pantalla enumera lo que puede hacer el conector, y la lista sigue su rol en ese espacio de trabajo. Cada llamada a una herramienta vuelve a comprobar su rol, así que un cambio de rol se aplica a los conectores que agregó antes.
- Los tokens de acceso duran 30 días y los de actualización 90 días. Los clientes los renuevan en segundo plano.

Los conectores aparecen en **Tokens de acceso**, **Conectores de IA**, donde **Revocar** corta su acceso de inmediato. [Conectar Claude o ChatGPT](/es/help/ai-assistant/connect-claude-or-chatgpt) recorre la pantalla de consentimiento y la revocación.

## Instalaciones autoalojadas

Una instalación autoalojada sirve el MCP server en `/mcp` en su propio dominio, como `https://crm.example.com/mcp`. Con `MCP_DOMAIN` definido, lo sirve en la raíz de ese dominio. Use esa URL en lugar de `https://mcp.relaticle.com` en los ejemplos de código de estas páginas.

## Límites y lo que no puede hacer

| Límite | Detalle |
|---|---|
| Espacios de trabajo | Uno por token o conector |
| Revisión antes de escribir | Ninguna en Relaticle. Los cambios se aplican directamente |
| Solicitudes | {{ fact:mcp.limits }} solicitudes de herramientas MCP por minuto por usuario. En Relaticle Cloud, los planes con límites de API más altos lo elevan en el mismo factor |
| Límites de la API REST | No se aplican. El MCP server tiene su propio límite |
| Reuniones | No disponibles por MCP |
| Créditos de IA | Nunca se gastan. Los créditos son solo para Rela |
