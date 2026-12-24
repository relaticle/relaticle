---
title: Deje que una secuencia trabaje sola
description: Una secuencia puede agregar notas, cambiar campos, enviar correo o empezar sola. Un propietario o administrador lo permite antes y puede revocarlo.
order: 5
updated: "2026-12-24"
related: [help/tasks-and-notes/follow-up-with-a-sequence, help/email-and-calendar/connect-your-google-account, help/workspace/manage-members-and-roles]
source: aed15cca7c55
---

Una secuencia crea tareas para personas hasta que un propietario o administrador permite más. Abra sus **Ajustes** y haga clic en el botón para activar la versión en **Trabajo sin una persona**, y también podrá agregar notas, cambiar campos y enviar correo.

:::who
{{ fact:roles.can.members.manage }} Los miembros pueden preparar los pasos y el disparador, y cada persona permite su propio buzón.
:::

## Qué necesita activación

| Paso | Qué hace una vez activo |
|---|---|
| **Nota** | Agrega una nota al registro inscrito |
| **Cambio en el registro** | Define o vacía campos de una empresa, una persona o una oportunidad |
| **Borrador de correo** | Prepara el correo y espera hasta que su remitente apruebe ese mensaje exacto |
| **Correo automático** | Envía el correo sin ningún clic más |

Los pasos **Nota** y **Cambio en el registro** se agregan en el editor. El editor agrega los correos como recordatorios. Para cambiar uno, abra la secuencia, haga clic en **Preguntar a Rela** y diga "envía el paso 2 automáticamente" o "prepara el paso 2 como borrador para que yo lo apruebe". Rela es el asistente de IA integrado y no puede activar nada.

## Active una versión

::::steps
1. Publique la secuencia.
2. Abra **Ajustes** y lea **Trabajo sin una persona**. Muestra cada paso, cuándo ocurre, el texto y a quién se puede inscribir.
3. Como propietario o administrador, haga clic en **Activar la versión** con su número.
4. Si la secuencia envía correo, cada responsable de inscripciones hace clic en **Permitir mi buzón** en la misma página.
::::

Hasta entonces estos pasos quedan retenidos y no se envía nada. Las tareas de recordatorio siguen como siempre. Una versión nueva necesita su propia activación, porque sus pasos pueden haber cambiado.

Para retirar el permiso, haga clic en **Revocar**: estos pasos se detienen para todos los registros de esa versión. **Dejar de permitir** detiene solo el correo de un buzón.

## Cómo se envía el correo

Un correo sale del buzón del responsable de la inscripción, en los días y horas activos de **Ajustes**. Lleva un enlace para darse de baja. En un paso **Borrador de correo**, el remitente abre **Destinatarios**, lee el mensaje y hace clic en **Aprobar y poner en cola**.

Un paso queda retenido, con el motivo a la vista, cuando falla una comprobación. Por ejemplo, un buzón desconectado, un valor que falta o una dirección que se dio de baja. Corrija la causa y el responsable hace clic en **Comprobar de nuevo**.

Si su proveedor de correo no confirma un correo, Relaticle nunca lo envía otra vez por su cuenta. Mire en su carpeta **Enviados** y márquelo como enviado o envíelo de nuevo.

## Direcciones suprimidas

Una dirección se suprime cuando la persona se da de baja, cuando su correo rebota de forma permanente o cuando usted elige **Registrar baja** en el menú **Más acciones** de una ejecución. Ninguna secuencia del espacio de trabajo vuelve a enviarle correo. Un recordatorio sigue convirtiéndose en tarea, con un aviso.

En **Secuencias**, haga clic en **Direcciones suprimidas** para ver la lista o agregar una. Un propietario o administrador puede **levantar** la supresión.

## Empiece con un disparador

Un disparador propone un registro cuando se crea, o cuando un campo de opción única cambia a un valor que usted elige. Por ejemplo, una oportunidad pasa a Propuesta y la secuencia "Seguimiento de la propuesta" la propone.

::::steps
1. En el editor, haga clic en **Añadir un disparador** en la primera tarjeta.
2. Elija el **Tipo de registro** y el **Evento**. En **Orígenes**, decida si también cuentan las importaciones y la sincronización del buzón.
3. Publique la secuencia.
4. Como propietario o administrador, abra la tarjeta otra vez y haga clic en **Activar**.
::::

Cada coincidencia espera entonces en **Destinatarios** hasta que alguien haga clic en **Aceptar e iniciar** o **Descartar**. Cuando confíe en el disparador, haga clic en **Iniciar por sí solo**: cada coincidencia clara empieza sin revisión, y usted es el responsable de la ejecución. Una coincidencia que requiere una decisión sigue esperando.

## Cuando un valor cambió entretanto

Un paso **Cambio en el registro** nunca sobrescribe un valor que alguien editó después de empezar la ejecución. Muestra el valor al inscribir, el valor actual y el que pondría. El responsable de la inscripción hace clic en **Aplicar el cambio** u omite el paso.

## Límites y lo que no puede hacer

| Límite | Detalle |
|---|---|
| Correo | Necesita un buzón conectado de [Google](/es/help/email-and-calendar/connect-your-google-account) o [Microsoft](/es/help/email-and-calendar/connect-your-microsoft-account) que pueda enviar |
| Tipo de correo en el editor | Se ve allí, pero se cambia con Rela, la API o un asistente de IA conectado |
| Llamadas y tareas | Siempre las hace una persona |
| Disparadores | Solo registros que cambian después de activar el disparador. Los que ya coinciden nunca se proponen |
| Campos del disparador | Solo campos de opción única |
| Filtros del disparador | Se definen pidiéndoselo a Rela. El editor solo puede quitar uno |
| Cambio en el registro | Nunca elimina ni crea un registro |
| Versión nueva | Empieza sin activar y con el disparador desactivado |
| Un propietario o administrador se va | Lo que activó se detiene hasta que otro propietario o administrador lo revise |
