---
title: Importe sus datos existentes
description: Importe un CSV de empresas, personas, oportunidades, tareas o notas. Asigne sus columnas y revise cada valor antes de que se guarde un registro.
order: 4
updated: "2026-12-04"
related: [help/import/prepare-your-csv, help/import/update-existing-records, help/import/fix-import-errors]
source: 8eb0aed117e7
---

Una importación agrega registros desde un archivo CSV: {{ fact:import.record_types }}, hasta {{ fact:import.max_rows }} filas y {{ fact:import.max_file_size }} por archivo. Abra la lista, haga clic en **Importar / Exportar** y en la importación de esa lista, luego asigne las columnas y revise cada valor antes de que se guarde un registro.

:::who
{{ fact:roles.can.data.import }}
:::

::::steps
1. Abra la lista a la que importa: **Empresas**, **Personas**, **Oportunidades**, **Tareas** o **Notas**.
2. Haga clic en **Importar / Exportar** y luego en **Importar empresas**. La etiqueta nombra la lista en la que está.
3. Suelte su archivo en el área de carga o haga clic en **Elegir un archivo CSV**, y luego en **Continuar**.
4. En **Asignar**, revise el campo **Asignar a** junto a cada columna. Las columnas con nombres coincidentes se asignan solas. Elija otro atributo para cambiar una, o haga clic en su **×** para que la columna quede excluida. Haga clic en **Continuar**.
5. En **Revisar**, abra cada columna. Sus valores están en **Todos**, **Requiere revisión**, **Modificados** y **Omitidos**. Corrija un valor en línea u omítalo, y luego haga clic en **Continuar**.
6. Compruebe cuántos registros se crearán y actualizarán, haga clic en **Iniciar importación** y luego en **Iniciar importación** para confirmar.
::::

![El paso Map con las columnas Name, Domain y LinkedIn del archivo asignadas a los atributos Name, Domains y LinkedIn, y una vista previa de los valores Ramp y Retool](/help-assets/getting-started/import-your-existing-data-1.png)

Al terminar, **Importación completada** muestra cuántos registros se crearon, se actualizaron y fallaron.

![Import Complete con 2 creados, 0 actualizados y 0 fallidos, junto a un botón Continue with Rela](/help-assets/getting-started/import-your-existing-data-2.png)

Cada importación queda en **Configuración del espacio de trabajo**, **Historial de importaciones**, con sus cifras.

## Límites y lo que no puede hacer

| Límite | Detalle |
|---|---|
| Archivo | Un archivo CSV, hasta {{ fact:import.max_rows }} filas y {{ fact:import.max_file_size }} |
| Tipos de registro | {{ fact:import.record_types }}, un tipo de registro por archivo |
| Registros existentes | Una importación puede actualizar registros que ya tiene en lugar de agregar copias. Consulte [Actualice registros con una importación](/es/help/import/update-existing-records) |
| Valores que el asistente marca | [Corrija errores de importación](/es/help/import/fix-import-errors) lista cada uno y su solución |
| Formato de columnas | [Prepare su archivo CSV](/es/help/import/prepare-your-csv) explica encabezados, fechas y listas |
