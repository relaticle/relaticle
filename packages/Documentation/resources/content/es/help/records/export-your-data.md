---
title: Exporte sus registros a CSV o Excel
description: Exporte empresas, personas, oportunidades, tareas o notas desde su lista. El archivo sigue sus filtros y llega en CSV y Excel a su bandeja de entrada.
order: 5
updated: "2026-12-25"
related: [help/import/update-existing-records, help/import/prepare-your-csv, help/records/restore-deleted-records]
source: 7a297c25e3b4
---

Una exportación descarga los registros de una lista como archivo CSV y archivo Excel, con las columnas que elija y solo los registros que muestran sus filtros. Abra la lista, haga clic en **Importar / Exportar**, en la exportación de esa lista, como **Exportar empresas**, y en **Exportar**, y descargue el archivo desde su bandeja de entrada cuando esté listo.

:::who
{{ fact:roles.can.data.export }}
:::

::::steps
1. Abra la lista en la barra lateral: **Empresas**, **Personas**, **Oportunidades**, **Tareas** o **Notas**. Agregue primero un filtro con **Filtrar** si solo quiere algunos registros.
2. Haga clic en **Importar / Exportar** y luego en **Exportar empresas** (o **Exportar personas**, **Exportar oportunidades**, **Exportar tareas**, **Exportar notas**).
3. En **Columnas**, desactive cualquier columna que no quiera, o cambie el nombre de su encabezado. **Deseleccionar todo** desactiva todas las columnas.
4. Haga clic en **Exportar**. Un aviso indica cuántas filas tendrá la exportación.
5. Cuando termine, el botón de la bandeja de entrada junto al cuadro de búsqueda contiene **Exportación completada** con dos enlaces. Haga clic en **Descargar .csv** o **Descargar .xlsx**.
::::

Para exportar solo algunos registros, marque sus filas en la lista (en **Oportunidades** elija primero **Lista completa de oportunidades** en el selector de vistas, y en **Notas** elija **Lista completa de notas**) y haga clic en **Exportar empresas** (o la exportación de esa lista) en la barra que aparece abajo.

Las personas de una secuencia de seguimiento tienen su propia exportación. Consulte [Vea los resultados de una secuencia](/es/help/sequences/see-the-results-of-a-sequence#exporte-la-lista).

## Qué contiene el archivo

Una exportación contiene las columnas de abajo, en este orden, y luego una columna por cada atributo personalizado. Conserve **ID** cuando el archivo sea el punto de partida para [actualizar registros con una importación](/es/help/import/update-existing-records). Las fechas y horas están en su propia zona horaria, que el encabezado indica, como en "Creado el (Europe/Berlin)".

| Tipo de registro | Columnas |
|---|---|
| Empresas | ID, Nombre de la empresa, Espacio de trabajo, Responsable, Creado por, Número de personas, Número de oportunidades, Creado el, Actualizado el, Origen de creación |
| Personas | ID, Workspace, Creator, Origen de creación, Company, Name, Creado el, Actualizado el, Eliminado el |
| Oportunidades | ID, Nombre de la oportunidad, Empresa, Persona de contacto, Espacio de trabajo, Creado por, Número de notas, Número de tareas, Creado el, Actualizado el, Origen de creación |
| Tareas | ID, Workspace, Creator, Creation source, Title, Creado el, Actualizado el |
| Notas | ID, Workspace, Creator, Creation source, Title, Creado el, Actualizado el, Eliminado el |

Algunos encabezados de las exportaciones de personas, tareas y notas aparecen en inglés, tal como los escribe el archivo.

En el tablero **Pipeline** y en el tablero de tareas, la exportación contiene cada registro que coincide con los filtros, incluidos los de columnas ocultas y los que no tienen etapa ni estado.

## Límites y lo que no puede hacer

| Límite | Detalle |
|---|---|
| Quién puede descargar | Solo la persona que ejecutó la exportación, mientras siga siendo miembro de su espacio de trabajo |
| Una lista por exportación | Cada exportación contiene un tipo de registro. Exporte cada lista para tenerlos todos |
| Registros eliminados | Se incluyen solo cuando el filtro **Registros eliminados** de la lista los incluye |
| Actividad | El historial de cambios no forma parte de ninguna exportación |
| De vuelta a Relaticle | Una exportación no es una copia de seguridad que se restaura sola. Recupere registros con una [importación](/es/help/import/update-existing-records) |
