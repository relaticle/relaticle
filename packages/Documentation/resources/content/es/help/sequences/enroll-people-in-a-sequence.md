---
title: Inscriba a personas en una secuencia
description: Inicie una secuencia publicada para una persona o hasta mil. Elija el buzón desde el que envía y el día en que empieza, y revise antes las fechas.
order: 2
updated: "2026-12-25"
related: [help/sequences/work-through-the-steps, help/sequences/start-a-sequence-from-a-trigger, help/sequences/let-steps-run-without-a-person]
source: 794cb523f9ce
---

Abra la secuencia, haga clic en **Inscribir**, busque un registro y revise su plan. Cuando las fechas estén bien, haga clic otra vez en **Inscribir** y empieza la primera espera.

:::who
{{ fact:roles.can.records.create }}
:::

## Inicie una o varias

Puede empezar desde cuatro lugares:

- En la secuencia, haga clic en **Inscribir** y busque registros.
- En una lista como **Personas**, marque las filas y haga clic en **Inscribir en una secuencia**.
- En la página de un registro, haga clic en el icono **Inscribir en una secuencia**.
- Pídaselo a Rela, el asistente de IA integrado, por ejemplo "inscribe a Maya Brooks en el seguimiento de la demo".

Un registro puede ser una persona, una empresa o una oportunidad. Para una empresa o una oportunidad, usted elige quién recibe los correos.

![La ventana de inscripción con dos personas listas. Enviar desde y Empezar el están arriba, y el plan de una persona muestra la fecha de cada paso](/help-assets/sequences/enroll-people-in-a-sequence-1.png)

## Elija el buzón y el día

**Enviar desde** aparece cuando la secuencia envía correo. Muestra sus propios buzones y los de los compañeros que permitieron esta secuencia.

Si elige el buzón de un compañero, ese compañero es el responsable de las personas que usted inscribe. Las respuestas de esas personas, los borradores y las tareas llegan a ese compañero.

Si el buzón que necesita aún no aparece, pídaselo a su compañero: el botón lleva su nombre, por ejemplo **Pedírselo a Sofía**. Su compañero encuentra la pregunta en su **Bandeja de entrada**, en **Solicitudes**, y hace clic en **Permitir** o **Denegar**. Cuando lo permite, todos los que pueden inscribir a personas en esta secuencia pueden enviar desde ese buzón, hasta que su compañero [lo detenga](/es/help/sequences/let-steps-run-without-a-person#permita-un-buzón).

**Empezar el** fija el día en que empieza la secuencia. Es hoy, salvo que elija un día posterior.

## Revise el plan

La ventana muestra los registros a un lado y el plan del registro elegido al otro. Puede cambiar el texto o una espera solo para ese registro. Un paso que se ejecuta sin una persona no se puede cambiar ahí.

| Marca | Significado |
|---|---|
| **Listo** | Empieza cuando usted hace clic en **Inscribir** |
| **Requiere revisión** | Todavía debe elegir algo, como la persona o la dirección de correo |
| **Omitido** | No puede empezar ahora. Se muestra el motivo |

Si una persona tiene una sola dirección de correo, Relaticle la elige automáticamente. Si tiene varias, haga clic en **Elija una dirección** y seleccione una. Con **Sin dirección**, quedan retenidos los pasos de correo que Relaticle enviaría.

Si la persona ya tiene seguimientos abiertos en otra secuencia, la nueva ejecución espera hasta que su responsable haga clic en **Iniciar de todos modos**.

## Inicie una lista larga

En una lista, muestre hasta 100 filas por página y marque la casilla de arriba para seleccionarlas todas. Vaya a la página siguiente y márquela también allí. Su selección se conserva de una página a otra.

Si selecciona más de {{ fact:sequences.max_records }} registros, la ventana solo pide la secuencia, el buzón y el día. También muestra el día en que sale el primer correo a la última persona, porque los correos salen con unos minutos de diferencia.

Haga clic en **Inscribir**. Las personas que están listas empiezan en segundo plano, y usted puede cerrar la ventana. Al final ve cuántas empezaron, cuántas necesitan una decisión y cuántas se omitieron.

Haga clic en **Revisar** para resolver las que necesitan una decisión, de {{ fact:sequences.max_records }} en {{ fact:sequences.max_records }}. Si cerró la ventana, las encuentra en **Destinatarios**, dentro de la secuencia. Solo usted las ve ahí, durante {{ fact:sequences.review_days }} días.

## Límites y lo que no puede hacer

| Límite | Detalle |
|---|---|
| Registros a la vez | Hasta {{ fact:sequences.max_selection }} desde una lista. En la propia secuencia, hasta {{ fact:sequences.max_records }} |
| Empresas | Una empresa necesita una persona vinculada antes de poder empezar |
| El mismo registro dos veces | Una ejecución abierta por secuencia. Cuando termina, **Reiniciar** inicia una nueva |
| Inscripciones en curso | Conservan la versión con la que empezaron. Publicar solo cambia las nuevas |
| **Nuevas inscripciones** desactivadas | Impide que empiecen registros nuevos. Los que están en curso siguen, salvo que también los detenga |
| Rela | Inscribe hasta {{ fact:sequences.max_records }} registros a la vez, solo desde su propio buzón. Una ejecución que envía correo sola tiene su propio botón de aprobación, aparte del resto del plan |
