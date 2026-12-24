---
title: Invite a su equipo
description: Invite a su equipo por correo desde Configuración del espacio de trabajo, Miembros. Cada envío comparte un rol, y cada persona recibe un enlace para unirse.
order: 6
updated: "2026-12-24"
related: [help/workspace/manage-members-and-roles, help/getting-started/create-your-first-company, help/getting-started/find-anything-with-search-and-filters]
source: 9d36257fa00f
---

Una invitación envía por correo un enlace, válido durante {{ fact:members.invitation_expiry_days }} días, para unirse a su espacio de trabajo. En **Configuración del espacio de trabajo**, **Miembros**, haga clic en **Invitar miembros del espacio de trabajo**, escriba hasta {{ fact:members.max_invites }} direcciones de correo, elija un rol en **Invitar como** y haga clic en **Enviar invitaciones**.

:::who
{{ fact:roles.can.members.manage }}
:::

::::steps
1. Haga clic en el nombre de su espacio de trabajo arriba en la barra lateral, luego en **Configuración del espacio de trabajo** y en la pestaña **Miembros**. **Invitar a su equipo**, abajo en la barra lateral, abre el mismo diálogo.
2. Haga clic en **Invitar miembros del espacio de trabajo**.
3. Escriba las direcciones en **Direcciones de correo electrónico**, separadas por una coma, un espacio o un salto de línea.
4. Elija un rol en **Invitar como**. Empieza en **Miembro**, y **Comparar roles** muestra qué puede hacer cada rol. Todas las personas de este envío se unen con ese rol.
5. Haga clic en **Enviar invitaciones**.
::::

![El diálogo Invite workspace members con dos direcciones en Email addresses y Member elegido en Invite as](/help-assets/getting-started/invite-your-team-1.png)

Cada invitación aparece después en la lista **Miembros** como **Invitación pendiente**. [Invitaciones](/es/help/workspace/manage-members-and-roles#invitaciones) explica cómo reenviarla o revocarla.

## Límites y lo que no puede hacer

| Límite | Detalle |
|---|---|
| Direcciones por envío | {{ fact:members.max_invites }}. Si son más, se rechaza con "Puede invitar hasta {{ fact:members.max_invites }} personas a la vez." |
| Invitaciones por persona | {{ fact:members.invites_per_window }} cada {{ fact:members.invite_window_seconds }} segundos y {{ fact:members.sender_invites_per_hour }} por hora entre todos los espacios de trabajo. Si se supera, aparece "Se enviaron demasiadas invitaciones" con el tiempo de espera |
| Invitaciones por espacio de trabajo | {{ fact:members.workspace_invites_per_hour }} por hora y {{ fact:members.workspace_invites_per_day }} por día, de todos los remitentes juntos |
| Rol | Un rol para todas las direcciones de un envío. Haga un segundo envío para otro rol |
| Invitar a un administrador | {{ fact:roles.can.members.promote_admin }} Un administrador solo ve **Miembro** y **Lector** en **Invitar como** |
| Vencimiento | {{ fact:members.invitation_expiry_days }} días. Después el enlace deja de funcionar, y **Reenviar** envía uno nuevo |
| Invitaciones repetidas | Se rechaza una dirección con una invitación sin vencer o que ya está en el espacio de trabajo |
| Espacio de trabajo con eliminación programada | No hay invitaciones hasta que se cancele la eliminación |
| Enlace web en un nombre | No hay invitaciones mientras el nombre del espacio de trabajo o de quien invita contenga un enlace web. Un dominio simple como `acme.com` se acepta |
| Dirección equivocada | Haga clic en **Revocar** y envíe una nueva invitación. Un enlace revocado no sirve para unirse |
| Cambiar un rol más tarde | Consulte [Administre miembros y roles](/es/help/workspace/manage-members-and-roles) |
