---
title: Corrija errores de importación
description: Qué significa cada carga rechazada y cada valor marcado, cómo corregirlo u omitirlo en Revisar y cómo descargar las filas que fallaron.
order: 4
updated: "2026-12-27"
related: [help/import/prepare-your-csv, help/import/what-each-record-type-needs, help/import/update-existing-records]
source: 9ceceecabd5b
---

Corrija u omita cada valor que la importación marca en **Revisar** antes de hacer clic en **Iniciar importación**, porque un valor que sigue marcado no se importa. Las filas que fallan durante la importación vuelven como CSV en **Descargar filas fallidas**, para que las corrija e importe solo esas filas.

:::who
{{ fact:roles.can.data.import }}
:::

## La carga se rechaza

El mensaje aparece debajo del área de carga.

| Mensaje | Solución |
|---|---|
| Se permiten como máximo {{ fact:import.max_rows }} filas. | Divida el archivo en partes de hasta {{ fact:import.max_rows }} filas e importe cada una |
| La fila 2 no es texto UTF-8. En Excel, elija Archivo > Guardar como > CSV UTF-8 y vuelva a cargar el archivo. | Guarde el archivo como CSV UTF-8, como indica el mensaje, y vuelva a cargarlo |
| La primera fila se lee como nombres de columna y este archivo no tiene filas debajo. Agregue un registro por fila y vuelva a cargar el archivo. | Escriba los nombres de columna en la primera fila y, debajo, un registro por fila |
| CSV file is empty | El archivo no tiene nombres de columna. Expórtelo de nuevo desde su origen. Este mensaje aparece en inglés |
| Se encontraron nombres de columna duplicados. | Cambie el nombre de una de las columnas que comparten nombre |

Un archivo de más de {{ fact:import.max_file_size }} se rechaza al cargarlo. Divídalo de la misma forma.

## Asignar no continúa

| Lo que ve | Solución |
|---|---|
| **Obligatorio: Nombre** (o **Título**) y **Continuar** desactivado | Asigne una columna a Nombre, o a Título en tareas y notas |
| **Evite crear registros duplicados** | Haga clic en **Volver** y asigne una columna de coincidencia, o en **Continuar sin asignar** para agregar cada fila como nueva. Vea [Actualice registros con una importación](/es/help/import/update-existing-records) |
| Una columna no se asignó | Abra su lista **Asignar a** y elija el atributo |

## Valores marcados en Revisar

Un valor marcado lleva un signo de advertencia, y su columna tiene un punto en la lista de la izquierda. Abra la columna y su pestaña **Requiere revisión**, y apunte al signo de advertencia para leer el mensaje.

::::steps
1. Escriba encima del valor, o elija una opción en un atributo de selección. La corrección se aplica a cada fila que tiene ese valor y lo pasa a **Modificados**.
2. O haga clic en **Omitir este valor** para importar esas filas sin él. Pasa a **Omitidos**.
3. Haga clic en **Continuar** cuando **Requiere revisión** muestre 0 en cada columna.
::::

| Mensaje | Solución |
|---|---|
| El campo Correos electrónicos no es un correo válido. | Corrija la dirección u omítala |
| Formato de número no válido. Se esperaba: Punto | Quite letras y símbolos de moneda. Si el archivo escribe `24,50`, ponga **Separador decimal** en **Coma** |
| Opción no válida. Debe ser una de: ... | Elija una de las opciones de la lista, o agregue primero la opción al atributo y vuelva a cargar el archivo |
| Formato de fecha no válido. Se esperaba: Estándar ISO | Ponga **Formato de fecha** en **Europeo** (día primero) o **Estadounidense** (mes primero). Luego corrija cada fecha que siga marcada |
| Este atributo admite como máximo 5 valores. | La celda tiene más valores que el **Máximo de valores** del atributo. Omítala, quite los valores sobrantes en el archivo o suba el máximo en **Atributos personalizados**, y vuelva a cargar |
| Sin coincidencias en Empresa para 'ramp.com' (buscado por ID del registro) | La columna tiene dominios, no IDs. Vuelva con **Volver** a **Asignar** y elija **Dominio** en **Buscar coincidencias por** |
| El valor debe ser verdadero o falso (se aceptan: true, false, 1, 0, yes, no). | Escriba `true`, `false`, `yes`, `no`, `1` o `0` |

Una fecha como `03/04/2027` se lee como 3 de abril con **Europeo** y como 4 de marzo con **Estadounidense**, así que elija el formato antes de corregir nada. Las fechas escritas como `AAAA-MM-DD` se leen de una sola forma.

## Filas que fallan durante la importación

**Importación completada** cuenta las filas fallidas, y **Descargar filas fallidas** las devuelve como CSV con sus columnas y una columna **Error de importación**. El mismo archivo queda en **Configuración del espacio de trabajo**, **Historial de importaciones**, **Filas fallidas**. Corrija esas filas e importe solo ellas. Las filas que funcionaron ya están guardadas.

| Error de importación | Solución |
|---|---|
| Name is required and was empty. | Escriba el nombre. Una celda obligatoria vacía no se marca en **Revisar** |
| Una fecha que no es válida para el formato elegido | Escriba la fecha como `AAAA-MM-DD`, ponga **Formato de fecha** en **Estándar ISO** para esa columna e importe la fila de nuevo |
| Un valor que ya tiene otro registro | Cada correo y cada dominio pertenece a un registro. Quite el valor o haga coincidir la fila con ese registro |

## Límites y lo que no puede hacer

| Límite | Detalle |
|---|---|
| Deshacer | No es posible. Importe primero unas pocas filas y revíselas |
| Valores marcados que se dejan así | No se importan, sin error. Un registro nuevo deja el atributo vacío, una actualización conserva el valor guardado, y un Nombre o Título marcado hace fallar una fila nueva |
| Fechas corregidas | Una fecha corregida en **Revisar** se importa con cualquier **Formato de fecha** |
| Archivo | Hasta {{ fact:import.max_rows }} filas y {{ fact:import.max_file_size }}. Vea [Prepare su archivo CSV](/es/help/import/prepare-your-csv) |
| Historial | El **Historial de importaciones** lista cada importación con sus filas totales, creadas, actualizadas, omitidas y fallidas |
