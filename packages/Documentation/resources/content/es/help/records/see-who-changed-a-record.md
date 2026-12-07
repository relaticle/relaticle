---
title: Vea quién cambió un registro
description: Quién cambió qué y cuándo en empresas, personas y oportunidades. Propietarios y administradores ven todo en Configuración del espacio de trabajo, Actividad.
order: 6
updated: "2026-12-04"
related: [help/records/company-records, help/records/restore-deleted-records, help/records/export-your-data]
source: 54d3cccee705
---

Abra la empresa, la persona o la oportunidad y haga clic en su pestaña **Actividad**, que muestra quién la creó, la cambió y cuándo en los últimos {{ fact:activity.retention_days }} días, con el valor anterior y nuevo de cada atributo. Propietarios y administradores buscan en todos los registros, tareas y notas incluidas, en **Configuración del espacio de trabajo**, **Actividad**.

::::steps
1. Abra el registro desde **Empresas**, **Personas** u **Oportunidades**.
2. Haga clic en la pestaña **Actividad**, o en **Ver todo** junto a **Actividad** en **Resumen**.
3. Busque la entrada, como "Pedro Pro cambió 2 atributos", y haga clic en ella para ver el valor anterior y el nuevo de cada atributo.
::::

La pestaña también muestra las notas y tareas agregadas al registro. Aparecen los cambios de cada miembro, hechos en la aplicación, con una importación, a través de la API, a través del MCP server o por Rela, el asistente de IA integrado.

## Todo el espacio de trabajo a la vez

:::who
{{ fact:roles.can.activity.view }}
:::

Haga clic en el nombre de su espacio de trabajo en la parte superior de la barra lateral, luego en **Configuración del espacio de trabajo** y en **Actividad**. Cada fila muestra **Cuándo**, **Quién**, **Origen**, **Acción**, **Tipo**, **Registro** y **Cambios**, y **Ver todos los cambios** abre la lista completa de un guardado.

- **Buscar por nombre del registro** encuentra las filas de un registro por su nombre.
- **Filtrar** acota el historial por **Acción** (Creado, Actualizado, Eliminado, Restaurado, Importado, Falló la importación), **Tipo**, **Quién**, **Origen** y un rango de fechas con **Desde** y **Hasta**.

Después de forzar la eliminación, la página del registro desaparece, pero sus filas quedan aquí con el nombre que tenía, así que aún puede ver quién lo eliminó. Cada importación aparece como una fila, con cuántos registros creó, actualizó o no pudo procesar.

## Límites y lo que no puede hacer

| Límite | Detalle |
|---|---|
| Cuánto tiempo se conserva el historial | {{ fact:activity.retention_days }} días. Las entradas más antiguas se quitan cada día |
| Tareas y notas | No tienen pestaña **Actividad** propia. Sus cambios aparecen en **Configuración del espacio de trabajo**, **Actividad** |
| Miembros y lectores | Ven la pestaña **Actividad** de un registro, pero no el historial del espacio de trabajo |
| Deshacer | El historial muestra un cambio, pero no puede revertirlo. Vuelva a editar el registro, o [restáurelo](/es/help/records/restore-deleted-records) si fue eliminado |
| Exportación | El historial no forma parte de una [exportación](/es/help/records/export-your-data) |
