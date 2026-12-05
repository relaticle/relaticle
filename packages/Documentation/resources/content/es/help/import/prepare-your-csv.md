---
title: Prepare su archivo CSV
description: Guarde un CSV en UTF-8 con los nombres de columna en la primera fila y un registro por fila, y nombre cada columna como el atributo que llena.
order: 1
updated: "2026-12-04"
related: [help/import/what-each-record-type-needs, help/import/fix-import-errors, help/getting-started/import-your-existing-data]
source: 17842c21dd90
---

Guarde el archivo como CSV UTF-8, con los nombres de columna en la primera fila y un registro por fila, hasta {{ fact:import.max_rows }} filas y {{ fact:import.max_file_size }}. Nombre cada columna como el atributo que llena, para que la importación la asigne sola.

::::steps
1. Deje un solo tipo de registro en el archivo: {{ fact:import.record_types }}. Cada lista tiene su propia importación.
2. Escriba los nombres de columna en la primera fila. Una columna con el nombre de un atributo, como `Nombre`, `Dominios` o `Cargo`, se asigna a él sola. [Columnas que importa cada tipo de registro](/es/help/import/what-each-record-type-needs) las enumera.
3. Escriba cada valor en el formato de su atributo, según la tabla de abajo.
4. Guarde como CSV UTF-8. En Excel, elija **Archivo**, **Guardar como** y luego **CSV UTF-8**.
::::

## Formatos de valores

| Tipo de atributo | Escriba | Ejemplo |
|---|---|---|
| Texto, Enlace | El valor tal como debe leerse | `Head of Product` |
| Número, Moneda | Dígitos sin símbolo de moneda ni separador de miles | `24000.50` |
| Fecha | `AAAA-MM-DD`. Las fechas con el día o el mes primero también sirven si elige **Europeo** o **Estadounidense** en **Revisar** | `2027-02-15` |
| Fecha y hora | `AAAA-MM-DD HH:MM:SS`, leída en su propia zona horaria | `2027-01-10 09:00:00` |
| Correo electrónico, Dominios | Uno o varios valores, separados por comas | `karim@ramp.com, k@ramp.com` |
| Número de teléfono | El número tal como debe leerse | `+1 212 555 0101` |
| Selección, Opciones excluyentes, Botones de alternancia | Una etiqueta de opción, sin distinguir mayúsculas de minúsculas | `Qualification` |
| Selección múltiple, Lista de casillas | Etiquetas de opción, separadas por comas | `Referral, Event` |
| Campo de etiquetas | Etiquetas separadas por comas. Una etiqueta nueva se agrega a la lista | `enterprise, renewal` |
| Casilla, Interruptor | `true`, `false`, `yes`, `no`, `1` o `0` | `yes` |

Ponga entre comillas un valor que contenga una coma: `"Acme, Inc."`. Una celda vacía deja ese atributo vacío en un registro nuevo.

## Empiece desde una exportación

Una exportación de la misma lista sirve de plantilla. Haga clic en **Importar / Exportar** y luego en la exportación de esa lista. Su columna `ID` se asigna a **ID del registro**, con lo que la importación [actualiza esos registros](/es/help/import/update-existing-records) en lugar de agregar copias, y cada atributo personalizado tiene su propia columna. Las columnas de vínculo como **Responsable** contienen nombres en lugar de ID o correos, así que quíteles la asignación en **Asignar** con su **×**. Borre las filas que no va a cambiar, edite el resto e importe el archivo.

## Límites y lo que no puede hacer

| Límite | Detalle |
|---|---|
| Archivo | Un archivo CSV, hasta {{ fact:import.max_rows }} filas y {{ fact:import.max_file_size }}. Divida un archivo más grande e importe cada parte |
| Codificación | Solo UTF-8. Otra codificación se rechaza al cargar, con la primera fila que no se puede leer |
| Nombres de columna | Solo se conservan las letras de la a a la z, los dígitos, los espacios, `-` y `_`, así que `Teléfono` llega como `Telfono` y hay que asignarla a mano. Dos columnas con el mismo nombre se rechazan, y una columna sin nombre pasa a ser `Column_1`, `Column_2` y así sucesivamente |
| Filas vacías | Se omiten, estén donde estén en el archivo |
| Tipos de registro | Uno por archivo |
| Fechas | Un formato por columna: ISO, Europeo o Estadounidense |
| Números | Un separador decimal por columna. Con **Punto**, `1.500` se lee como 1,5, así que elija **Coma** para un archivo que escribe `1.500,00` |
