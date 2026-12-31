---
title: Preguntar a Rela sobre los datos de su CRM
description: Pregunte a Rela con sus propias palabras sobre empresas, personas, oportunidades, tareas y notas. Cada respuesta enlaza los registros que nombra.
order: 1
updated: "2026-12-04"
related: [help/ai-assistant/approve-what-the-assistant-changes, help/ai-assistant/ai-credits-and-limits, help/getting-started/find-anything-with-search-and-filters]
source: 55d70edaf943
---

Rela, el asistente de IA integrado, responde preguntas en lenguaje sencillo sobre sus empresas, personas, oportunidades, tareas y notas, y enlaza cada registro que nombra. Escriba en **Pregunte lo que quiera...** en la página de inicio o haga clic en **Preguntar a Rela** en la barra superior, con hasta 5.000 caracteres y un archivo de hasta {{ fact:chat.max_attachment_size }} por mensaje.

::::steps
1. Abra **Inicio** y escriba en **Pregunte lo que quiera...**, o haga clic en **Preguntar a Rela** en la barra superior para abrir el chat sobre la página en la que está.
2. Haga su pregunta con palabras sencillas, por ejemplo qué oportunidades cierran este mes.
3. Para compartir un archivo, haga clic en **Adjunte un archivo CSV, TXT o MD**.
4. Envíe el mensaje. Rela responde en el chat y enlaza cada registro que menciona.
::::

![El cuadro de mensaje en Inicio con una pregunta sobre las oportunidades que cierran este mes, lista para enviar, sobre el botón de adjuntar, el selector de modelo en Auto y el botón de enviar](/help-assets/ai-assistant/ask-questions-about-your-data-1.png)

Escriba **@** para mencionar un registro. Las empresas, personas, oportunidades, tareas y notas aparecen mientras escribe, y Rela lee el que usted elija.

## Lo que Rela puede responder

- **Encontrar registros.** Busca como usted y enlaza cada registro que menciona.
- **Resúmenes.** Un resumen de una empresa y todo lo vinculado a ella, o una vista general del espacio de trabajo.
- **Cifras del pipeline.** Cantidades y totales por etapa o por empresa, tomados directamente de sus oportunidades.
- **Miembros.** Quién está en el espacio de trabajo, para que pueda asignar trabajo.
- **Archivos.** Las filas de un CSV se convierten en registros propuestos, {{ fact:chat.attachment_rows }} por respuesta. Para el resto de un archivo de personas o empresas, Rela enlaza el asistente de importación.

Cuando abre el chat desde la página de un registro, una etiqueta sobre el cuadro de mensaje nombra ese registro y Rela lo toma como contexto. Descarte la etiqueta para dejar el registro fuera.

## Administrar sus conversaciones

Cada chat se guarda y recibe un título a partir de su primer intercambio. En el grupo **Chats** de la barra lateral, el menú de una fila ofrece **Renombrar chat** y **Eliminar chat**, y **Todos los chats** abre una lista con búsqueda. Haga clic en **Nuevo chat** o pulse `n` para empezar otro.

Debajo de cada respuesta puede copiarla, regenerarla o calificarla con un pulgar arriba o abajo. Pase el cursor sobre un mensaje que envió y haga clic en **Editar mensaje** para cambiarlo: la conversación continúa desde ese punto.

## Límites y lo que no puede hacer

| Límite | Detalle |
|---|---|
| Longitud del mensaje | 5.000 caracteres |
| Archivos | Un archivo CSV, TXT o MD por mensaje, de hasta {{ fact:chat.max_attachment_size }} |
| Texto de un archivo TXT o MD | Rela lee los primeros {{ fact:chat.text_file_limit }} de cada archivo. Un chat admite hasta {{ fact:chat.conversation_text_limit }} de texto adjunto; después, inicie un chat nuevo para adjuntar más |
| Filas propuestas desde un CSV | {{ fact:chat.attachment_rows }} por respuesta, con un enlace al asistente de importación para el resto de un archivo de personas o empresas |
| Tiempo de respuesta | Una respuesta se detiene a los {{ fact:chat.reply_timeout }} segundos y lo indica. Pida una respuesta más corta o por partes. Los cambios que Rela ya propuso siguen en su tarjeta |
| Velocidad de envío | El espacio de trabajo comparte un límite por minuto. Si lo supera, el chat muestra **Envío demasiado rápido** con una cuenta regresiva y envía su mensaje por sí solo |
| Cambios | Cada creación, actualización o eliminación espera su aprobación, como explica [Aprobar los cambios que propone Rela](/es/help/ai-assistant/approve-what-the-assistant-changes) |
| Exportaciones | Rela no puede exportar registros a un archivo. Enlaza la página que sí puede |
