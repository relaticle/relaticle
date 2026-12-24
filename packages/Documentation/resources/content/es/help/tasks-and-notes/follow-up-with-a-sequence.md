---
title: Haga seguimiento con una secuencia
description: Una secuencia es una lista de pasos con una espera antes de cada uno. Inscriba a una persona y cada paso se convierte en una tarea en su día.
order: 4
updated: "2026-12-24"
related: [help/tasks-and-notes/let-a-sequence-work-by-itself, help/tasks-and-notes/work-with-tasks, help/ai-assistant/approve-what-the-assistant-changes]
source: e4057970f506
---

Haga clic en **Secuencias** en la barra lateral y luego en **Nueva secuencia**, agregue sus pasos, publíquelos y haga clic en **Inscribir** para iniciarla con una persona. Cada paso se convierte en una tarea en su día, y usted anota el resultado antes de que se planifique el siguiente.

:::who
{{ fact:roles.can.records.create }}
:::

Por ejemplo, una secuencia le da el día de una demo la tarea de enviar un resumen por correo, dos días después la tarea de llamar y luego la tarea de cerrar el tema. Si la persona responde, usted se detiene ahí.

## Créela y publíquela

::::steps
1. Haga clic en **Secuencias** en la barra lateral y luego en **Nueva secuencia**. Escriba un **Nombre**, como "Seguimiento después de una demo".
2. Haga clic en **Añadir paso a la secuencia** y elija un paso.
3. Póngale un título al paso. Un paso de correo tiene además **Asunto** y **Mensaje**. Escriba dos llaves de apertura en el mensaje para insertar una variable, como el nombre de la persona.
4. Defina la espera antes de cada paso en días naturales o días laborables. La línea encima del paso 1 dice cuándo empieza, por ejemplo **de inmediato**.
5. Haga clic en **Publicar versión 1**. Se abre el panel de estado.
6. Active **Nuevas inscripciones**.
::::

![Una secuencia en el editor. El paso 1 empieza de inmediato y es un recordatorio de correo con asunto y mensaje, seguido de una espera y un recordatorio de llamada](/help-assets/tasks-and-notes/follow-up-with-a-sequence-1.png)

**Vista previa** muestra los pasos sin los controles de edición. Los cambios posteriores quedan en el borrador hasta que publique de nuevo.

## Los pasos

| Paso | Qué ocurre en su día |
|---|---|
| **Recordatorio de correo** | Una tarea para enviar el correo que usted escribió. Relaticle no lo envía |
| **Recordatorio de llamada** | Una tarea para llamar |
| **Tarea interna** | Una tarea para otra cosa, como preparar una cotización |
| **Nota** | Relaticle agrega una nota al registro, sin una persona |
| **Cambio en el registro** | Relaticle define o vacía campos del registro, sin una persona |

Los pasos **Nota** y **Cambio en el registro** esperan hasta que un propietario o administrador los active. Consulte [Deje que una secuencia trabaje sola](/es/help/tasks-and-notes/let-a-sequence-work-by-itself).

Una tarea va a la persona indicada como **Responsable de la inscripción**, salvo que el paso nombre a otro miembro. **En caso de retraso** decide qué ocurre cuando nadie responde un paso a tiempo:

- **Preguntarme** mantiene el paso abierto hasta que usted lo responda o lo omita.
- **Obligatorio** lo mantiene abierto y no se puede omitir.
- **Caducar en el siguiente paso** lo cierra cuando vence el siguiente paso. El último paso no puede usarlo.

## Inscriba a personas

Puede empezar desde cuatro lugares:

- En la secuencia, haga clic en **Inscribir** y busque registros.
- En una lista como **Personas**, marque las filas y haga clic en **Inscribir en una secuencia**.
- En la página de un registro, haga clic en el icono **Inscribir en una secuencia**.
- Pídaselo a Rela, el asistente de IA integrado.

La ventana muestra el plan de cada registro con las fechas reales antes de que empiece nada. Allí puede cambiar el texto o una espera para un solo registro. A un registro marcado **Requiere revisión** le falta algo, como una persona o una dirección de correo. Haga clic en **Inscribir** cuando el plan esté bien.

Si la persona ya tiene seguimientos abiertos en otra secuencia, la nueva ejecución espera hasta que su responsable haga clic en **Iniciar de todos modos**.

## Trabaje los pasos

Abra la secuencia y haga clic en **Destinatarios**. Elija a una persona para ver el paso actual, los que faltan y lo que ya ocurrió.

- Para un correo, envíelo desde su buzón y haga clic en **Registrar correo enviado**.
- Para una llamada, haga clic en **Sin respuesta** para pasar al siguiente paso, o en **Contactado** para terminar la ejecución.
- Para una tarea, haga clic en **Completar tarea**.

Indique cuándo lo hizo en **Fecha real del intento** y haga clic en **Confirmar**. La siguiente espera cuenta desde ese momento. También puede marcar la tarea como completada en **Tareas**. Eso completa un paso **Tarea interna**, pero en un correo o una llamada la secuencia sigue pidiendo el resultado.

![La pestaña Destinatarios de una secuencia. El paso actual de una persona es un recordatorio de llamada, con botones para registrar Contactado o Sin respuesta, encima de la lista de pasos](/help-assets/tasks-and-notes/follow-up-with-a-sequence-2.png)

**Pausar**, **Reanudar**, **Detener**, **Reasignar** y **Omitir paso** actúan sobre la ejecución de una sola persona. Al pausar o detener se pide un motivo.

## Cuándo termina sola una secuencia

Una ejecución termina después del último paso, o antes si ya no hay nada que seguir. Abra **Ajustes** y mire en **Salidas**.

- **El destinatario responde** siempre está activa. Funciona con un correo vinculado a la ejecución, así que abra la ejecución y use **Vincular un correo enviado** después de enviarlo.
- **Reunión reservada** termina la ejecución cuando se confirma una reunión nueva con la persona en el calendario del responsable.
- **Etapa de la oportunidad** la termina cuando la oportunidad llega a una etapa que usted elija.

Las respuestas y las reuniones necesitan un [buzón conectado](/es/help/email-and-calendar/connect-your-google-account). Si Relaticle no está seguro de que una respuesta pertenezca a la ejecución, la pausa y pregunta al responsable.

## Edite una secuencia con Rela

Abra una secuencia, haga clic en **Preguntar a Rela** y diga qué cambiar, como "acorta el primer correo" o "espera tres días laborables antes de la llamada". Rela sabe qué secuencia está abierta y muestra el cambio en una tarjeta, con el texto anterior y el nuevo.

Haga clic en **Guardar** en la tarjeta. La página abierta se actualiza sola y marca cada paso cambiado con **Recién cambiado**. Lo que haya escrito sin guardar pasa al borrador cuando envía el mensaje. Si escribe mientras la tarjeta espera, elige entre **Descartar mis cambios** y **Guardar mi borrador en su lugar**.

## Límites y lo que no puede hacer

| Límite | Detalle |
|---|---|
| Pasos | Hasta {{ fact:sequences.max_steps }} en una secuencia |
| Espera | De 0 a {{ fact:sequences.max_wait_days }} días antes de un paso |
| Registros a la vez | Hasta {{ fact:sequences.max_records }} |
| Días laborables | Excluyen sábado y domingo. Los festivos cuentan como días laborables |
| Días y horas activos | Al principio, de lunes a viernes, de 09:00 a 17:00 en su zona horaria. Cámbielos en **Ajustes**, en **Horario** |
| Inscripciones en curso | Conservan la versión con la que empezaron. Publicar solo cambia las nuevas |
| **Nuevas inscripciones** desactivadas | Impide que empiecen registros nuevos. Las que están en curso siguen |
| Eliminar | Una secuencia se puede renombrar, pero no eliminar. Desactive **Nuevas inscripciones** para retirarla |
| Roles | Los lectores pueden ver una secuencia, pero no cambiarla ni inscribir a nadie |
