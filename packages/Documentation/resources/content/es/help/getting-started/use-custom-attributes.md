---
title: Use atributos personalizados
description: Un atributo personalizado guarda un valor sin lugar propio, como el origen de un lead. Agréguelo en el espacio de trabajo, en Atributos personalizados.
order: 5
updated: "2026-12-06"
related: [help/custom-attributes/add-and-manage-fields, help/custom-attributes/field-types-you-can-add, help/getting-started/find-anything-with-search-and-filters]
source: 37f90361282a
---

Un atributo personalizado guarda un valor sin lugar propio en Relaticle, como el origen de un lead, y aparece en los formularios de ese tipo de registro al guardarlo. En **Configuración del espacio de trabajo**, **Atributos personalizados**, elija el tipo de registro, haga clic en **Agregar atributo**, elija un **Tipo**, escriba un **Nombre** y haga clic en **Crear**.

:::who
{{ fact:roles.can.fields.manage }}
:::

::::steps
1. Haga clic en el nombre de su espacio de trabajo arriba en la barra lateral, luego en **Configuración del espacio de trabajo** y en la pestaña **Atributos personalizados**.
2. Elija el tipo de registro a la izquierda: **Oportunidades**, **Personas**, **Empresas**, **Notas** o **Tareas**.
3. Haga clic en **Agregar atributo**.
4. Elija un **Tipo**, como Texto, Número, Moneda, Fecha, Selección o Enlace, y escriba un **Nombre**.
5. Para Selección y los demás tipos de opciones, haga clic en **Agregar opción** una vez por cada opción y póngale nombre.
6. Haga clic en **Crear**.
::::

![La pestaña Custom attributes de oportunidades, con Amount, Close Date y Stage marcados como System y un atributo Lead Source de tipo Select](/help-assets/getting-started/use-custom-attributes-1.png)

El atributo aparece de inmediato en los formularios, las páginas y las listas de ese tipo de registro.

![El formulario Create Opportunity con el nuevo atributo Lead Source justo debajo de Stage](/help-assets/getting-started/use-custom-attributes-2.png)

## Límites y lo que no puede hacer

| Límite | Detalle |
|---|---|
| Nombres | Hasta {{ fact:attributes.max_name_length }} caracteres, únicos dentro de un tipo de registro. Un nombre que ya se usa se rechaza con "El campo nombre ya ha sido registrado." |
| Tipos de opciones | Necesitan al menos una opción antes de que **Crear** los guarde |
| Filtrar | Todo atributo se puede filtrar, salvo los de Texto largo, Editor de texto enriquecido y Selector de color, los cifrados antiguos y los desactivados |
| Quitar | Desactive primero el atributo. **Eliminar** aparece solo cuando está desactivado, y borra cada valor guardado. Consulte [Agregar, editar, desactivar y eliminar atributos](/es/help/custom-attributes/add-and-manage-fields) |
| Ajustes | Cada tipo ofrece los suyos. [Controlar dónde aparece un atributo](/es/help/custom-attributes/control-where-a-field-appears) los lista |
| Atributos del sistema | No se pueden quitar. [Agregar, editar, desactivar y eliminar atributos](/es/help/custom-attributes/add-and-manage-fields#atributos-del-sistema) los lista |
| Tipos | [Tipos de atributo que puede agregar](/es/help/custom-attributes/field-types-you-can-add) los lista todos |
