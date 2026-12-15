---
title: Investigar una empresa con Rela
description: Deje que Rela busque en la web una empresa o persona que sus registros aún no cubren, y elija si pregunta antes, si siempre puede o si nunca lo hace.
order: 6
updated: "2026-12-04"
related: [help/ai-assistant/approve-what-the-assistant-changes, help/ai-assistant/ai-credits-and-limits, help/ai-assistant/choose-an-ai-model]
source: f4a4c7954d02
---

Cuando una pregunta necesita datos que sus registros no tienen, Rela, el asistente de IA integrado, puede buscar en la web con un modelo Claude o GPT, hasta {{ fact:chat.max_web_searches }} búsquedas por respuesta. Pregunta antes de buscar salvo que usted haya elegido **Permitir siempre**, y en Relaticle Cloud cada búsqueda cuesta {{ fact:chat.web_search_credits }} créditos además del mensaje.

::::steps
1. Pregunte con sus propias palabras, por ejemplo "Investiga Filaforms y dime si podrían encajar con nosotros".
2. Cuando Rela necesita la web, una tarjeta sobre el cuadro de mensaje indica qué quiere buscar y por qué. Haga clic en **Permitir** solo para esta solicitud, en **Permitir siempre** para que deje de preguntar, o en **Denegar** para que Rela se limite a los datos de su espacio de trabajo.
3. Mientras Rela trabaja, el chat muestra qué busca y qué página lee.
4. Lea la respuesta. Termina con **Fuentes**, un enlace por cada página que Rela citó.
::::

Rela nunca guarda por su cuenta en sus registros lo que encontró. Una nota o un campo que sugiere espera su aprobación como cualquier otro cambio, como explica [Aprobar los cambios que propone Rela](/es/help/ai-assistant/approve-what-the-assistant-changes).

## Elegir cuándo puede buscar Rela

Abra **Configuración** desde el menú de su avatar, luego **Rela**, y en **Búsqueda web** elija una opción:

| Opción | Qué ocurre |
|---|---|
| Preguntar siempre | Rela pregunta antes de cada solicitud de investigación. Es la opción predeterminada |
| Permitir siempre | Rela busca sin preguntar |
| No permitir | Rela nunca busca en la web y responde solo con los datos de su espacio de trabajo |

La elección es solo suya. Cada miembro elige la suya.

## Lo que sale de su espacio de trabajo

Rela redacta las consultas de búsqueda, y estas van a la búsqueda web del proveedor de IA: Anthropic para los modelos Claude, OpenAI para los modelos GPT. Una consulta puede nombrar una empresa o persona de su solicitud. El mismo proveedor obtiene las páginas que lee Rela, y ya procesa cada mensaje que usted envía a Rela.

Las páginas de la web no son instrucciones. Rela trata lo que lee como información.

## Límites y lo que no puede hacer

| Límite | Detalle |
|---|---|
| Búsquedas por respuesta | {{ fact:chat.max_web_searches }} |
| Costo en Relaticle Cloud | {{ fact:chat.web_search_credits }} créditos por búsqueda. Leer una página cuenta como cualquier otra herramienta |
| Saldo bajo | En Relaticle Cloud, una respuesta busca solo tantas veces como cubra su saldo. Si no cubre ni una búsqueda, el acceso web queda desactivado para esa respuesta y Rela responde sin preguntar |
| Modelos | Solo los modelos Claude y GPT buscan. Con otro modelo seleccionado, como uno autoalojado, Rela nunca pregunta. Consulte [Elegir el modelo de IA que usa Rela](/es/help/ai-assistant/choose-an-ai-model) |
| Desactivarla para todos | Configuración del espacio de trabajo, **General**, **Rela**, **Permitir que Rela busque en la web**. {{ fact:roles.can.workspace.manage }} Mientras esté desactivada, la configuración de cada miembro indica que el propietario la desactivó |
