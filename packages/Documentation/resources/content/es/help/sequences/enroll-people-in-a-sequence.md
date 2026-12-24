---
title: Inscriba a personas en una secuencia
description: Inicie una secuencia publicada para un registro o una lista entera. Verá el plan de cada registro con fechas reales antes de que empiece nada.
order: 2
updated: "2026-12-24"
related: [help/sequences/work-through-the-steps, help/sequences/start-a-sequence-from-a-trigger, help/sequences/create-a-sequence]
source: 301a252a7a47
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

## Revise el plan

La ventana muestra los registros a un lado y el plan del registro elegido al otro. Puede cambiar el texto o una espera solo para ese registro. Un paso que se ejecuta sin una persona no se puede cambiar ahí.

| Marca | Significado |
|---|---|
| **Listo** | Empieza cuando usted hace clic en **Inscribir** |
| **Requiere revisión** | Todavía debe elegir algo, como la persona o la dirección de correo |
| **Omitido** | No puede empezar ahora. Se muestra el motivo |

Si una persona tiene una sola dirección de correo, se elige por usted. Si tiene varias, usted elige una.

Si la persona ya tiene seguimientos abiertos en otra secuencia, la nueva ejecución espera hasta que su responsable haga clic en **Iniciar de todos modos**.

## Límites y lo que no puede hacer

| Límite | Detalle |
|---|---|
| Registros a la vez | Hasta {{ fact:sequences.max_records }} |
| El mismo registro dos veces | Una ejecución abierta por secuencia. Cuando termina, **Reiniciar** inicia una nueva |
| Inscripciones en curso | Conservan la versión con la que empezaron. Publicar solo cambia las nuevas |
| **Nuevas inscripciones** desactivadas | Impide que empiecen registros nuevos. Las que están en curso siguen |
| Rela | Una ejecución que envía correo sola tiene su propio botón de aprobación, aparte del resto del plan |
