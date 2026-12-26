---
title: Tome notas en sus registros
description: Una nota guarda actas o contexto en texto con formato, vinculado a empresas, personas y oportunidades. Agréguela desde Notas o la pestaña Notas de un registro.
order: 3
updated: "2026-12-26"
related: [help/tasks-and-notes/work-with-tasks, help/records/company-records, help/records/restore-deleted-records]
source: e895c42a7f0b
---

Para tomar una nota sobre una empresa, persona u oportunidad, abra su pestaña **Notas** y haga clic en **Crear nota**. Escriba un **Título** de hasta {{ fact:notes.max_title_length }} caracteres, escriba en **Contenido** y haga clic en **Crear** para guardar la nota en ese registro.

:::who
{{ fact:roles.can.records.create }}
:::

::::steps
1. Abra la página del registro y haga clic en su pestaña **Notas**, luego en **Crear nota**. O haga clic en **Notas** en la barra lateral, luego en **Crear nota**, y vincule los registros en **Relaciones**.
2. Escriba un **Título**.
3. Escriba en **Contenido**. Escriba `/` para agregar un encabezado, una lista, una tabla o una imagen.
4. Haga clic en **Crear**, o en **Crear y crear otro** para agregar la siguiente.
::::

## Una nota en varios registros

Una nota puede estar en varios registros a la vez, como una empresa y las dos personas que estuvieron en la reunión. Agréguelos en **Relaciones** al escribir la nota, o haga clic en **Editar** más tarde y agregue más.

En la pestaña **Notas** de una empresa o de una oportunidad, **Vincular** enlaza una nota que ya existe, y **Desvincular** en el menú **Acciones** de una fila quita solo el vínculo. La pestaña **Notas** de una persona no tiene **Vincular** ni **Desvincular**, así que cambie las **Relaciones** de la nota. **Eliminar registro** es distinto: quita la nota de todos los registros en los que está.

## Encuentre una nota de nuevo

- **Notas** en la barra lateral se abre en **Tarjetas**, las más nuevas primero y agrupadas como "Creadas hoy", "Creadas esta semana" y así sucesivamente. **Búsqueda** allí encuentra títulos de notas, y **Filtrar** acota las tarjetas.
- Elija **Lista completa de notas** en el selector de vista para ver una tabla con **Título**, **Relaciones**, **Creada por** y **Creada el**.
- La pestaña **Notas** de cada registro lista sus notas, con su propia **Búsqueda**.
- **Buscar** en la barra lateral encuentra una nota por su título o su texto.

## Límites y lo que no puede hacer

| Límite | Detalle |
|---|---|
| Título | Obligatorio, de hasta {{ fact:notes.max_title_length }} caracteres. Uno más largo se rechaza al guardar |
| **Contenido** | Un atributo del sistema: no puede eliminarlo ni cambiar su tipo |
| Listas de verificación | Solo la **Descripción** de una tarea las tiene. En una nota, use una lista con viñetas |
| Imágenes en **Contenido** | PNG, JPEG, GIF o WebP, de hasta {{ fact:editor.max_image_size }} cada una |
| Quién ve una nota | Todos en el espacio de trabajo que pueden ver registros. No hay notas privadas |
| Búsqueda | **Búsqueda** en **Tarjetas** solo encuentra títulos. **Buscar** en la barra lateral también lee el texto de **Contenido** |
| Pestaña de una persona | Sin **Vincular** ni **Desvincular**. Edite las **Relaciones** de la nota |
| Borrar | Quita la nota de todos los registros. Pasa a **Registros eliminados**, vea [Restaure un registro eliminado](/es/help/records/restore-deleted-records) |
