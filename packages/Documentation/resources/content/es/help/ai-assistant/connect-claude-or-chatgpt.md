---
title: Conectar Claude o ChatGPT con Relaticle
description: Agregue Relaticle a Claude o ChatGPT, autorice un espacio de trabajo en la pantalla de consentimiento y su asistente podrá leer y cambiar registros.
order: 5
updated: "2026-12-25"
related: [docs/mcp/overview, help/ai-assistant/ask-questions-about-your-data, help/ai-assistant/ai-credits-and-limits]
source: '231473800076'
---

Agregue Relaticle a Claude como conector personalizado en `{{ fact:mcp.url }}`, o agréguelo a ChatGPT, y luego autorice un espacio de trabajo en la pantalla de consentimiento de Relaticle. El conector actúa como usted en ese espacio de trabajo y cambia registros directamente, sin tarjeta de aprobación, y nunca gasta créditos de IA.

## Claude y Claude Desktop

Claude en la web y la aplicación Claude Desktop comparten los mismos conectores.

::::steps
1. En Claude, abra el **Connectors directory**, seleccione **Add** y luego **Add custom connector**.
2. Escriba `Relaticle` como nombre y `{{ fact:mcp.url }}` como URL. Haga clic en **Continue** y luego en **Add**.
3. Haga clic en **Connect**. Claude abre la pantalla de consentimiento de Relaticle, donde inicia sesión si aún no lo ha hecho.
4. Si pertenece a varios espacios de trabajo, elija primero uno en **¿Qué espacio de trabajo?** y luego haga clic en **Autorizar**.
::::

En un plan Team o Enterprise de Claude, un propietario agrega el conector en **Organization settings > Connectors**, y después cada miembro hace clic en **Connect**. El archivo `claude_desktop_config.json` de Claude Desktop es para servidores locales, así que agregue Relaticle como conector, como describe la guía de Anthropic para [agregar un conector por URL](https://claude.com/docs/connectors/custom/add-unlisted).

## ChatGPT

::::steps
1. {{ fact:mcp.chatgpt_install }}
2. Haga clic en **Connect**. ChatGPT abre la pantalla de consentimiento de Relaticle, donde inicia sesión si aún no lo ha hecho.
3. Si pertenece a varios espacios de trabajo, elija primero uno en **¿Qué espacio de trabajo?** y luego haga clic en **Autorizar**.
4. En un chat, mencione **@Relaticle** o elíjalo desde **+**, y luego pregunte, por ejemplo "¿qué hay en mi pipeline este mes?".
::::

## Lo que concede la pantalla de consentimiento

La pantalla muestra lo que podrá hacer el conector, y la lista sigue su rol en el espacio de trabajo que elija: leer y buscar registros, crearlos, actualizarlos y eliminarlos y, donde el correo está activo, leer, redactar y enviar correos. No puede acceder a sus otros espacios de trabajo, a los miembros del espacio de trabajo, a la facturación ni a la configuración de su cuenta.

## Ver y revocar conexiones

::::steps
1. Abra **Tokens de acceso** desde el menú de su avatar.
2. Busque el asistente en **Conectores de IA**. Cada fila muestra el espacio de trabajo al que está vinculado y sus tokens activos.
3. Haga clic en **Revocar** y luego en **Confirmar**.
::::

![La lista Conectores de IA con Claude y ChatGPT vinculados a Northwind, un token activo cada uno y un botón de revocar en cada fila](/help-assets/ai-assistant/connect-claude-or-chatgpt-1.png)

Revocar corta el acceso del asistente de inmediato. Los correos que dejó en cola y que aún no se enviaron pasan a la bandeja de salida en **Fallidos**, donde puede enviarlos usted mismo con **Reintentar**. Puede volver a conectarlo en cualquier momento.

## Límites y lo que no puede hacer

| Límite | Detalle |
|---|---|
| Espacios de trabajo | Uno por conector. Para cambiarlo, revóquelo y vuelva a conectarlo |
| Espacios de trabajo pausados | No se pueden elegir en la pantalla de consentimiento hasta que el espacio de trabajo tenga de nuevo una suscripción |
| Revisión antes de escribir | Ninguna en Relaticle. Los cambios se aplican directamente, así que confíe en las confirmaciones de su asistente |
| Créditos de IA | Su asistente no gasta ninguno. Un [texto de IA en una secuencia](/es/help/sequences/create-a-sequence#deje-que-la-ia-escriba-una-parte-del-correo) usa 1 crédito, incluso cuando su asistente inscribió a la persona |
| Mantener la sesión | El acceso se renueva en segundo plano. Solo verá la pantalla de consentimiento de nuevo si revoca y vuelve a conectar, o tras {{ fact:mcp.refresh_token_days }} días sin uso |
| Otras herramientas de IA | Cualquier cliente del MCP server puede usar la misma URL, con un token de acceso personal si no tiene este flujo de inicio de sesión. Consulte [Agregar Relaticle a Claude Code](/es/developers/mcp/claude-code), [Agregar Relaticle a Cursor](/es/developers/mcp/cursor), [Agregar Relaticle a VS Code](/es/developers/mcp/vs-code) y [Agregar Relaticle a un cliente MCP con un token](/es/developers/mcp/any-mcp-client). La [guía del MCP server](/es/developers/mcp) cubre las instalaciones autoalojadas |
