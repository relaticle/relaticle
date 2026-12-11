---
title: Agregar, editar, desactivar y eliminar atributos
description: Agregue un atributo en Atributos personalizados. Desactívelo para retirarlo con sus valores y elimínelo después desde el grupo Inactivos.
order: 2
updated: "2026-12-06"
related: [help/custom-attributes/field-types-you-can-add, help/custom-attributes/control-where-a-field-appears, help/getting-started/use-custom-attributes]
source: 262c88238877
---

Agregue un atributo en **Configuración del espacio de trabajo**, **Atributos personalizados** con **Agregar atributo** y un nombre de hasta {{ fact:attributes.max_name_length }} caracteres, y cámbielo con **Editar** en el menú de su fila. Para quitarlo allí, elija primero **Desactivar**, lo que conserva sus valores, y luego **Eliminar** en el grupo **Inactivos**, lo que borra cada valor para siempre.

:::who
{{ fact:roles.can.fields.manage }}
:::

::::steps
1. Haga clic en el nombre de su espacio de trabajo arriba en la barra lateral, luego en **Configuración del espacio de trabajo** y en la pestaña **Atributos personalizados**.
2. Elija el tipo de registro a la izquierda, por ejemplo **Empresas** u **Oportunidades**.
3. Haga clic en **Agregar atributo**, elija un **Tipo** y escriba un **Nombre**.
4. Para un tipo de opciones, haga clic en **Agregar opción** una vez por cada opción y póngale nombre.
5. Active cualquier ajuste que ofrezca el tipo, como **Activar colores en las opciones**, y haga clic en **Crear**.
::::

![La pestaña Custom attributes de empresas, con Domains marcado como System y Unique, y luego LinkedIn, ICP, Customer Tier y VAT Number](/help-assets/custom-attributes/add-and-manage-fields-1.png)

El atributo aparece de inmediato en los formularios, las páginas y las listas de ese tipo de registro, para todos en el espacio de trabajo. Desde una lista o un tablero también puede usar **Configuración de la vista**, **Agregar atributo a la vista**, **Crear atributo nuevo** para agregar uno con menos ajustes.

## Editar y reordenar

Elija **Editar** en el menú de una fila para abrir **Editar atributo** y luego haga clic en **Guardar cambios**. Puede cambiar el nombre (salvo en un atributo del sistema), los ajustes y las opciones, pero no el **Tipo**. Arrastre una fila por su asa para reordenar los atributos. Los formularios y las páginas de registro siguen ese orden.

## Desactivar y eliminar

**Desactivar** mueve un atributo al grupo **Inactivos** al final de la tabla. Sale de los formularios, las páginas de registro, las listas, los filtros y Rela, el asistente de IA integrado, y cada valor guardado se conserva. **Activar** en el mismo menú lo devuelve con sus valores.

**Eliminar** aparece solo en el menú de un atributo inactivo. El diálogo cuenta los registros que tienen un valor para él. Al hacer clic en **Eliminar atributo**, el atributo, sus opciones y cada valor que los registros tenían para él desaparecen, y nada los recupera.

También puede pedir a Rela que elimine un atributo, y cada paso espera su aprobación. {{ fact:roles.can.fields.manage }} Rela rechaza un atributo del sistema y un atributo activo para el que los registros aún tienen valores. Para ese propone primero desactivarlo y luego eliminarlo. Un atributo activo para el que ningún registro tiene valor, Rela lo puede eliminar de inmediato.

## Atributos del sistema

La insignia **Sistema** marca **Correos electrónicos** en las personas, **Dominios** en las empresas, **Monto**, **Fecha de cierre** y **Etapa** en las oportunidades, **Estado** y **Prioridad** en las tareas, y **Contenido** en las notas. El menú de su fila solo ofrece **Editar**, donde puede cambiar sus ajustes y las opciones de una selección como **Etapa**. No puede cambiarles el nombre, desactivarlos ni eliminarlos.

Cualquier otro atributo también ofrece **Desactivar**, y puede cambiarle el nombre. Eso incluye atributos que trae Relaticle, como **Cargo**, **Número de teléfono** y **LinkedIn** en las personas e **ICP** en las empresas.

## Límites y lo que no puede hacer

| Límite | Detalle |
|---|---|
| Nombres | Hasta {{ fact:attributes.max_name_length }} caracteres. Un nombre que ese tipo de registro ya usa se rechaza, aunque cambien las mayúsculas |
| Tipo | Fijo una vez guardado el atributo |
| Atributos por tipo de registro | {{ fact:attributes.max_per_record_type }}, contando los inactivos y los del sistema |
| Eliminar | En la página de configuración, solo desde el grupo **Inactivos**. Siempre es permanente, sin deshacer |
| Atributos del sistema | No se pueden renombrar, cambiar de tipo, desactivar ni eliminar |
