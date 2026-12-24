---
title: Deje que los pasos se ejecuten sin una persona
description: Una secuencia puede enviar correo, agregar notas o cambiar campos sola. Un propietario o administrador permite cada versión antes y puede revocarlo.
order: 4
updated: "2026-12-24"
related: [help/sequences/work-through-the-steps, help/email-and-calendar/connect-your-google-account, help/workspace/manage-members-and-roles]
source: 58caed9b6e94
---

Publique la secuencia, abra sus **Ajustes** y haga clic en **Activar la versión 1** en **Trabajo sin una persona**. Hasta entonces estos pasos quedan retenidos y no se envía nada.

:::who
{{ fact:roles.can.members.manage }} Los miembros pueden preparar los pasos, y cada persona permite su propio buzón.
:::

## Qué necesita activación

| Paso | Qué hace una vez activo |
|---|---|
| **Nota** | Agrega una nota al registro inscrito |
| **Cambio en el registro** | Define o vacía campos de una empresa, una persona o una oportunidad |
| Correo con **Borrador para revisar** | Prepara el correo y espera hasta que su remitente apruebe ese mensaje exacto |
| Correo con **Enviar automáticamente** | Envía el correo sin ningún clic más |

Esto se elige para cada paso de correo en el editor, en **Al vencer**. Todo correo empieza como **Avisar a una persona**.

## Active una versión

::::steps
1. Publique la secuencia.
2. Abra **Ajustes** y lea **Trabajo sin una persona**. Muestra cada paso, cuándo ocurre, el texto y a quién se puede inscribir.
3. Como propietario o administrador, haga clic en **Activar la versión 1**. El número es el de la versión que publicó.
4. Si la secuencia envía correo, cada responsable de inscripciones hace clic en **Permitir mi buzón** en la misma página.
::::

Mientras tanto, las tareas de recordatorio siguen como siempre. Una versión nueva necesita su propia activación, porque sus pasos pueden haber cambiado.

Para retirar el permiso, haga clic en **Revocar**: estos pasos se detienen para todos los registros de esa versión. **Dejar de permitir** detiene solo el correo de un buzón.

## Cómo se envía el correo

Un correo sale del buzón del responsable de la inscripción, en los días y horas activos de **Ajustes**. Lleva un enlace para darse de baja, y las apps de correo compatibles muestran su propio botón para darse de baja.

En un paso **Borrador para revisar**, el remitente abre **Destinatarios**, lee el mensaje y hace clic en **Aprobar y poner en cola**.

Un paso queda retenido, con el motivo a la vista, cuando falla una comprobación. Por ejemplo, un buzón desconectado, un valor que falta o una dirección que se dio de baja. Corrija la causa y el responsable hace clic en **Comprobar de nuevo**.

Si su proveedor de correo no confirma un correo, Relaticle nunca lo envía otra vez por su cuenta. Mire en su carpeta **Enviados** y márquelo como enviado o envíelo de nuevo.

## Direcciones suprimidas

Ninguna secuencia del espacio de trabajo envía correo a una dirección suprimida. Un recordatorio para ella sigue convirtiéndose en tarea, con un aviso.

| Motivo | ¿Se puede levantar? |
|---|---|
| La persona hizo clic en el enlace para darse de baja | No |
| Usted eligió **Registrar baja** en el menú **Más acciones** de una ejecución | Sí, por un propietario o administrador |
| Un correo a esa persona rebotó de forma permanente | Sí, por un propietario o administrador |

En **Secuencias**, haga clic en **Direcciones suprimidas** para ver la lista, agregar una dirección o **Levantar** una supresión.

## Cuando un valor cambió entretanto

Un paso **Cambio en el registro** nunca sobrescribe un valor que alguien editó después de empezar la ejecución. Muestra el valor al inscribir, el valor actual y el que pondría. El responsable de la inscripción hace clic en **Aplicar el cambio** u omite el paso.

## Límites y lo que no puede hacer

| Límite | Detalle |
|---|---|
| Correo | Necesita un buzón conectado de [Google](/es/help/email-and-calendar/connect-your-google-account) o [Microsoft](/es/help/email-and-calendar/connect-your-microsoft-account) que pueda enviar |
| Llamadas y tareas | Siempre las hace una persona |
| Cambio en el registro | Nunca elimina ni crea un registro |
| Rela y los asistentes de IA conectados | Pueden preparar estos pasos, pero no activarlos |
| Un propietario o administrador se va | Lo que activó se detiene hasta que otro propietario o administrador lo revise |
