---
title: Controlar dónde aparece un atributo
description: Visible en la lista ofrece un atributo como columna y Visible en el detalle lo muestra en el registro. Oculto con opción de mostrar lo esconde hasta agregarlo.
order: 3
updated: "2026-12-05"
related: [help/custom-fields/add-and-manage-fields, help/custom-fields/field-types-you-can-add, help/getting-started/find-anything-with-search-and-filters]
source: 8f871c7894b0
---

**Visible en la lista** ofrece un atributo como columna en la lista de su tipo de registro, y **Visible en el detalle** lo muestra en la página del registro. Ambos empiezan activados, y **Editar** en el menú de la fila del atributo, en **Configuración del espacio de trabajo**, **Atributos personalizados**, los cambia para todo el espacio de trabajo.

:::who
{{ fact:roles.can.fields.manage }}
:::

::::steps
1. Haga clic en el nombre de su espacio de trabajo arriba en la barra lateral, luego en **Configuración del espacio de trabajo** y en la pestaña **Atributos personalizados**.
2. Elija el tipo de registro a la izquierda.
3. Elija **Editar** en el menú de la fila del atributo.
4. Cambie los interruptores de **Ajustes** y haga clic en **Enviar**.
::::

![Los interruptores de Settings de un atributo de texto en el formulario Edit attribute: Visible in List, Visible in View, Toggleable Hidden, Encrypted y Unique Per Entity Type](/help-assets/custom-fields/control-where-a-field-appears-1.png)

Un atributo con los dos ajustes de visibilidad desactivados sigue apareciendo en los formularios de creación y edición. Úselo para valores que registra pero rara vez consulta.

## Qué hace cada ajuste

| Ajuste | Se ofrece para | Qué hace |
|---|---|---|
| Visible en la lista | Todos los tipos | Ofrece el atributo como columna de la lista. Se ve salvo que **Oculto con opción de mostrar** esté activado o una vista lo oculte |
| Visible en el detalle | Todos los tipos | Muestra el atributo en la página del registro y en los detalles de un registro que muestra Rela, el asistente de IA integrado |
| Oculto con opción de mostrar | Atributos con **Visible en la lista** activado | Deja la columna fuera de la lista hasta que alguien la agrega desde **Configuración de la vista**, **Agregar atributo a la vista** |
| Único por tipo de registro | Texto, Área de texto, Número, Correo electrónico, Número de teléfono, Enlace | Rechaza un valor que otro registro del tipo ya tiene, con un mensaje como `El valor "DE811569869" ya está asignado a otro registro.` |
| Cifrado | Texto, Número de teléfono, Selección | Guarda los valores cifrados. Actívelo al agregar el atributo, porque el interruptor queda bloqueado después de guardar |
| Permitir varios valores | Correo electrónico, Número de teléfono, Enlace, Registro | Permite varios valores por registro. En Correo electrónico, Número de teléfono y Enlace, **Máximo de valores** fija cuántos |
| Activar colores en las opciones | Selección, Campo de etiquetas | Da a cada opción un color, que se ve en sus insignias y, en una Selección, en las columnas del tablero |

La columna **Se ofrece para** lista los tipos que puede agregar. El atributo integrado **Dominios** de las empresas también tiene **Permitir varios valores**, y **Único por tipo de registro** activado y bloqueado, así que dos empresas no comparten un dominio.

## Filtrar y ordenar

Filtrar y ordenar no necesitan ningún ajuste. Una lista se puede filtrar por cualquier atributo salvo los de Área de texto, Editor de texto enriquecido y Selector de color, los cifrados y los archivados. Se puede ordenar por los mismos, salvo los de Correo electrónico, Número de teléfono, Enlace, Selección múltiple, Lista de casillas, Campo de etiquetas, Registro y **Dominios**. [Encuentre todo con búsqueda y filtros](/es/help/getting-started/find-anything-with-search-and-filters) explica cómo.

## Límites y lo que no puede hacer

| Límite | Detalle |
|---|---|
| Alcance | Los ajustes valen para todos en el espacio de trabajo. La **Configuración de la vista** de una vista aún puede agregar u ocultar una columna |
| **Cifrado** | No se puede activar ni desactivar después de guardar el atributo. Los atributos cifrados no se pueden filtrar ni ordenar |
| Ocultar de los formularios | No es posible. Cada atributo activo aparece en los formularios de creación y edición. Desactívelo para quitarlo |
