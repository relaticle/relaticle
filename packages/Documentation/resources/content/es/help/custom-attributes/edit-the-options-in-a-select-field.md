---
title: Editar las opciones de un atributo de selección
description: Renombre, reordene, coloree, agregue o quite opciones de una selección, como las etapas del pipeline o los estados de tareas, en sus ajustes o en el tablero.
order: 4
updated: "2026-12-11"
related: [help/custom-attributes/add-and-manage-fields, help/getting-started/track-a-deal-through-the-pipeline, help/tasks-and-notes/use-the-task-board]
source: 44ff776c2733
---

Elija **Editar** en el menú de la fila del atributo, en **Configuración del espacio de trabajo**, **Atributos personalizados**, cambie sus opciones y haga clic en **Guardar cambios**, y los formularios, filtros y tableros usarán las opciones nuevas. Los registros conservan una opción renombrada, y una opción quitada se borra de los registros que la usaban.

:::who
{{ fact:roles.can.fields.manage }}
:::

::::steps
1. Haga clic en el nombre de su espacio de trabajo arriba en la barra lateral, luego en **Configuración del espacio de trabajo** y en la pestaña **Atributos personalizados**.
2. Elija el tipo de registro: **oportunidades** para **Etapa**, **tareas** para **Estado** y **Prioridad**.
3. Elija **Editar** en el menú de la fila del atributo.
4. Escriba sobre el nombre de una opción para renombrarla, o haga clic en **Agregar opción** para agregar una.
5. Arrastre las flechas al inicio de una fila para reordenar, o haga clic en la papelera al final para quitar la opción.
6. Con **Activar colores en las opciones** activado, elija el color de cada opción en el cuadro junto a su nombre.
7. Haga clic en **Guardar cambios**.
::::

![Las opciones de Stage en el formulario Edit attribute, cada etapa con su asa para reordenar, cuadro de color, nombre y papelera, y Add Option debajo](/help-assets/custom-attributes/edit-the-options-in-a-select-field-1.png)

Los tableros arman sus columnas a partir de las opciones. Si fija un orden de columnas en un tablero u oculta columnas allí, el tablero respeta eso por encima del orden de las opciones. Si renombra Prospección a Nuevo lead, la columna cambia de nombre, y una opción nueva agrega una columna.

## Secciones de un atributo de estado

**Etapa** y el **Estado** de las tareas son atributos de estado. Sus opciones están en cuatro secciones: **Sin empezar**, **Empezado**, **Completado** y **Cancelado**. La sección dice qué significa una opción, se llame como se llame. Una tarea en **Completado** está hecha, y una oportunidad en **Completado** está ganada.

Haga clic en **Agregar opción** bajo una sección para agregar una opción allí. Para moverla, haga clic en las flechas al final de su fila, elija la **Sección** y haga clic en **Mover**. Una opción que aún no está en ninguna sección aparece en **Sin categoría**, y sus registros cuentan como abiertos hasta que la mueva.

## Editar etapas en el tablero

En el tablero de oportunidades, haga clic en el encabezado de una columna. Renombre la etapa en **Nombre de la columna (etapa)**, elija un color o elija **Eliminar columna (etapa)**. **Agregar columna (etapa)** después de la última columna agrega una. **Contraer columna (etapa)** y **Ocultar columna (etapa)** cambian la disposición del tablero y no tocan las opciones. El tablero de tareas ofrece lo mismo con estado en lugar de etapa.

Antes de eliminar, el tablero indica cuántos registros perderán su etapa, por ejemplo "3 oportunidades quedarán sin etapa." Esos registros aparecen en la columna **Sin Etapa** cuando está activada en la **Configuración de la vista**.

## Límites y lo que no puede hacer

| Límite | Detalle |
|---|---|
| Nombres de opciones | Deben ser distintos dentro de un atributo, sin importar mayúsculas y minúsculas |
| Al menos una opción | Selección, Selección múltiple, Opciones excluyentes, Botones de alternancia y Lista de casillas conservan una. El tablero no deja eliminar la última etapa ni la última que sigue visible |
| Sección **Completado** | Un atributo de estado conserva al menos una opción allí. La página de configuración, el tablero y Rela, el asistente de IA integrado, no dejan eliminar la última ni sacarla. Renombrarla sí se puede |
| Opciones por atributo | Hasta {{ fact:attributes.max_options }}, en la página de configuración, en el tablero y en Rela |
| Quitar una opción en los ajustes | La borra de cada registro que la usaba, sin deshacer |
| Colores | Solo atributos de Selección, Selección múltiple y Etiquetas con **Activar colores en las opciones** activado |
