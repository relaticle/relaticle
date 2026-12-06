---
title: Agregar Relaticle a Cursor
description: Agregue el MCP server de Relaticle a Cursor en .cursor/mcp.json, con un encabezado que lee su token de acceso personal desde una variable de entorno.
order: 3
updated: "2026-12-04"
related: [docs/mcp/overview, docs/mcp/reference, docs/mcp/vs-code]
source: fc2cc02078cb
---

Agregue Relaticle a `.cursor/mcp.json` con la URL `{{ fact:mcp.url }}` y un encabezado `Authorization` que lea un token de acceso personal desde su entorno. Cursor carga las herramientas de Relaticle en cuanto usted aprueba el servidor nuevo.

## Agregar el servidor

::::steps
1. Cree un token para el espacio de trabajo, como describe [Crear un token de acceso personal](/es/developers/mcp#crear-un-token-de-acceso-personal), con los permisos que necesita el agente.
2. Guárdelo en una variable de entorno en el perfil de su shell, para que Cursor pueda leerlo:

   ```bash
   export RELATICLE_TOKEN=your-token
   ```

3. Cree `.cursor/mcp.json` en su proyecto, o `~/.cursor/mcp.json` para usar Relaticle en todos sus proyectos:

   ```json
   {
     "mcpServers": {
       "relaticle": {
         "url": "https://mcp.relaticle.com",
         "headers": {
           "Authorization": "Bearer ${env:RELATICLE_TOKEN}"
         }
       }
     }
   }
   ```

4. Apruebe el servidor cuando Cursor lo pida. Desde la terminal, `cursor-agent mcp enable relaticle` lo aprueba.
5. Compruebe la conexión con `cursor-agent mcp list`. Muestra `relaticle: ready`, y `cursor-agent mcp list-tools relaticle` enumera las herramientas.
::::

Cursor resuelve `${env:NAME}` en `url` y `headers`. Un servidor remoto no puede leer un `envFile`, así que la variable debe estar definida en el entorno desde el que se inicia Cursor. Cuando el token es incorrecto o venció, `cursor-agent mcp list` muestra `relaticle: requires_authentication`.

## Iniciar sesión desde la CLI de Cursor

La CLI de Cursor puede iniciar sesión en la pantalla de consentimiento de Relaticle en lugar de usar un token. Omita `headers` y ejecute `cursor-agent mcp login relaticle`. El navegador abre **Autorizar a Cursor**, donde elige el espacio de trabajo y hace clic en **Autorizar**.

## Límites y lo que no puede hacer

| Límite | Detalle |
|---|---|
| Espacios de trabajo | Uno por token o inicio de sesión. Agregue una segunda entrada con otro nombre y token para llegar a otro espacio de trabajo |
| Revisión antes de escribir | Ninguna en Relaticle. Los cambios se aplican en cuanto Cursor llama a una herramienta |
| Permisos del token | Una herramienta para la que el token no tiene permiso devuelve `Invalid ability provided.` |
| Solicitudes | {{ fact:mcp.limits }} solicitudes de herramientas MCP por minuto por usuario |
| Proyectos compartidos | Mantenga el token en la variable de entorno. Un token escrito en `.cursor/mcp.json` viaja con el archivo |
| Instalaciones autoalojadas | Use la URL de su instalación, como `https://crm.example.com/mcp` |
