---
title: Restaure un registro eliminado
description: Un registro eliminado queda en Registros eliminados hasta que alguien fuerza su eliminación. Filtre la lista, márquelo y pulse Restaurar seleccionados.
order: 4
updated: "2026-12-04"
related: [help/records/company-records, help/records/export-your-data, help/records/see-who-changed-a-record]
source: cc0eb4acff9b
---

Una empresa, persona, oportunidad, tarea o nota eliminada conserva sus valores y vínculos en **Registros eliminados** hasta que alguien fuerza su eliminación. Abra su lista, agregue el filtro **Registros eliminados** con **solo**, marque el registro y haga clic en **Restaurar seleccionados**.

:::who
{{ fact:roles.can.records.delete }}
:::

::::steps
1. Abra la lista del tipo de registro en la barra lateral, como **Empresas**. En **Oportunidades** elija **Lista completa de oportunidades** en el selector de vistas, y en **Notas** elija **Lista completa de notas**, porque el tablero y las tarjetas no tienen casillas de fila.
2. Haga clic en **Filtrar** y elija **Registros eliminados**, el último campo de la lista. Luego elija **solo**. La lista ahora muestra solo los registros eliminados.
3. Marque el registro, o varios.
4. Haga clic en **Restaurar seleccionados** en la barra inferior de la lista y luego en **Restaurar**.
::::

El registro vuelve a su lista con sus valores y sus vínculos: las personas y oportunidades de una empresa, y las tareas y notas que tenía. Su pestaña **Actividad** conserva el historial de los últimos {{ fact:activity.retention_days }} días. Para volver a la lista normal, haga clic en **Quitar registros eliminados** en la etiqueta del filtro.

## Elimine un registro

En la página de un registro, haga clic en el botón **Acciones** (tres puntos), luego en **Eliminar registro** y **Borrar**. En una lista, marque las filas y elija **Más**, **Borrar seleccionados**. En ambos casos el registro sale de las listas, la búsqueda y el tablero, y pasa a **Registros eliminados**.

## Elimine un registro para siempre

Con **solo** activo, marque el registro y elija **Más**, **Forzar la eliminación de los elementos seleccionados** y **Eliminar**. Esto quita el registro de forma permanente, y no hay manera de restaurarlo en Relaticle. {{ fact:roles.can.records.force_delete }} Si tiene alguna duda, [exporte los registros](/es/help/records/export-your-data) antes.

## Límites y lo que no puede hacer

| Límite | Detalle |
|---|---|
| Cuánto tiempo quedan los registros eliminados | Hasta que alguien fuerza su eliminación. No vencen por sí solos |
| Eliminar todo el espacio de trabajo | Quita todos los registros, eliminados o no, {{ fact:deletion.grace_days }} días después de que el propietario elimina el espacio de trabajo |
| Dominios y correos tomados mientras tanto | Los dominios de una empresa eliminada y los correos de una persona eliminada quedan libres para otros registros. Si otro registro tomó uno, la restauración se detiene con "No se restauró 1 registro" e indica el valor y quién lo tiene. Cambie primero ese registro |
| Registros vinculados | Eliminar una empresa deja en su lugar sus personas, oportunidades, tareas y notas. Restaurar la empresa vuelve a vincularlas |
| Forzar la eliminación | Es permanente. Ninguna lista, filtro ni restauración recupera el registro |
| Historial | El historial **Actividad** del espacio de trabajo conserva durante {{ fact:activity.retention_days }} días quién eliminó y restauró un registro, incluso después de forzar su eliminación. Consulte [Vea quién cambió un registro](/es/help/records/see-who-changed-a-record) |
