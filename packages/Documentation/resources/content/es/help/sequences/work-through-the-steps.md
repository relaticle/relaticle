---
title: Complete los pasos
description: Vea quién está en cada paso, anote el resultado, responda una pregunta sobre una respuesta y pause, reasigne o detenga a una persona o a muchas a la vez.
order: 3
updated: "2026-12-27"
related: [help/sequences/enroll-people-in-a-sequence, help/sequences/see-the-results-of-a-sequence, help/tasks-and-notes/work-with-tasks]
source: 324f371e6407
---

Abra la secuencia, haga clic en **Destinatarios** y elija a una persona. Verá el paso actual, los que faltan y lo que ya ocurrió.

:::who
{{ fact:roles.can.records.create }}
:::

![La pestaña Destinatarios de una secuencia. El paso actual de una persona es una tarea para llamarla, con los botones Hecho y Contacto realizado, encima de la lista de pasos](/help-assets/sequences/work-through-the-steps-1.png)

## Anote el resultado

- Para un correo, envíelo desde su buzón conectado. Relaticle lo encuentra y cierra el paso por usted.
- Para una tarea, como una llamada o una cotización, haga clic en **Hecho**.
- Cuando haya contactado con la persona por cualquier vía, haga clic en **Contacto realizado**. Eso termina la ejecución, sea cual sea el paso.

Si lo envió desde un buzón que no está conectado, haga clic en **Registrar correo enviado**.

Al hacer clic en uno de estos botones, indique cuándo lo hizo en **Cuándo ocurrió** y confirme. La siguiente espera cuenta desde ese momento.

También puede marcar la tarea como completada en **Tareas**. Eso registra el paso por usted. Cuando un paso termina sin hacerse, su tarea sale de su lista de tareas y queda en el historial de la ejecución.

## Cambie la ejecución de una persona

**Pausar** y **Reanudar** están junto al paso actual. Un botón que no cabe en la fila pasa a **Más acciones**. **Omitir paso**, **Reasignar**, **Registrar baja** y **Detener** están en **Más acciones**. Mientras un correo espera aprobación o un paso está retenido, **Omitir paso** también es un botón. Al pausar o detener se pide un motivo.

## Cambie muchas a la vez

Haga clic en el icono **Seleccionar personas** encima de la lista y marque a las personas, o marque a todas las de la lista. Antes puede poner un filtro para actuar sobre un grupo, como las personas de un responsable. Después haga clic en **Pausar**, **Reanudar** o **Detener**.

**Reanudar** puede esperar hasta el día que usted elija en **Continuar el**.

## Responda una pregunta sobre una respuesta

Una respuesta en la misma conversación termina la ejecución por sí sola. Cuando Relaticle no está seguro, pausa la ejecución y pregunta a su responsable. Por ejemplo, Maya escribe un correo nuevo en vez de responder, y Relaticle pregunta "¿Se trata de la secuencia?"

- **Sí. Finalizar la ejecución** lo cuenta como respuesta. Solo el responsable de la ejecución puede decir que sí.
- **No. Continuar** sigue con el paso en el que se detuvo.

Si nadie contesta a esa pregunta en {{ fact:sequences.listen_days }} días, la ejecución termina.

Una respuesta automática como "I'm out of office until 12 January" pausa la ejecución hasta el día después de esa fecha. Relaticle lee la fecha solo en respuestas en inglés. En otros idiomas, le pregunta a usted.

## Cuando una ejecución lo necesita

Una ejecución también espera a su responsable cuando un correo necesita aprobación o un paso falló. El responsable recibe una notificación en la **Bandeja de entrada**, y **Revisar** abre la ejecución. La notificación desaparece cuando ya nada espera una decisión. El filtro **Requiere una decisión** en **Destinatarios** muestra todas las ejecuciones que esperan.

Si la IA no pudo escribir [el texto que le tocaba en un correo](/es/help/sequences/create-a-sequence#deje-que-la-ia-escriba-una-parte-del-correo), el paso queda retenido y no se envía nada. Agregue al registro lo que falta o, si se acabaron los créditos de IA, espere a tener más. Si falla el propio servicio de IA, Relaticle lo intenta tres veces en unos minutos antes de retener el paso. Después, el responsable hace clic en **Comprobar de nuevo**. **Omitir paso** continúa sin el correo, salvo que el paso sea **Obligatorio**.

## Cuándo termina sola una ejecución

Una ejecución termina después del último paso, o antes si ya no hay nada que seguir. Abra **Ajustes** y mire en **Salidas**.

- La salida **El destinatario responde** siempre está activa. Una respuesta del destinatario termina la ejecución. La respuesta de otra persona de la conversación no.
- **Reunión reservada** termina la ejecución cuando se confirma una reunión nueva con la persona en el calendario del responsable.
- **Etapa de la oportunidad** la termina cuando la oportunidad llega a una etapa que usted elija. Una etapa que la propia secuencia puso no termina su propia ejecución.

Una respuesta que llega hasta {{ fact:sequences.listen_days }} días después del último paso todavía cuenta. El responsable recibe un aviso en la **Bandeja de entrada** por cada respuesta.

## Límites y lo que no puede hacer

| Límite | Detalle |
|---|---|
| Respuestas, reuniones y correo enviado | Necesitan un buzón conectado de [Google](/es/help/email-and-calendar/connect-your-google-account) o [Microsoft](/es/help/email-and-calendar/connect-your-microsoft-account). Solo cuenta el correo posterior a la conexión |
| Correo enviado | Cierra el paso pendiente cuando va a la dirección de la ejecución, desde el buzón del responsable de la ejecución o de la persona que tiene la tarea. Relaticle no revisa el texto, así que cuenta cualquier correo a esa dirección |
| Dos secuencias para una dirección | Relaticle vincula el correo enviado a ambas y no cierra ningún paso. Haga clic en **Registrar correo enviado** en la que corresponda |
