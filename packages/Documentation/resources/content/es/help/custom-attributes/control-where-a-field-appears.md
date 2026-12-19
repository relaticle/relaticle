---
title: Controlar dónde aparece un atributo
description: Cada atributo activo aparece en formularios, registros, listas, exportaciones y Rela. La configuración de la vista de cada lista elige sus columnas.
order: 3
updated: "2026-12-06"
related: [help/custom-attributes/add-and-manage-fields, help/custom-attributes/field-types-you-can-add, help/getting-started/find-anything-with-search-and-filters]
source: 87474a958c4c
---

Un atributo activo aparece en todos los lugares donde aparece su tipo de registro: los formularios de creación y edición, la página del registro, la lista, las exportaciones y Rela, el asistente de IA integrado. Ningún ajuste del atributo lo oculta de uno de esos lugares.

Para ocultar una columna, use la **Configuración de la vista** de la lista. Para quitar un atributo de todos los lugares, elija **Desactivar** en **Configuración del espacio de trabajo**, **Atributos personalizados**. Sus valores se conservan.

## Elegir las columnas de una lista

::::steps
1. Abra la lista, por ejemplo **Empresas**.
2. Haga clic en **Configuración de la vista** encima de ella.
3. Arrastre una columna para moverla, o abra su menú y elija **Ocultar de la vista**.
4. Elija **Agregar atributo a la vista** para volver a mostrar un atributo oculto como columna.
::::

Mientras no la cambie, una lista muestra una columna por cada atributo activo. Su elección de columnas es solo suya, y una vista guardada abierta la conserva. Ocultar una columna solo cambia la lista. El formulario y la página del registro siguen mostrando el atributo.

## Ajustes por tipo

:::who
{{ fact:roles.can.fields.manage }}
:::

El formulario de un atributo en **Atributos personalizados** muestra solo los ajustes que admite su tipo.

| Ajuste | Se ofrece para | Qué hace |
|---|---|---|
| Activar colores en las opciones | Selección, Selección múltiple, Etiquetas | Da a cada opción un color, que se ve en sus insignias y, en una Selección, en las columnas del tablero |
| Permitir varios valores | Correo electrónico, Número de teléfono, Enlace, Registro | Permite varios valores por registro |
| Máximo de valores | Correo electrónico, Número de teléfono, Enlace | Limita los valores de un registro, hasta 20. Aparece cuando **Permitir varios valores** está activado |
| Único por tipo de registro | Texto, Texto largo, Número, Correo electrónico, Número de teléfono, Enlace | Rechaza un valor que otro registro del tipo ya tiene, con un mensaje como `El valor "DE811569869" ya está asignado a otro registro.` |

La columna **Se ofrece para** lista los tipos que puede agregar. El atributo integrado **Dominios** de las empresas también admite varios valores, y su **Único por tipo de registro** está activado y bloqueado, así que dos empresas no comparten un dominio.

## Filtrar y ordenar

Filtrar y ordenar no necesitan ningún ajuste. Una lista se puede filtrar por cualquier atributo salvo los de Texto largo, Editor de texto enriquecido y Selector de color, los cifrados antiguos y los desactivados. Se puede ordenar por los mismos, salvo los de Correo electrónico, Número de teléfono, Enlace, Selección múltiple, Lista de casillas, Etiquetas, Registro y **Dominios**. [Encuentre todo con búsqueda y filtros](/es/help/getting-started/find-anything-with-search-and-filters) explica cómo.

## Límites y lo que no puede hacer

| Límite | Detalle |
|---|---|
| Alcance | La elección de columnas en **Configuración de la vista** es solo suya. El atributo en sí se muestra para todos en el espacio de trabajo |
| Ocultar en un solo lugar | No es posible. Desactive el atributo para quitarlo de formularios, páginas de registro, listas, exportaciones y Rela |
| Atributos obligatorios | Ningún atributo puede ser obligatorio, así que un registro siempre se guarda con sus atributos vacíos |
| Cifrado | Los atributos nuevos nunca se cifran. Uno cifrado antes sigue cifrado, y no se puede filtrar ni ordenar |
