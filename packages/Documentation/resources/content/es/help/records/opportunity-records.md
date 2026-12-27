---
title: Trabaje con registros de oportunidades
description: Una oportunidad contiene una venta en curso con su monto, fecha de cierre y etapa, vinculada a una empresa y una persona, en el tablero o en una lista.
order: 3
updated: "2026-12-25"
related: [help/getting-started/track-a-deal-through-the-pipeline, help/custom-attributes/edit-the-options-in-a-select-field, help/records/company-records]
source: 578d6aaad4b7
---

Un registro de oportunidad contiene una venta en curso: su monto, fecha de cierre y etapa, la empresa con la que se negocia y su persona de contacto allí. **Oportunidades** en la barra lateral abre el tablero **Pipeline**, donde cada oportunidad es una tarjeta en la columna de su etapa y **Abrir vista previa** muestra el registro completo.

:::who
{{ fact:roles.can.records.update }}
:::

::::steps
1. Haga clic en **Oportunidades** en la barra lateral. La página se abre en **Pipeline**, el tablero.
2. Pase el cursor sobre una tarjeta y haga clic en **Abrir vista previa** para leer la oportunidad en un panel lateral. **Abrir registro** allí abre su página completa.
3. Para cambiarla, haga clic en la tarjeta, cambie **Nombre**, **Empresa**, **Persona de contacto** o cualquier otro campo y haga clic en **Enviar**. En la página de la oportunidad, **Editar** abre los mismos campos con **Guardar cambios**.
4. Para pasarla a otra etapa desde el tablero, arrastre la tarjeta a esa columna, o haga clic en el botón **Acciones** de la tarjeta y elija **Mover a**.
5. Después de **Mover a**, elija la nueva etapa. La tarjeta pasa a esa columna.
::::

## Los campos

| Campo | Qué contiene |
|---|---|
| **Nombre** | De qué se trata la venta. El único campo obligatorio |
| **Empresa** | La empresa con la que se negocia la venta |
| **Persona de contacto** | La persona con quien trabaja en la empresa |
| **Monto** | Lo que vale la venta. Las tarjetas lo muestran de forma predeterminada |
| **Fecha de cierre** | Cuándo debería cerrarse. Las tarjetas muestran "Cierra hoy", "Cierra mañana" o la fecha con "(vencida)" |
| **Etapa** | En qué punto de su pipeline está. Sus opciones son sus etapas |

Cada atributo personalizado que su espacio de trabajo agrega para oportunidades aparece aquí también.

## El tablero y la lista

Abra el selector de vistas (**Pipeline**) y elija **Lista completa de oportunidades** para ver una tabla ordenable. En el tablero, **Filtrar** acota cada columna y **Ordenar** ordena las tarjetas dentro de cada columna. Sin un orden, las tarjetas mantienen el orden en que usted las arrastró.

**Configuración de la vista** da forma al tablero. **Agrupado por** arma las columnas a partir de otro atributo de opción única. **Columnas visibles** oculta una columna, y **Mostrar Sin Etapa** agrega una para las oportunidades sin etapa. **Carriles** divide el tablero en un carril por empresa. **Atributos visibles** elige qué muestra cada tarjeta, y **Agregar atributo a la vista** suma más. **Mostrar etiquetas de atributos** y **Ocultar atributos vacíos** cambian cómo se lee una tarjeta.

Los botones al final de la fila de filtros alternan entre **Columnas contraídas** y **Columnas expandidas**, y entre **Tarjetas compactas** y **Tarjetas completas**. Cada columna tiene **Añadir oportunidad**, que crea una en esa etapa. El tablero guarda su configuración, filtros y orden solo para usted. Elija **Crear vista nueva** en el selector de vistas para guardar el tablero como una vista.

El menú del encabezado de una etapa puede cambiarle el nombre o el color, ocultarla, contraerla o eliminarla, y activar **Confeti** para las tarjetas que se muevan a ella. Cambiar las etapas requiere el permiso de administrar atributos personalizados. {{ fact:roles.can.fields.manage }}

## La página del registro

La página se abre en **Resumen**, que muestra la etapa en una barra con todas las etapas. Debajo vienen **Monto**, **Fecha de cierre**, **Empresa**, **Persona de contacto** y la próxima tarea por vencer, y la actividad, las notas, las tareas y los correos más recientes. Siguen las pestañas **Actividad**, **Tareas** y **Notas**, más **Correos electrónicos** y **Reuniones** cuando la sincronización de correo y calendario está activa. El encabezado tiene **Editar** y el botón **Acciones** (tres puntos) con **Copiar URL de la página**, **Copiar ID del registro** y **Eliminar registro**.

## Límites y lo que no puede hacer

| Límite | Detalle |
|---|---|
| Nombre | Obligatorio |
| Etapa | Una etapa por oportunidad |
| Empresa y persona de contacto | Una de cada una |
| Eliminar los atributos integrados | **Monto**, **Fecha de cierre** y **Etapa** son atributos marcados como **Sistema**. Puede editarlos en **Atributos personalizados**, pero no eliminarlos |
| Monto | Una sola moneda para todas las oportunidades, configurada en el atributo **Monto** |
