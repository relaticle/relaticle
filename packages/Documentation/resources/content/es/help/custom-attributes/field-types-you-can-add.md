---
title: Tipos de atributo que puede agregar
description: Puede agregar atributos de texto, número, moneda, correo, teléfono, enlace, fecha, opciones, sí o no, color y registro. El tipo no cambia tras guardar.
order: 1
updated: "2026-12-11"
related: [help/custom-attributes/add-and-manage-fields, help/custom-attributes/control-where-a-field-appears, help/custom-attributes/edit-the-options-in-a-select-field]
source: b40531b11df3
---

Puede agregar atributos de texto, número, moneda, correo electrónico, teléfono, enlace, fecha, opciones, sí o no, color y enlace a un registro. El **Tipo** que elija decide cómo se ingresan, muestran, filtran y ordenan los valores, y no se puede cambiar después de guardar el atributo.

## Texto y números

| Tipo | Úselo para |
|---|---|
| Texto | Un valor corto de una línea, como una región o un número de IVA |
| Texto largo | Unas líneas de texto sin formato |
| Editor de texto enriquecido | Texto con formato, títulos y listas |
| Número | Un número simple, como la cantidad de empleados o una puntuación |
| Moneda | Un monto en una moneda. **Ajustes de moneda** fijan la **Moneda**, la **Presentación** como símbolo o código y los **Decimales** |

## Correo, teléfono y web

| Tipo | Úselo para |
|---|---|
| Correo electrónico | Direcciones de correo, con el formato comprobado |
| Número de teléfono | Números de teléfono |
| Enlace | Direcciones web, como un sitio o un perfil de LinkedIn |

## Fechas

| Tipo | Úselo para |
|---|---|
| Fecha | Un día, como una fecha de renovación |
| Fecha y hora | Un día y una hora, como una demostración |

## Opciones

Cada uno de estos, salvo Etiquetas, necesita al menos una opción antes de que **Crear** lo guarde. [Editar las opciones de un atributo de selección](/es/help/custom-attributes/edit-the-options-in-a-select-field) explica cómo cambiarlas después.

| Tipo | Úselo para |
|---|---|
| Selección | Una opción de una lista, como un nivel o un sector |
| Estado | Una opción de una lista, como la fase de una renovación. Cada opción puede tener una **Categoría**: Sin empezar, Empezado, Completado o Cancelado |
| Selección múltiple | Varias opciones de una lista |
| Opciones excluyentes | Una opción, con todas visibles a la vez |
| Botones de alternancia | Una opción, mostrada como una fila de botones |
| Lista de casillas | Varias marcas de una lista fija |
| Etiquetas | Etiquetas escritas libremente, con sus opciones ofrecidas como sugerencias |

## Sí o no, color y enlaces a registros

| Tipo | Úselo para |
|---|---|
| Casilla | Una sola marca |
| Interruptor | Un interruptor de encendido y apagado, como una marca ICP en las empresas |
| Selector de color | Un valor de color |
| Registro | Un enlace de un solo sentido a otro registro. **Tipo de registro relacionado** fija a qué tipo de registro apunta |
| Relación | Un enlace que ambos registros pueden mostrar. **Cuántos registros** fija cuántos registros tiene cada lado. Complete el campo **Nombre en**, por ejemplo **Nombre en empresas**, para mostrar el enlace también en el tipo relacionado |

## Límites y lo que no puede hacer

| Límite | Detalle |
|---|---|
| Cambiar el tipo | No es posible después de guardar el atributo. Agregue un atributo nuevo con el tipo correcto |
| Dominio | Solo el atributo integrado **Dominios** de las empresas tiene este tipo. No puede agregar uno |
| Varios valores por registro | Solo Correo electrónico, Número de teléfono, Enlace y Registro ofrecen **Permitir varios valores** |
| Filtrar | Los atributos de Texto largo, Editor de texto enriquecido y Selector de color no se pueden filtrar, y tampoco uno cifrado antiguo |
| Ordenar | Los atributos de Correo electrónico, Número de teléfono, Enlace, Selección múltiple, Lista de casillas, Etiquetas y Registro no se pueden ordenar, ni **Dominios** ni nada que no se pueda filtrar |
| Subida de archivos | Ningún tipo guarda archivos |
