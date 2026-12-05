---
title: Configure la privacidad del correo
description: Propietarios y administradores bloquean direcciones y dominios para todos, o protegen de otros miembros las conversaciones entre ellos, en todos los buzones.
order: 6
updated: "2026-12-05"
related: [help/email-and-calendar/choose-who-sees-your-email, help/workspace/manage-members-and-roles, help/email-and-calendar/connect-your-google-account]
source: 354eb497b839
---

Los propietarios y administradores agregan direcciones y dominios en **Configuración del espacio de trabajo**, **Correo electrónico y calendario**, **Visibilidad del correo**. **Bloqueado** oculta su correo y sus reuniones a todos, y **Protegido** oculta solo las conversaciones entre direcciones protegidas a los miembros que no participaron en ellas.

:::who
{{ fact:roles.can.email.manage }}
:::

::::steps
1. Abra **Configuración del espacio de trabajo**, luego **Correo electrónico y calendario**, luego **Visibilidad del correo**.
2. Haga clic en **Agregar contactos**.
3. Escriba **Direcciones de correo**, o dominios en **Dominios**, y presione Enter después de cada uno.
4. Active **Incluir subdominios** para cubrir también direcciones como `user@mail.example.com` cuando agrega `example.com`.
5. Haga clic en **Enviar**. Las entradas nuevas quedan como **Protegido**. Para cambiar una a **Bloqueado**, haga clic en su nivel en la fila y elija **Bloqueado**.
::::

![La pestaña Visibilidad del correo, con las pestañas Buzones, Visibilidad del correo y Creación de registros a la izquierda y las dos entradas predeterminadas del sistema como protegidas](/help-assets/email-and-calendar/set-workspace-email-privacy-1.png)

## Protegido o Bloqueado

- **Protegido**: se oculta a los miembros solo cuando todos los participantes del correo, o todos los asistentes de la reunión, están protegidos. El propietario del buzón lo sigue viendo, y también quien figure como asistente de la reunión. Una conversación que también incluye a alguien no protegido sigue visible.
- **Bloqueado**: se oculta a todos, incluido el propietario del buzón, cuando esa dirección aparece en el correo o la reunión.

Una persona o empresa cuya dirección está protegida o bloqueada muestra "No hay nada que mostrar aquí" en sus pestañas **Correos electrónicos** y **Reuniones**, incluso para conversaciones que incluyen a otras personas.

Las direcciones de sus miembros y sus dominios de trabajo están protegidos desde el principio. Esas filas dicen **Predeterminado del sistema** y siempre se aplican. **Eliminar**, el icono de papelera en una fila, quita una entrada que usted agregó.

## Decida qué registros crea la sincronización

En **Creación de registros**, la opción elegida en **Creación automática de registros** define qué pasa cuando un correo o una reunión sincronizados involucran a alguien que aún no está en su CRM:

| Modo | Qué se crea |
|---|---|
| **Todos los contactos** | Una persona por cada individuo que aparece en los correos y reuniones de los miembros |
| **Creación selectiva de contactos** | Una persona solo para quien recibió un correo de un miembro o aparece en las reuniones de un miembro |
| **Ninguno** | Nada. Los correos y reuniones se siguen vinculando a los registros que usted crea |

**Creación selectiva de contactos** está marcada como **Recomendado** y es la opción de un espacio de trabajo nuevo. Deja fuera de su CRM los boletines y el correo entrante no solicitado.

**Crear registros de empresa automáticamente** agrega una empresa a partir del dominio de correo de una persona nueva. No está disponible cuando el modo es **Ninguno**. Haga clic en **Guardar** para aplicar su elección.

## Límites y lo que no puede hacer

| Límite | Detalle |
|---|---|
| Dominios que escribe | Un valor que no es un dominio se descarta, aunque aparezca "Visibilidad del correo actualizada.". Revise la lista después de enviar |
| Direcciones que escribe | Cada una debe ser una dirección de correo válida, o "El campo direcciones de correo no es un correo válido." impide guardar |
| Registros que nunca se crean | Los dominios de correo de sus miembros, los dominios de correo gratuito como gmail.com para empresas, y los remitentes automáticos como las direcciones no-reply |
| Un cambio de modo | Solo afecta al correo y las reuniones que se sincronizan después. Los registros ya creados se quedan |
| Un solo buzón | Un miembro oculta remitentes solo en su buzón con su **Lista de bloqueo solo de este buzón**, consulte [Elija quién ve su correo](/es/help/email-and-calendar/choose-who-sees-your-email) |
