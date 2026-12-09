---
title: Actualice registros con una importación
description: Una fila que coincide por ID del registro, correo, teléfono o dominio actualiza ese registro en lugar de agregar una copia. Las notas siempre son nuevas.
order: 3
updated: "2026-12-04"
related: [help/import/what-each-record-type-needs, help/import/fix-import-errors, help/records/export-your-data]
source: 2135a40ac59f
---

Una importación actualiza un registro en lugar de agregar una copia cuando una fila coincide con él: personas por ID del registro, correo o teléfono, empresas por ID del registro o dominio, y oportunidades y tareas por ID del registro. Antes de **Iniciar importación**, el resumen muestra cuántos registros se crearán y cuántos se actualizarán.

:::who
{{ fact:roles.can.data.import }}
:::

::::steps
1. Ponga una columna de coincidencia en el archivo: una columna `ID` de una exportación, o los correos de las personas o los dominios de las empresas.
2. Cargue el archivo. En **Asignar**, compruebe que la columna esté asignada a **ID del registro**, **Correos electrónicos**, **Número de teléfono** o **Dominios**.
3. En **Revisar**, corrija u omita los valores que la importación marca y haga clic en **Continuar**.
4. Lea el resumen. Si muestra una actualización, significa que una fila encontró su registro. Haga clic en **Iniciar importación** y luego en **Iniciar importación** para confirmar.
::::

Si hay varias columnas de coincidencia asignadas, la importación usa solo la primera de ID del registro, correo, dominio y teléfono para todas las filas. Un archivo sin columna de coincidencia para su tipo de registro abre **Evite crear registros duplicados** al hacer clic en **Continuar** en **Asignar**. Haga clic en **Volver** para asignar una, o en **Continuar sin asignar** para agregar cada fila como nueva.

## Qué cambia una actualización

| En el archivo | Qué pasa con el registro |
|---|---|
| Un valor en una columna asignada | Reemplaza el valor guardado |
| Una celda vacía en una columna asignada | Vacía ese atributo. El nombre, el título y los vínculos conservan su valor |
| Una columna que no asignó, o un valor que omitió en **Revisar** | Deja el valor guardado como está |
| Correos, dominios u opciones de selección múltiple nuevos | Se suman a los que ya tiene el registro |
| Registros en una columna que vincula varios | Se suman a los que ya vincula. Una columna que vincula un solo registro lo reemplaza |
| Dos filas que coinciden con el mismo registro | La fila posterior actualiza lo que escribió la anterior |
| Un ID del registro que no coincide con ningún registro | La fila se omite. El **Historial de importaciones** la cuenta en **Omitidos** |

## Actualice desde una exportación

La coincidencia más segura es el ID del registro, porque no hay dos registros con el mismo.

1. Exporte la lista, como en [Exporte sus registros a CSV o Excel](/es/help/records/export-your-data). El archivo tiene una columna `ID`.
2. Cambie los valores, borre las filas que no va a cambiar y deje `ID` como está.
3. Importe el archivo. `ID` se asigna solo a **ID del registro**.

```
ID,Name,Email,Job Title
01m912vg8j39v9w3t9sx8ff1t3,Karim Atiyeh,karim.atiyeh@ramp.com,
```

Esta fila agregó `karim.atiyeh@ramp.com` junto al primer correo de Karim y vació su cargo. Si alguna fila del archivo tiene `ID`, una fila con `ID` vacío se omite. Importe los registros nuevos en un archivo aparte.

## Límites y lo que no puede hacer

| Límite | Detalle |
|---|---|
| Oportunidades y tareas | Coinciden solo por ID del registro |
| Notas | Nunca se actualizan. Cada fila agrega una nota, aunque haya una columna `ID` |
| Registros eliminados | No se encuentran. Una fila cuyo ID del registro pertenece a un registro eliminado se omite. Una fila cuyo correo, teléfono o dominio pertenece a uno agrega un registro nuevo |
| Deshacer | No es posible. Importe primero unas pocas filas y revíselas |
| Correos y dominios de otros registros | Cada correo y cada dominio pertenece a un registro. Una fila que coincide con un registro por ID pero lleva un correo o dominio de otro registro falla y aparece en **Descargar filas fallidas** |
