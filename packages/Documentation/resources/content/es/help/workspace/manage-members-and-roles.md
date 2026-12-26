---
title: Administre miembros y roles
description: Propietarios y administradores invitan, cambian roles y quitan miembros en la pestaña Miembros. Todos salvo el propietario son Administrador, Miembro o Lector.
order: 1
updated: "2026-12-25"
related: [help/getting-started/invite-your-team, help/workspace/rename-or-delete-your-workspace]
source: 259e5e6069e6
---

Los propietarios y administradores invitan a miembros, cambian roles y quitan miembros en la pestaña **Miembros** de **Configuración del espacio de trabajo**, con hasta {{ fact:members.max_invites }} direcciones de correo electrónico a la vez. Solo el propietario puede nombrar administrador a alguien, cambiar el rol de un administrador o quitar a otro administrador.

:::who
{{ fact:roles.can.members.manage }}
:::

Para invitar a personas, siga los pasos de [Invite a su equipo](/es/help/getting-started/invite-your-team).

## Los cuatro roles

{{ fact:roles.matrix }}

Todos salvo el propietario tienen un solo rol: Administrador, Miembro o Lector. El propietario no es un rol que usted asigna. El propietario del espacio de trabajo lleva la insignia **Propietario** en la lista y no tiene un rol que cambiar. No puede salir del espacio de trabajo, y nadie puede quitarlo. La facturación, renombrar y eliminar el espacio de trabajo y nombrar administradores quedan en manos del propietario.

## Invitaciones

Una invitación aparece de inmediato al principio de la lista **Miembros**, marcada como **Invitación pendiente**, con el rol que otorga y el tiempo que le queda. Dura {{ fact:members.invitation_expiry_days }} días y después muestra **Invitación vencida**. El menú de la fila ofrece **Reenviar**, que envía un correo nuevo y reinicia el tiempo, y **Revocar**, que la anula.

![La lista Miembros con un correo invitado marcado como invitación pendiente encima de las personas que ya se unieron](/help-assets/workspace/manage-members-and-roles-1.png)

## Cambie un rol o quite a alguien

El menú al final de la fila de un miembro ofrece **Cambiar rol**, que lo cambia entre Administrador, Miembro y Lector, y **Quitar**, que le retira el acceso. Los registros que creó siguen en el espacio de trabajo. Las personas de las que es responsable en una [secuencia](/es/help/sequences/work-through-the-steps) quedan en pausa hasta que alguien las reasigne o las detenga. Busque en la lista por nombre o correo electrónico para encontrar a alguien en una lista larga.

Un administrador puede cambiar a miembros y lectores entre esos dos roles y quitarlos. Solo el propietario nombra administrador a alguien, cambia el rol de un administrador o quita a otro administrador.

## Salga de un espacio de trabajo

Todos salvo el propietario pueden salir. Abra **Configuración del espacio de trabajo**, quédese en **General** y haga clic en **Salir del espacio de trabajo**, en la sección **Salir del espacio de trabajo** al final. Un administrador también puede usar **Salir** en el menú de su propia fila en **Miembros**. En **General**, los administradores, miembros y lectores ven el nombre, la URL y el logotipo del espacio de trabajo, pero no pueden cambiarlos.

## Límites y lo que no puede hacer

| Límite | Detalle |
|---|---|
| Invitaciones | [Invite a su equipo](/es/help/getting-started/invite-your-team#límites-y-lo-que-no-puede-hacer) lista los límites para enviarlas |
| Propietario | No se puede quitar, no puede salir y no tiene un rol que cambiar |
