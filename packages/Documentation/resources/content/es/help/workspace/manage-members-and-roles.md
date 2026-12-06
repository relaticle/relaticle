---
title: Administre miembros y roles
description: Propietarios y administradores invitan, cambian roles y quitan miembros en la pestaña Miembros. Todos salvo el propietario son Administrador, Miembro o Lector.
order: 1
updated: "2026-12-06"
related: [help/getting-started/invite-your-team, help/workspace/rename-or-delete-your-workspace]
source: 972d10c56a05
---

Los propietarios y administradores invitan a miembros, cambian roles y quitan miembros en la pestaña **Miembros** de **Configuración del espacio de trabajo**, con hasta {{ fact:members.max_invites }} direcciones de correo electrónico a la vez. Solo el propietario puede nombrar administrador a alguien, cambiar el rol de un administrador o quitar a otro administrador.

:::who
{{ fact:roles.can.members.manage }}
:::

::::steps
1. Haga clic en el nombre de su espacio de trabajo en la parte superior de la barra lateral, luego en **Configuración del espacio de trabajo** y en la pestaña **Miembros**.
2. Haga clic en **Invitar miembros del espacio de trabajo**.
3. Pegue las direcciones en **Direcciones de correo electrónico**, separadas por una coma, un espacio o un salto de línea.
4. Elija en **Invitar como** el rol con el que todos se unen. **Comparar roles**, a su lado, abre la tabla de abajo.
5. Haga clic en **Enviar invitaciones**.
::::

## Los cuatro roles

{{ fact:roles.matrix }}

Todos salvo el propietario tienen un solo rol: Administrador, Miembro o Lector. El propietario no es un rol que usted asigna. El propietario del espacio de trabajo lleva la insignia **Propietario** en la lista y no tiene un rol que cambiar. No puede salir del espacio de trabajo, y nadie puede quitarlo. La facturación, renombrar y eliminar el espacio de trabajo y nombrar administradores quedan en manos del propietario.

## Invitaciones

Una invitación aparece de inmediato al principio de la lista **Miembros**, marcada como **Invitación pendiente**, con el rol que otorga y el tiempo que le queda. Dura {{ fact:members.invitation_expiry_days }} días y después muestra **Invitación vencida**. El menú de la fila ofrece **Reenviar**, que envía un correo nuevo y reinicia el tiempo, y **Revocar**, que la anula.

![La lista Miembros con un correo invitado marcado como invitación pendiente encima de las personas que ya se unieron](/help-assets/workspace/manage-members-and-roles-1.png)

## Cambie un rol o quite a alguien

El menú al final de la fila de un miembro ofrece **Cambiar rol**, que lo cambia entre Administrador, Miembro y Lector, y **Quitar**, que le retira el acceso. Los registros que creó siguen en el espacio de trabajo. Busque en la lista por nombre o correo electrónico para encontrar a alguien en una lista larga.

Un administrador puede cambiar a miembros y lectores entre esos dos roles y quitarlos. Solo el propietario nombra administrador a alguien, cambia el rol de un administrador o quita a otro administrador.

## Salga de un espacio de trabajo

Todos salvo el propietario pueden salir. Abra **Configuración del espacio de trabajo**, quédese en **General** y haga clic en **Salir del espacio de trabajo**, en la sección **Salir del espacio de trabajo** al final. Un administrador también puede usar **Salir** en el menú de su propia fila en **Miembros**. En **General**, los administradores, miembros y lectores ven el nombre, la URL y el logotipo del espacio de trabajo, pero no pueden cambiarlos.

## Límites y lo que no puede hacer

| Límite | Detalle |
|---|---|
| Direcciones por invitación | Hasta {{ fact:members.max_invites }}. Si se supera, aparece "Puede invitar hasta {{ fact:members.max_invites }} personas a la vez." |
| Invitaciones por persona | {{ fact:members.invites_per_window }} cada {{ fact:members.invite_window_seconds }} segundos y {{ fact:members.sender_invites_per_hour }} por hora entre todos los espacios de trabajo. Si se supera, aparece "Se enviaron demasiadas invitaciones" con el tiempo de espera |
| Invitaciones por espacio de trabajo | {{ fact:members.workspace_invites_per_hour }} por hora y {{ fact:members.workspace_invites_per_day }} por día, de todos los remitentes juntos |
| Duración de una invitación | {{ fact:members.invitation_expiry_days }} días |
| Invitaciones repetidas | Se rechaza una dirección con una invitación sin vencer o que ya está en el espacio de trabajo |
| Espacio de trabajo con eliminación programada | No hay invitaciones hasta que se cancele la eliminación |
| Propietario | No se puede quitar, no puede salir y no tiene un rol que cambiar |
