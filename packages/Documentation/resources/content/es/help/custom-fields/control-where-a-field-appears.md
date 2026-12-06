---
title: Controlar dónde aparece un atributo
description: Cada atributo activo aparece en formularios, páginas de registro, listas, exportaciones y Rela. La configuración de cada vista elige sus columnas.
order: 3
updated: "2026-12-05"
related: [help/custom-fields/add-and-manage-fields, help/getting-started/find-anything-with-search-and-filters]
---

Un atributo activo aparece en todos los lugares donde aparece su tipo de
registro. Eso incluye los formularios de creación y edición, la página del
registro, la lista, las exportaciones y Rela. Ningún ajuste del atributo lo
oculta en uno de esos lugares. Para quitar un atributo de todos ellos,
desactívelo en la página **Atributos personalizados**. Sus valores se conservan.

## Elija las columnas que muestra una lista

Cada lista elige sus propias columnas. Mientras no la cambie, una lista muestra
una columna por cada atributo activo.

1. Abra la lista, por ejemplo **Empresas**.
2. Haga clic en **Configuración de la vista** en la barra de herramientas.
3. Arrastre una columna para moverla, o abra su menú y elija **Ocultar de la
   vista**.
4. Elija **Agregar atributo a la vista** para volver a mostrar como columna un
   atributo oculto.

Las columnas que elige son solo suyas, y una vista guardada abierta las
conserva. Ocultar una columna solo cambia la lista. El formulario y la página
del registro siguen mostrando el atributo. Consulte
[Encuentre todo con búsqueda y filtros](/es/help/getting-started/find-anything-with-search-and-filters)
para saber más de las vistas guardadas.

## Filtros y orden

- Los **filtros** no necesitan ningún ajuste. Puede filtrar una lista por la
  mayoría de los atributos desde la fila de filtros que hay sobre ella. Los
  atributos de Área de texto, Editor de texto enriquecido y Selector de color no
  tienen filtro, ni tampoco un atributo antiguo cifrado. Consulte
  [Encuentre todo con búsqueda y filtros](/es/help/getting-started/find-anything-with-search-and-filters).
- La **búsqueda** no necesita ningún ajuste. Rela y el MCP server comparan los
  valores de los atributos de Texto, Área de texto, Correo electrónico, Número de
  teléfono, Enlace, Dominio y Selector de color. Omiten los atributos de
  selección, de registro, de Editor de texto enriquecido, de número, de fecha y
  de moneda. La búsqueda de la barra lateral compara nombres y títulos.
- El **orden** funciona en las columnas de texto, número, moneda y fecha. Las
  columnas de varios valores y de tipo contacto (correos, teléfonos, enlaces) no
  se ordenan.

## Ajustes por tipo

El formulario de un atributo muestra solo los ajustes que admite su tipo.

| Ajuste | Tipos | Qué hace |
|--------|-------|----------|
| Activar colores en las opciones | Selección, Selección múltiple, Campo de etiquetas | Da un color a cada opción, que se muestra como insignias en las listas y en el tablero |
| Permitir varios valores | Correo electrónico, Número de teléfono, Enlace, Dominio, Registro | Permite que un registro tenga varios valores |
| Máximo de valores | Correo electrónico, Número de teléfono, Enlace, Dominio | Limita los valores de un registro, hasta 20. Aparece cuando **Permitir varios valores** está activado |
| Único por tipo de registro | Texto, Área de texto, Número, Correo electrónico, Número de teléfono, Enlace | Dos registros de este tipo no pueden compartir un valor. Así evitan duplicados los atributos Dominios y Correos electrónicos |

En los atributos de Sistema no puede cambiar **Único por tipo de registro**.
Ningún atributo puede ser obligatorio, así que un registro siempre se guarda
aunque sus atributos estén vacíos.

Los atributos nuevos nunca se cifran. Un atributo que ya estaba cifrado sigue
cifrado, y no se puede filtrar ni ordenar.
