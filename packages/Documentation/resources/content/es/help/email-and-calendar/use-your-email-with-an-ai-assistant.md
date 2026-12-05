---
title: Use su correo con un asistente de IA
description: Rela, el asistente de IA integrado, y Claude o ChatGPT leen el correo que usted ve, guardan borradores y envían. Usted aprueba cada envío o puede cancelarlo.
order: 9
updated: "2026-12-05"
related: [help/email-and-calendar/choose-who-sees-your-email, help/ai-assistant/connect-claude-or-chatgpt, help/ai-assistant/approve-what-the-assistant-changes, help/workspace/manage-members-and-roles]
source: 5b6a4f475bfb
---

Rela, el asistente de IA integrado, lee, redacta y envía correo desde su buzón conectado, y nada sale hasta que usted hace clic en **Enviar correo electrónico** en su tarjeta. Claude o ChatGPT obtienen lo mismo cuando los conecta con acceso al correo, y un correo que envían espera al menos {{ fact:email.assistant_hold_minutes }} minutos para que usted pueda cancelarlo.

:::who
Enviar: {{ fact:roles.can.email.agent_send }} Todos los roles pueden leer y guardar borradores.
:::

::::steps
1. Conecte un buzón. Consulte [Conecte su cuenta de Google](/es/help/email-and-calendar/connect-your-google-account).
2. Pregunte a Rela, por ejemplo "¿qué dijo Lena sobre las tarifas del cuarto trimestre?", "redacta una respuesta que confirme el jueves" o "envíale a Lena la nueva lista de precios".
3. Para un borrador, revise la tarjeta y haga clic en **Aprobar**. El borrador va a **Borradores** en **Correos**.
4. Para un envío, revise la tarjeta: el buzón, cada destinatario, el asunto, el mensaje y su firma. Haga clic en **Enviar correo electrónico** o en **No enviar**.
5. Aparece "Correo electrónico en cola" con **Deshacer** durante {{ fact:email.undo_seconds }} segundos. Luego se envía desde su propio buzón según lo permitan sus límites de envío.
::::

Cada correo tiene su propia tarjeta y su propio clic. Cuando Rela propone un correo junto con otros cambios, aprobar el plan guarda los otros cambios, y el correo lo espera en su tarjeta. El atajo de teclado nunca envía uno. Enviar un borrador guardado, cancelar, reprogramar y volver a enviar un correo fallido funcionan igual.

## Conecte Claude o ChatGPT con acceso al correo

1. Si el asistente ya está conectado sin acceso al correo, abra **Tokens de acceso** desde el menú de su avatar, búsquelo en **Conectores de IA** y haga clic en **Revocar**.
2. Agregue Relaticle al asistente de nuevo, como explica [Conectar Claude o ChatGPT con Relaticle](/es/help/ai-assistant/connect-claude-or-chatgpt).
3. En la pantalla de consentimiento, elija el espacio de trabajo y lea lo que el asistente podrá hacer. Su rol define la lista: **Leer el correo que usted puede ver en este espacio de trabajo**, **Guardar borradores de correo para que usted los revise** y **Enviar correo en su nombre, tras una espera que puede cancelar**.
4. Haga clic en **Autorizar**.

Un conector obtiene todo lo de esa lista. Para darle menos a un asistente, use un token de acceso: marque **Leer correo**, **Redactar borradores de correo** o **Enviar correo** al crearlo, o haga clic en el icono **Permisos** de un token para cambiarlos después.

Cuando un asistente conectado envía, usted recibe una notificación como "Claude puso un correo electrónico en cola", con el asunto y los destinatarios. Haga clic en **Cancelar envío** allí, o cancélelo en **Correos**, **Bandeja de salida**. Sale no antes de {{ fact:email.assistant_hold_minutes }} minutos después, desde un buzón que usted mismo conectó, nunca desde el de otro miembro.

## Qué puede leer el asistente

| Nivel de uso compartido | Qué obtiene el asistente |
|---|---|
| Su propio correo | Todo, incluidos los destinatarios en CCO, salvo que una lista de bloqueo lo oculte |
| **Acceso completo** | El remitente, los destinatarios en Para y CC, el asunto, el texto del mensaje y los nombres de los archivos adjuntos |
| **Asunto y participantes** | El remitente, los destinatarios en Para, el asunto y la hora |
| **Solo participantes** | El remitente, los destinatarios en Para y la hora |
| **Privado** | Nada, salvo que su propietario le comparta el correo por su nombre |

Sus propios borradores y el correo que tiene esperando para enviarse también aparecen. Las conversaciones internas de otros miembros siguen ocultas, y pedir el correo de una empresa o persona protegida o bloqueada no devuelve nada para ese registro. Cuando un correo muestra menos de lo que necesita, consulte [Solicite acceso a un correo de otro miembro](/es/help/email-and-calendar/request-access-to-an-email).

## Límites y lo que no puede hacer

| Límite | Detalle |
|---|---|
| Destinatarios | Hasta {{ fact:mcp.email_max_recipients }} por correo entre Para, CC y CCO |
| Mensaje que escribe | Hasta {{ fact:email.assistant_max_body }} caracteres, en texto plano o Markdown. Sin imágenes ni archivos adjuntos. Se agrega su firma predeterminada salvo que la omita |
| Mensaje que lee | Se corta después de {{ fact:email.assistant_body_limit }} caracteres, y se avisa al asistente. Nunca lee el contenido de un archivo adjunto |
| Espera | Al menos {{ fact:email.assistant_hold_minutes }} minutos para Claude, ChatGPT u otro asistente conectado. Rela no tiene espera, porque usted aprueba cada correo en su tarjeta |
| Correos en espera | Los asistentes que conecta comparten un cupo de {{ fact:mcp.email_max_due }} de sus correos programados para las próximas {{ fact:mcp.email_due_window_hours }} horas. Por encima de eso, se le pide al asistente que espere |
| Cambios de rol | Si pasa a Lector antes de la hora de envío de un correo en espera, no se envía |
| Desactivarlo | Haga clic en **Revocar** en un conector o elimine el token. El correo que aún esperaba no se envía: queda en la **Bandeja de salida** en **Fallidos**, y **Reintentar** lo envía en su nombre. Desmarcar las casillas de correo de un token solo detiene las solicitudes nuevas, así que cancele en la **Bandeja de salida** lo que ya puso en cola |

El texto de los correos viene de remitentes externos, y un asistente actúa según lo que lee. Dé permiso de envío solo a un asistente de confianza, y cancele lo que usted no haya pedido.
