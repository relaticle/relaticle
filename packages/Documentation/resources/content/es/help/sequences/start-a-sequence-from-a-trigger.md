---
title: Inicie una secuencia con un disparador
description: Proponga un registro para una secuencia cuando se crea o cuando cambia un campo, y revise cada coincidencia o deje que las claras empiecen solas.
order: 5
updated: "2026-12-25"
related: [help/sequences/enroll-people-in-a-sequence, help/sequences/let-steps-run-without-a-person, help/custom-attributes/edit-the-options-in-a-select-field]
source: 7ba3a712979a
---

Abra la secuencia y haga clic en **Añadir un disparador** en la primera tarjeta. Cada coincidencia nueva espera entonces su revisión antes de que empiece nada.

:::who
{{ fact:roles.can.members.manage }} Los miembros pueden configurar el disparador, y un propietario o administrador lo activa.
:::

Por ejemplo, una oportunidad pasa a Propuesta y la secuencia "Seguimiento de la propuesta" la propone.

## Configúrelo

::::steps
1. En el editor, haga clic en **Añadir un disparador** en la primera tarjeta.
2. Elija el **Tipo de registro** y el **Evento**: se crea un registro, o un campo de opción única cambia a un valor que usted elija.
3. Para acotarlo, agregue filtros en **Solo los registros que pasan este filtro**, como un importe mayor que 1.000.
4. En **Orígenes**, decida si también cuentan las importaciones y la sincronización del buzón.
5. Publique la secuencia.
6. Como propietario o administrador, abra la tarjeta otra vez y haga clic en **Activar**.
::::

## Revise las coincidencias

Cada coincidencia espera en **Destinatarios** hasta que alguien haga clic en **Aceptar e iniciar** o **Descartar**. La persona que activó el disparador recibe una notificación en la **Bandeja de entrada**.

Cuando confíe en el disparador, haga clic en **Iniciar por sí solo**. Cada coincidencia clara empieza entonces sin revisión, y usted es el responsable de la ejecución. Una coincidencia que requiere una decisión sigue esperando, como una oportunidad sin ninguna persona vinculada.

## Límites y lo que no puede hacer

| Límite | Detalle |
|---|---|
| Registros existentes | Solo registros que cambian después de activar el disparador. Los que ya coinciden nunca se proponen |
| Campos | Solo campos de opción única |
| Fechas en los filtros | Fechas exactas. Un periodo móvil como "esta semana" no está disponible |
| Versión nueva | Empieza con el disparador desactivado |
| **Nuevas inscripciones** desactivadas | El disparador espera |
| Buzón | Una ejecución iniciada por un disparador envía desde el buzón predeterminado de su responsable |
| Pasos que se ejecutan sin una persona | Siguen necesitando su propia [activación](/es/help/sequences/let-steps-run-without-a-person) |
