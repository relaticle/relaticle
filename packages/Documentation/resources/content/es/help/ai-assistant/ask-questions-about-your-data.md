---
title: Preguntar al asistente sobre sus datos
description: Converse con su CRM en lenguaje natural. Busque registros, resuma su pipeline y obtenga respuestas rápidas.
order: 1
updated: "2026-10-05"
related: [help/ai-assistant/approve-what-the-assistant-changes, help/ai-assistant/ai-credits-and-limits, help/getting-started/find-anything-with-search-and-filters]
source: 888ac20ed301
---

El asistente lee las empresas, personas, oportunidades, tareas y notas de su
espacio de trabajo, así que puede hacer preguntas en lugar de recorrer listas:
"¿qué oportunidades se cierran este mes?", "resuma todo lo que sabemos de
Acme", "¿cuál es el valor total del pipeline por etapa?".

Hay tres formas de empezar:

- La página **Inicio** es un chat. Escriba en **Pregunte lo que quiera...** y envíe.
- Haga clic en **Preguntar a Rela** en la barra superior para abrir el panel de
  chat sobre la página en la que esté.
- Elija cualquier conversación anterior en **Chats** en la barra lateral, o
  presione `n` para una nueva.

![Una conversación de chat que responde "which deals are closing this month" con una lista de oportunidades y una tabla del valor del pipeline por etapa](/help-assets/ai-assistant/ask-questions-about-your-data-1.png)

## Apunte a registros concretos

Escriba **@** en el cuadro de mensaje para mencionar un registro. Las personas,
empresas, oportunidades, tareas y notas aparecen mientras escribe. Un registro
mencionado se pasa directamente al asistente, así que "¿cuál es el estado de
@Q1 Enterprise Deal?" no necesita más explicación.

Cuando abre el panel de chat desde la página de un registro, el asistente ya
sabe qué registro está viendo. Una pequeña etiqueta de contexto sobre el cuadro
de mensaje lo muestra, y puede descartarla si no quiere ese contexto.

## Qué puede responder

- **Encontrar cosas**: busca registros igual que usted y enlaza cada registro
  que menciona.
- **Resúmenes**: un compendio de una empresa y todo lo asociado a ella, o una
  visión general de todo el espacio de trabajo.
- **Cálculos del pipeline**: conteos y totales agrupados por etapa o empresa,
  directamente de los datos de sus oportunidades.
- **Su equipo**: quién está en el espacio de trabajo, para asignar trabajo.

Puede adjuntar a un mensaje un archivo CSV, TXT o MD de hasta {{ fact:chat.max_attachment_size }}. Rela
propone los registros que contiene, hasta 25 a la vez. Para un CSV más grande de
personas o empresas, enlaza el asistente de importación con sus columnas ya
asignadas.

Para todo lo que no puede hacer en el chat, como exportar registros a un
archivo, lo dirige a la página correcta en lugar de adivinar.

## Administre sus conversaciones

Cada chat se guarda. En el grupo **Chats** de la barra lateral puede renombrar o
eliminar una conversación desde su fila. **Todos los chats** abre una lista con
búsqueda de todas las conversaciones. Los títulos se generan automáticamente a
partir del primer intercambio.

Cada respuesta tiene controles debajo: copiarla, regenerarla o calificarla con
un pulgar hacia arriba o hacia abajo para que el equipo sepa cómo le va al
asistente. También puede editar un mensaje que ya envió, y la conversación se vuelve a generar desde ese punto.

## Límites de uso

El límite de mensajes por minuto se comparte en todo el espacio de trabajo. Si
su equipo envía más rápido, el chat muestra **Envío demasiado rápido** con una
cuenta regresiva y envía su mensaje automáticamente cuando se abre la ventana,
así que no se pierde nada. Un mensaje puede tener hasta 5,000 caracteres.
