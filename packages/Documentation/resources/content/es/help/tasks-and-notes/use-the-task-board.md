---
title: Use el tablero de tareas
description: El tablero muestra una tarjeta por tarea y, al principio, una columna por Estado. Arrastre una tarjeta a otra columna o use Mover a para cambiar su estado.
order: 2
updated: "2026-12-11"
related: [help/tasks-and-notes/work-with-tasks, help/custom-attributes/edit-the-options-in-a-select-field, help/records/restore-deleted-records]
source: 73154267c8e5
---

El tablero de tareas empieza con una columna por **Estado**, y al arrastrar una tarjeta a otra columna cambia el estado de la tarea. Para abrirlo, haga clic en **Tareas** en la barra lateral y elija **Tablero** en el selector de vista.

:::who
{{ fact:roles.can.records.update }}
:::

::::steps
1. Haga clic en **Tareas** en la barra lateral, abra el selector de vista, que muestra **Lista completa de tareas**, y elija **Tablero**.
2. Arrastre una tarjeta a otra columna. O haga clic en el botón **Acciones** de la tarjeta (tres puntos), luego en **Mover a** y en un estado. El cambio se guarda al momento.
3. Para agregar una tarea en un estado, haga clic en el botón con el signo más, **Agregar tarea**, en esa columna. **Crear tarea** en la cabecera empieza en la primera columna visible.
4. Para ver quién se encarga de qué, haga clic en **Configuración de la vista**, luego en **Carriles**, y elija **Asignado**.
::::

![El tablero de tareas con las columnas To do, In progress y Done, tarjetas con banderas de prioridad, etiquetas de vencimiento y avatares de los asignados](/help-assets/tasks-and-notes/use-the-task-board-1.png)

## Lea una tarjeta

Una tarjeta muestra el título de la tarea, el comienzo de su descripción, el avance de su lista de verificación, una bandera para **Prioridad**, una etiqueta para **Fecha de vencimiento** y los avatares de los asignados. La etiqueta de fecha dice "Vence hoy" o "Vence mañana", muestra una fecha posterior tal cual y agrega "(vencida)" a una pasada. Elija lo que muestran las tarjetas en **Atributos visibles**, dentro de **Configuración de la vista**.

El menú **Acciones** de una tarjeta tiene **Copiar URL de la tarea**, **Copiar ID de la tarea**, **Editar**, **Mover a** y **Eliminar**. Haga clic en la tarjeta para editarla.

## Carriles por asignado

Con **Carriles** en **Asignado**, cada miembro que tiene una tarea en el tablero recibe una fila de columnas, y las tareas sin nadie asignado quedan en **Sin asignar**. Arrastre una tarjeta al carril de otro miembro para pasársela. Ese miembro reemplaza al del carril que dejó la tarjeta, y el resto de asignados de la tarea se mantiene.

## Organice el tablero para usted

Haga clic en **Filtrar** para acotar el tablero, por ejemplo seleccionando un miembro en **Asignados**. Haga clic en **Ordenar** para ordenar las tarjetas de cada columna. Sin un criterio de ordenación, las tarjetas conservan el orden en que las arrastró.

Arrastre la cabecera de una columna a la izquierda o a la derecha para mover ese estado. También puede reordenar los estados en **Columnas visibles**, dentro de **Configuración de la vista**, donde **Subir** y **Bajar** también funcionan. Desactive allí un estado para ocultar su columna, o active **Sin Estado** para las tareas que no tienen uno. Los botones al final de la fila de filtros son **Columnas contraídas**, **Columnas expandidas**, **Tarjetas compactas** y **Tarjetas completas**.

Este diseño, sus filtros, su orden y sus carriles se guardan solo para usted. Elija **Crear vista nueva** en el selector de vista para conservarlo como una vista que solo usted ve.

**Agrupado por**, en **Configuración de la vista**, puede formar las columnas con otro atributo de opciones, como **Prioridad**. Arrastrar una tarjeta cambia entonces ese atributo. El resto de esta página supone que el tablero está agrupado por **Estado**.

## Cambie los estados

Las columnas son las opciones del atributo **Estado** de las tareas: al principio Por hacer, En curso y Hecha. Haga clic en **Agregar columna (estado)** al final del tablero para agregar uno. Haga clic en la cabecera de una columna para renombrarla, cambiar su color, ocultarla o contraerla, o haga clic en **Eliminar columna (estado)**. **Confeti** en ese menú lanza confeti en la pantalla de quien mueva una tarjeta a ese estado, para todo el espacio de trabajo. También puede [editar las opciones en Atributos personalizados](/es/help/custom-attributes/edit-the-options-in-a-select-field).

## Límites y lo que no puede hacer

| Límite | Detalle |
|---|---|
| Editar estados | {{ fact:roles.can.fields.manage }} Cuentan agregar, renombrar, eliminar, cambiar colores y **Confeti** |
| **Hecha** | Puede renombrarla. Mientras sea el único estado en la sección **Completado** de **Estado**, su menú no tiene **Eliminar columna (estado)**, porque una tarea necesita un estado que la marque como completada |
| Reordenar a mano | No mientras haya un orden. Arrastrar dentro de una columna muestra "Las tarjetas están ordenadas por" y el campo. Quite el orden primero |
| Carriles | **Sin carriles** o **Asignado**. Una tarea con dos asignados aparece en los dos carriles |
| Columnas largas | Las tarjetas se cargan por páginas. Desplácese hacia abajo en una columna para cargar las siguientes. Con carriles, una columna de un carril que tiene más tarjetas termina con **Mostrar** y el número de tarjetas restantes, como "Mostrar 3 más" |
| Su diseño | El orden de columnas, las columnas ocultas, los filtros, el orden y los carriles son solo suyos. El orden propio del atributo **Estado** es el punto de partida de todos los miembros |
| Eliminar una tarjeta | Mueve la tarea a **Registros eliminados**. Vea [Restaure un registro eliminado](/es/help/records/restore-deleted-records) |
