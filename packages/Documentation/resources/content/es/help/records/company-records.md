---
title: Trabaje con registros de empresas
description: Un registro de empresa contiene una empresa, su responsable y sus dominios, y su página reúne las personas, tareas, notas y cambios vinculados a ella.
order: 1
updated: "2026-12-25"
related: [help/records/people-records, help/getting-started/create-your-first-company, help/records/see-who-changed-a-record]
source: 4e77b8a3cd6b
---

Un registro de empresa contiene una empresa a la que vende o con la que trabaja: su responsable, hasta {{ fact:records.max_domains }} dominios de forma predeterminada, su LinkedIn y cada persona, tarea y nota vinculada a ella. Para cambiar sus detalles, ábrala desde **Empresas** en la barra lateral y haga clic en **Editar**.

:::who
{{ fact:roles.can.records.update }}
:::

::::steps
1. Haga clic en **Empresas** en la barra lateral. **Lista completa de empresas** muestra cada empresa, la más reciente primero.
2. Haga clic en el nombre de una empresa para abrir su página, o en **Abrir vista previa** junto al nombre para leerla en un panel lateral sin salir de la lista.
3. Para cambiarla, haga clic en **Editar**, cambie **Nombre**, **Responsable**, **ICP**, **Dominios**, **LinkedIn** o sus propios atributos y haga clic en **Guardar cambios**.
4. Para agregar a una persona que trabaja allí, abra la pestaña **Personas** y haga clic en **Crear persona**. La persona queda vinculada a esta empresa.
::::

![Una página de empresa con los Detalles a la izquierda y las pestañas Overview, Activity, People, Tasks, Notes, Emails y Meetings a la derecha](/help-assets/records/company-records-1.png)

## Los campos

| Campo | Qué contiene |
|---|---|
| **Nombre** | El nombre de la empresa. El único campo obligatorio |
| **Responsable** | El miembro a cargo de la empresa. **Crear empresa** lo asigna a usted |
| **ICP** | Un interruptor para "encaja en nuestro perfil de cliente ideal", útil como filtro de lista |
| **Dominios** | Los dominios web de la empresa. La importación reconoce empresas existentes por ellos |
| **LinkedIn** | La página de LinkedIn de la empresa |

Cada atributo personalizado que su espacio de trabajo agrega para empresas aparece aquí también.

## La página del registro

A la izquierda están **Detalles**, **Información del registro** (quién creó la empresa y cuándo) y, con la sincronización de correo y calendario activa, **Inteligencia de comunicación**. Encima están **Editar** y el botón **Acciones** (tres puntos) con **Copiar URL de la página**, **Copiar ID del registro** y **Eliminar registro**. Debajo del nombre, dos botones de icono agregan una nota o una tarea vinculada, y **Redactar correo electrónico** aparece junto a ellos cuando el correo está activo. Cuando su plan incluye [secuencias](/es/help/sequences/enroll-people-in-a-sequence), ahí está también **Inscribir en una secuencia**.

| Pestaña | Qué muestra |
|---|---|
| **Resumen** | La página se abre aquí: lo destacado, la próxima tarea por vencer y la actividad, las notas, las tareas y los correos más recientes, cada uno con **Ver todo** |
| **Actividad** | Los cambios en la empresa, los más recientes primero, de los últimos {{ fact:activity.retention_days }} días. Consulte [Vea quién cambió un registro](/es/help/records/see-who-changed-a-record) |
| **Personas** | Las personas de esta empresa, con **Crear persona** y **Búsqueda** |
| **Tareas**, **Notas** | Las tareas y notas vinculadas aquí, con **Crear tarea** o **Crear nota**, **Vincular** para una que ya existe y **Búsqueda** |
| **Correos electrónicos**, **Reuniones** | Los correos y las reuniones vinculados a la empresa, cuando la sincronización de correo y calendario está activa |

## Límites y lo que no puede hacer

| Límite | Detalle |
|---|---|
| Nombre | Obligatorio |
| Dominios | Hasta {{ fact:records.max_domains }} por empresa, salvo que se cambie **Máximo de valores** en el atributo. Cada dominio pertenece a una sola empresa. Uno que ya tiene otra empresa se rechaza con "ya está asignado a otro registro" |
| Eliminar **Dominios** | **Dominios** es un atributo marcado como **Sistema**. Puede editarlo en **Atributos personalizados**, pero no eliminarlo. **ICP** y **LinkedIn** se pueden desactivar |
| Responsable | Un miembro por empresa |
| Oportunidades | La página de la empresa no tiene pestaña de oportunidades. Filtre **Oportunidades** por **Empresa** para verlas |
| Logo | Se obtiene del dominio de la empresa en las instalaciones que tienen configurada una fuente de logos. No se puede subir uno |
| Eliminar una empresa | Sus personas, oportunidades, tareas y notas se mantienen. Vea [Restaure un registro eliminado](/es/help/records/restore-deleted-records) |
