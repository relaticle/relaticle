---
title: Cree una secuencia
description: Agregue pasos de seguimiento, defina la espera antes de cada uno y publique. También puede pedirle a Rela que cambie la secuencia abierta.
order: 1
updated: "2026-12-24"
related: [help/sequences/enroll-people-in-a-sequence, help/sequences/let-steps-run-without-a-person, help/ai-assistant/approve-what-the-assistant-changes]
source: fd6a9e4c7128
---

Haga clic en **Secuencias** en la barra lateral y luego en **Nueva secuencia**, agregue sus pasos y publíquelos. No empieza nada hasta que usted [inscriba un registro](/es/help/sequences/enroll-people-in-a-sequence).

:::who
{{ fact:roles.can.records.create }}
:::

Por ejemplo, una secuencia le recuerda enviar un resumen por correo el día de una demo, llamar dos días después y luego cerrar el tema. Si la persona responde, se detiene ahí.

## Créela y publíquela

::::steps
1. Haga clic en **Secuencias** en la barra lateral y luego en **Nueva secuencia**. Escriba un **Nombre**, como "Seguimiento después de una demo".
2. Haga clic en **Añadir paso a la secuencia** y elija un paso.
3. Póngale un título al paso. Un paso de correo tiene además **Asunto** y **Mensaje**.
4. Defina la espera antes de cada paso en días naturales o días laborables. La línea encima del paso 1 dice cuándo empieza, por ejemplo **de inmediato**.
5. Haga clic en **Publicar** en la parte superior de la página.
6. Haga clic en **Activar**. La secuencia ya acepta nuevas inscripciones.
::::

![Una secuencia en el editor. El paso 1 empieza de inmediato y es un recordatorio de correo con asunto y mensaje, seguido de una espera y una tarea para llamar a la persona](/help-assets/sequences/create-a-sequence-1.png)

Escriba dos llaves de apertura en un mensaje para insertar una variable, como el nombre de la persona. Relaticle la completa para cada registro.

**Vista previa** muestra los pasos sin los controles de edición.

## Cámbiela más adelante

Relaticle guarda cada cambio en el borrador por sí solo. Las nuevas inscripciones usan la versión publicada hasta que haga clic de nuevo en **Publicar**.

Un paso sin terminar, por ejemplo uno sin título, impide guardar todo el borrador. La parte superior de la página dice entonces **No guardado** y el motivo. Termine el paso y se guarda todo.

Para descartar cambios que no ha publicado, haga clic en el estado junto a **Vista previa** y luego en **Descartar cambios**. El borrador vuelve a la versión publicada. Esto no se puede deshacer.

## Los pasos

| Paso | Qué ocurre en su día |
|---|---|
| **Recordatorio de correo** | Una tarea para enviar el correo que usted escribió. Relaticle no lo envía |
| **Tarea** | Una tarea para una persona, como una llamada, un mensaje de LinkedIn o una cotización |
| **Nota** | Relaticle agrega una nota al registro |
| **Cambio en el registro** | Relaticle define o vacía campos del registro |

Un paso de correo puede hacer algo más que recordárselo. En **Al vencer**, elija **Borrador para revisar** o **Enviar automáticamente**. Estos dos modos y los pasos **Nota** y **Cambio en el registro** esperan hasta que un propietario o administrador los active. Consulte [Deje que los pasos se ejecuten sin una persona](/es/help/sequences/let-steps-run-without-a-person).

Una tarea va a la persona indicada como **Responsable de la inscripción**, salvo que el paso nombre a otro miembro. **En caso de retraso** decide qué ocurre cuando nadie responde un paso a tiempo:

- **Cerrarlo en el siguiente paso** es la opción predeterminada. El paso se cierra cuando vence el siguiente. Espera si el siguiente paso se ejecuta sin una persona. El último paso se cierra 14 días después de su fecha.
- **Preguntarme** mantiene el paso abierto hasta que usted lo responda o lo omita.
- **Obligatorio** lo mantiene abierto y no se puede omitir.

## Edite una secuencia con Rela

Abra una secuencia, haga clic en **Preguntar a Rela** y diga qué cambiar, como "acorta el primer correo" o "espera tres días laborables antes de la llamada". Rela, el asistente de IA integrado, sabe qué secuencia está abierta y muestra el cambio en una tarjeta, con el texto anterior y el nuevo.

Haga clic en **Guardar** en la tarjeta. La página abierta se actualiza sola y marca cada paso cambiado con **Recién cambiado**.

Relaticle guarda lo que ha escrito antes de enviar su mensaje. Si cambia la secuencia mientras la tarjeta espera, la tarjeta queda desactualizada y no se puede guardar. Pregunte de nuevo a Rela.

## Límites y lo que no puede hacer

| Límite | Detalle |
|---|---|
| Pasos | Hasta {{ fact:sequences.max_steps }} en una secuencia |
| Espera | De 0 a {{ fact:sequences.max_wait_days }} días antes de un paso |
| Días laborables | Excluyen sábado y domingo. Los festivos cuentan como días laborables |
| Días y horas activos | Al principio, de lunes a viernes, de 09:00 a 17:00 en su zona horaria. Cámbielos en **Ajustes**, en **Horario** |
| Eliminar | Una secuencia se puede renombrar, pero no eliminar. Desactive **Nuevas inscripciones** para retirarla |
| Plan | En Relaticle Cloud, un plan de pago. La [prueba](/es/help/workspace/billing-and-plans) no incluye secuencias |
| Roles | Los lectores pueden ver una secuencia, pero no cambiarla ni inscribir a nadie |
