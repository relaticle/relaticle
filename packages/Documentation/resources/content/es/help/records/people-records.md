---
title: Trabaje con registros de personas
description: Un registro de persona guarda los correos, el teléfono, el cargo y la empresa de alguien con quien trabaja, y su página reúne sus tareas, notas y cambios.
order: 2
updated: "2026-12-25"
related: [help/records/company-records, help/getting-started/add-your-first-person]
source: 07f33d56abb1
---

Un registro de persona contiene información sobre alguien con quien trabaja: hasta {{ fact:records.max_emails }} correos de forma predeterminada, un teléfono, el cargo, LinkedIn y su empresa. Haga clic en **Personas** en la barra lateral y en un nombre para abrir su página, donde **Editar** cambia sus detalles y las pestañas contienen sus tareas, notas e historial.

:::who
{{ fact:roles.can.records.update }}
:::

::::steps
1. Haga clic en **Personas** en la barra lateral. La lista muestra la empresa, los correos y el cargo de cada persona.
2. Haga clic en un nombre para abrir la página de la persona, o en **Abrir vista previa** junto a él para leerla en un panel lateral.
3. Para cambiarla, haga clic en **Editar**, cambie **Nombre**, **Empresa**, **Correos electrónicos**, **Número de teléfono**, **Cargo**, **LinkedIn** o sus propios atributos y haga clic en **Guardar cambios**.
4. Si su empresa todavía no está en Relaticle, haga clic en **Crear empresa** junto a **Empresa**, complete los datos de la empresa y guárdela. Queda elegida en **Empresa**, lista para guardarse con la persona.
::::

También puede agregar una persona desde la pestaña **Personas** de una empresa, que la vincula a esa empresa, o muchas a la vez [con una importación](/es/help/import/what-each-record-type-needs).

## Los campos

| Campo | Qué contiene |
|---|---|
| **Nombre** | El nombre de la persona. El único campo obligatorio |
| **Empresa** | La única empresa a la que pertenece. Enlaza a la página de la empresa |
| **Correos electrónicos** | Sus direcciones de correo. La importación reconoce personas existentes por ellas |
| **Número de teléfono** | Un número, con selector de país |
| **Cargo** | Su función |
| **LinkedIn** | Su perfil de LinkedIn |

Cada atributo personalizado que su espacio de trabajo agrega para personas aparece aquí también.

## La página del registro

La página tiene el mismo encabezado que una empresa: **Editar**, el botón **Acciones** (tres puntos) con **Copiar URL de la página**, **Copiar ID del registro** y **Eliminar registro**, y botones de icono que agregan una nota o una tarea vinculada. Cuando su plan incluye [secuencias](/es/help/sequences/enroll-people-in-a-sequence), ahí está también **Inscribir en una secuencia**. Sus pestañas son **Resumen**, **Actividad**, **Tareas** y **Notas**, más **Correos electrónicos** y **Reuniones** cuando la sincronización de correo y calendario está activa. Una persona no tiene pestaña **Personas**. Abra su empresa para ver a sus colegas.

## Límites y lo que no puede hacer

| Límite | Detalle |
|---|---|
| Nombre | Obligatorio |
| Correos electrónicos | Hasta {{ fact:records.max_emails }} por persona, salvo que se cambie **Máximo de valores** en el atributo. Cada dirección pertenece a una sola persona. Una que ya tiene otra persona se rechaza con "ya está asignado a otro registro" |
| Eliminar **Correos electrónicos** | **Correos electrónicos** es un atributo marcado como **Sistema**. Puede editarlo en **Atributos personalizados**, pero no eliminarlo. **Número de teléfono**, **Cargo** y **LinkedIn** se pueden desactivar |
| Empresa | Una empresa por persona |
| Número de teléfono | Un número por persona |
