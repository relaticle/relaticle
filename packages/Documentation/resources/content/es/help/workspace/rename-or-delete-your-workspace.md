---
title: Renombre, cree o elimine un espacio de trabajo
description: El propietario renombra y elimina un espacio de trabajo con un plazo para cancelar. Crear espacio de trabajo agrega otro con sus propios registros.
order: 2
updated: "2026-12-25"
related: [help/workspace/manage-members-and-roles, help/workspace/billing-and-plans, help/records/export-your-data]
source: 363f1b7bb71d
---

El propietario renombra un espacio de trabajo en **Configuración del espacio de trabajo**, **General**, y lo elimina con {{ fact:deletion.grace_days }} días para cancelar, salvo el personal o uno con plan facturado por Relaticle. **Crear espacio de trabajo**, en el menú bajo su nombre, crea otro con sus registros, miembros y plan, hasta {{ fact:workspaces.max_owned }} de su propiedad.

## Renómbrelo

:::who
{{ fact:roles.can.workspace.manage }}
:::

::::steps
1. Haga clic en el nombre de su espacio de trabajo en la parte superior de la barra lateral y luego en **Configuración del espacio de trabajo**. Se abre la pestaña **General**.
2. Cambie **Nombre del espacio de trabajo**, **Slug del espacio de trabajo** o ambos. El slug admite solo letras minúsculas, números y guiones.
3. Haga clic en **Guardar**.
::::

![La sección del nombre con los campos de nombre y slug del espacio de trabajo, el prefijo de URL del slug y su indicación de formato](/help-assets/workspace/rename-or-delete-your-workspace-1.png)

El slug es la parte de cada URL del espacio de trabajo que va después del dominio. Los enlaces y marcadores antiguos dejan de funcionar cuando lo cambia, así que comparta la nueva dirección.

Cuando su plan incluye secuencias, los propietarios y administradores encuentran también **Dirección postal** en esta pestaña. Aparece al pie de cada correo que envía una [secuencia](/es/help/sequences/let-steps-run-without-a-person#lo-que-lleva-cada-correo).

## Cree otro espacio de trabajo

::::steps
1. Haga clic en el nombre de su espacio de trabajo en la parte superior de la barra lateral y luego en **Crear espacio de trabajo**.
2. Escriba un **Nombre de la empresa** y un **Identificador del espacio de trabajo**, que se convierte en el slug, y haga clic en **Continuar**.
3. Si aparece un paso para el buzón, conecte uno u omítalo. Luego elija para qué usará Relaticle, invite a su equipo si quiere y haga clic en **Comenzar**.
::::

Los registros, los atributos personalizados, los miembros y los planes se quedan en el espacio de trabajo al que pertenecen. Su propio perfil y su configuración de inicio de sesión son los mismos en todos. El menú bajo el nombre del espacio de trabajo muestra cada espacio de trabajo al que usted pertenece, y al hacer clic en uno cambia a él.

## Elimínelo

:::who
{{ fact:roles.can.workspace.manage }}
:::

::::steps
1. En **Configuración del espacio de trabajo**, **General**, baje hasta la sección **Eliminar espacio de trabajo** y haga clic en **Eliminar espacio de trabajo**.
2. Haga clic de nuevo en **Eliminar espacio de trabajo** en el diálogo. La sección muestra entonces la fecha de eliminación y el botón **Cancelar eliminación**.
::::

Después de {{ fact:deletion.grace_days }} días, el espacio de trabajo, sus registros y sus atributos personalizados se eliminan para siempre. Si quiere conservar los registros, expórtelos antes como explica [Exporte sus registros a CSV o Excel](/es/help/records/export-your-data). Programar la eliminación también revoca todas las invitaciones pendientes, y en Relaticle Cloud cancela la suscripción al final del período pagado.

Haga clic en **Cancelar eliminación** y luego en **Confirmar** para conservar el espacio de trabajo con todos sus datos. En Relaticle Cloud no reactiva la suscripción cancelada. Mientras dure el período pagado, elija en la página **Facturación** el botón con el nombre de su plan, como **Mantener Cloud Pro**. Si ya terminó, suscríbase de nuevo.

No puede eliminar su espacio de trabajo personal original desde esta página. Se elimina junto con su cuenta.

## Límites y lo que no puede hacer

| Límite | Detalle |
|---|---|
| Quién | Solo el propietario renombra o elimina un espacio de trabajo, y solo él ve **Eliminar espacio de trabajo** |
| Espacio de trabajo personal | El primer espacio de trabajo que creó no se puede eliminar aquí, por eso la sección no aparece en él |
| Plan que factura Relaticle | El espacio de trabajo no se puede eliminar hasta que terminemos el plan |
| Plazo | {{ fact:deletion.grace_days }} días, después la eliminación no se puede deshacer |
| Espacios de trabajo de los que es propietario | Hasta {{ fact:workspaces.max_owned }}. **Crear espacio de trabajo** muestra entonces "Límite de espacios de trabajo alcanzado" |
| Nombre | No puede contener un enlace web. Un dominio simple como `acme.com` se acepta |
| Slug | Letras minúsculas, números y guiones, que no use otro espacio de trabajo y que no sea una palabra reservada |
| Invitaciones | No se pueden enviar mientras haya una eliminación programada |
