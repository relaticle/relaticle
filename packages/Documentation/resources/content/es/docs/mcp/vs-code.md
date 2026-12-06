---
title: Agregar Relaticle a VS Code
description: Agregue el MCP server de Relaticle a VS Code para Copilot, con un encabezado que lee su token de acceso personal desde una variable de entorno de su equipo.
order: 4
updated: "2026-12-04"
related: [docs/mcp/overview, docs/mcp/reference, docs/mcp/cursor]
source: 22547f403835
---

En VS Code, ejecute **MCP: Add Server**, elija **HTTP**, escriba `{{ fact:mcp.url }}` y guárdelo en **Copilot Global**; luego agregue un encabezado `Authorization` que lea un token de acceso personal desde su entorno. Copilot podrá usar entonces las herramientas de Relaticle en cualquier proyecto que abra en ese equipo.

## Agregar el servidor

::::steps
1. Cree un token para el espacio de trabajo, como describe [Crear un token de acceso personal](/es/developers/mcp#crear-un-token-de-acceso-personal), con los permisos que necesita el agente.
2. Guárdelo en una variable de entorno en el equipo donde se ejecuta VS Code, por ejemplo en el perfil de su shell:

   ```bash
   export RELATICLE_TOKEN=your-token
   ```

3. En la vista de chat, seleccione **Copilot** en el desplegable **Session Target**.
4. Abra la paleta de comandos y ejecute **MCP: Add Server**. Elija **HTTP** y escriba `{{ fact:mcp.url }}`.
5. Escriba `relaticle` como ID del servidor y luego seleccione **Global** y **Copilot Global**. Si no aparece **Copilot Global**, revise los [requisitos del harness de Copilot](https://code.visualstudio.com/docs/agents/run/agent-harnesses#_copilot): debe haber iniciado sesión en GitHub con acceso a Copilot, y una política de la organización puede restringir la opción.
6. En el formulario de configuración del servidor, agregue el encabezado `Authorization` con el valor `Bearer ${RELATICLE_TOKEN}`. Apruebe el servidor cuando VS Code le pregunte si confía en él.
::::

La entrada guardada en `~/.copilot/mcp-config.json` se ve así:

```json
{
  "mcpServers": {
    "relaticle": {
      "type": "http",
      "url": "https://mcp.relaticle.com",
      "headers": {
        "Authorization": "Bearer ${RELATICLE_TOKEN}"
      },
      "tools": ["*"]
    }
  }
}
```

`"tools": ["*"]` pone a disposición cada herramienta de Relaticle, y Copilot sigue preguntando antes de ejecutar una. Para comprobar la conexión, pídale a Copilot algo que solo Relaticle pueda responder, como "usa Relaticle para listar mis empresas", y despliegue la llamada a la herramienta en la respuesta.

## Compartir el servidor con un workspace

Para que todos los que abran un repositorio tengan el mismo servidor, ponga la misma entrada `mcpServers` en `.mcp.json` en la raíz del workspace y confírmela en el repositorio. Cada persona define `RELATICLE_TOKEN` con su propio token. VS Code ofrece este archivo en **MCP: Add Server** mientras la configuración `chat.mcp.workspaceRootConfig.enabled` esté activada.

## Límites y lo que no puede hacer

| Límite | Detalle |
|---|---|
| Espacios de trabajo | Uno por token. Agregue una segunda entrada con otro nombre y token para llegar a otro espacio de trabajo |
| Revisión antes de escribir | Ninguna en Relaticle. Los cambios se aplican en cuanto Copilot llama a una herramienta |
| Permisos del token | Una herramienta para la que el token no tiene permiso devuelve `Invalid ability provided.` |
| Solicitudes | {{ fact:mcp.limits }} solicitudes de herramientas MCP por minuto por usuario |
| Formato de la variable | Escriba `${RELATICLE_TOKEN}` con llaves. VS Code lee un `$RELATICLE_TOKEN` sin llaves como texto |
| Configuraciones anteriores | `.vscode/mcp.json` con un objeto `servers` pertenece al Local harness de VS Code, que VS Code elimina en febrero de 2027 |
| Instalaciones autoalojadas | Use la URL de su instalación, como `https://crm.example.com/mcp` |
