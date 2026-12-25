---
title: Cree y asigne una tarea
description: Una tarea guarda un seguimiento y admite estado, prioridad, vencimiento y asignados. Pulse Crear tarea en Tareas o en la pestaña Tareas de un registro.
order: 1
updated: "2026-12-25"
related: [help/tasks-and-notes/use-the-task-board, help/tasks-and-notes/take-notes-on-your-records, help/records/restore-deleted-records]
source: 2e77cbf16e09
---

Haga clic en **Crear tarea** en **Tareas** o en la pestaña **Tareas** de un registro, escriba un **Título**, elija uno o más **Asignados** y haga clic en **Crear**. Cada miembro que agregue recibe un aviso en la aplicación, salvo que lo haya desactivado o se haya agregado a sí mismo.

:::who
{{ fact:roles.can.records.create }}
:::

::::steps
1. Haga clic en **Tareas** en la barra lateral y luego en **Crear tarea**. En la página de un registro, abra su pestaña **Tareas** y haga clic allí en **Crear tarea**.
2. Escriba un **Título**. Es el único campo obligatorio.
3. Indique **Estado**, **Prioridad** y **Fecha de vencimiento** si la tarea los necesita.
4. En **Asignados**, elija uno o más miembros. En **Relaciones**, vincule las empresas, personas y oportunidades de las que trata la tarea.
5. Escriba los detalles en **Descripción**. Escriba `/` para agregar un encabezado, una lista, una lista de verificación o una imagen.
6. Haga clic en **Crear**, o en **Crear y crear otro** para agregar la siguiente.
::::

## Los campos

| Campo | Qué contiene |
|---|---|
| **Título** | Lo que hay que hacer. El único campo obligatorio |
| **Estado** | Por hacer, En curso o Hecha al principio. Son las columnas del tablero por defecto |
| **Prioridad** | Baja, Media o Alta al principio |
| **Fecha de vencimiento** | Una fecha y una hora. De ella dependen la etiqueta de vencida, el orden en **Inicio** y el resumen diario |
| **Asignados** | Cualquier número de miembros de este espacio de trabajo |
| **Relaciones** | Las empresas, personas y oportunidades de las que trata la tarea |
| **Descripción** | Texto con formato, con listas de verificación e imágenes |

Cada atributo personalizado que su espacio de trabajo agregue a las tareas aparece debajo de estos.

## Edite, complete o elimine una tarea

Haga clic en el título de una tarea en la lista para abrirla, cambie lo que necesite y haga clic en **Guardar cambios**. Para terminarla, ponga **Estado** en **Hecha**, arrastre su tarjeta a **Hecha** en [el tablero de tareas](/es/help/tasks-and-notes/use-the-task-board) o haga clic en **Marcar como completada** junto a ella en **Inicio**. Para eliminar tareas, márquelas en la lista y elija **Más**, **Borrar seleccionados**. En el tablero, haga clic en **Eliminar** en el menú **Acciones** de una tarjeta. Una tarea eliminada se puede [restaurar](/es/help/records/restore-deleted-records).

## Encuentre sus tareas

- **Inicio** tiene un panel **Tareas** con hasta {{ fact:tasks.home_max_items }} de sus tareas abiertas, primero las que vencen antes. **Ver todas** abre la lista filtrada por las tareas asignadas a usted.
- En **Tareas**, haga clic en **Filtrar**, elija **Asignados** y **es cualquiera de**, y luego un miembro. **Agrupar** reúne las filas por **Estado** o **Prioridad**.
- La **Búsqueda global** de la barra lateral encuentra una tarea por su título. La pestaña **Tareas** de un registro tiene su propia **Búsqueda**.

## Notificaciones

Abra **Configuración** desde el menú de su avatar y luego **Notificaciones**.

- **Asignaciones de tareas** le avisa cuando otra persona lo agrega a una tarea. La columna **Aplicación** está activada al principio, y **Correo electrónico** está desactivada hasta que la active.
- El **Resumen diario** le envía un correo hacia las {{ fact:tasks.digest_hour }} en su zona horaria, con sus tareas abiertas vencidas o que vencen hoy. Está activado al principio. Desactive **Activar resumen diario** para detenerlo. Cada espacio de trabajo envía el suyo, y solo cuando tiene algo que listar.

## Límites y lo que no puede hacer

| Límite | Detalle |
|---|---|
| Título | Obligatorio |
| **Estado** y **Prioridad** | Atributos del sistema: puede renombrar y agregar sus opciones en **Atributos personalizados**, pero no eliminarlos ni cambiar su tipo |
| **Hecha** | Un estado marca una tarea como completada porque está en la sección **Completado** de **Estado**, así que puede renombrar Hecha libremente. **Inicio** y el resumen diario tratan como terminadas las tareas en **Completado** y **Cancelado**. **Estado** conserva al menos un estado completado: el tablero, la página de configuración y Rela, el asistente de IA integrado, no dejan eliminar el último ni sacarlo de **Completado** |
| Tareas de una [secuencia](/es/help/sequences/work-through-the-steps) | Al marcar una como hecha se registra su paso. Cuando la secuencia termina o sigue sin ella, la tarea sale de sus listas. No se elimina |
| Imágenes en **Descripción** | PNG, JPEG, GIF o WebP, de hasta {{ fact:editor.max_image_size }} cada una |
| Panel de **Inicio** | Muestra hasta {{ fact:tasks.home_max_items }} tareas. **Ver todas** lista el resto |
| Aviso de asignación | Solo lo reciben los miembros recién agregados a una tarea, y solo si tienen activada **Asignaciones de tareas**. Nadie recibe aviso cuando se acerca una fecha de vencimiento, salvo por el resumen |
| Resumen diario | Solo se envía a los miembros que iniciaron sesión en los últimos {{ fact:tasks.digest_active_days }} días |
| Vínculos | Una tarea se vincula a empresas, personas y oportunidades. No hay subtareas ni tareas que se repitan |
| Búsqueda en la lista | La lista **Tareas** no tiene cuadro de búsqueda. Use la **Búsqueda global** o **Filtrar** |
