---
title: Deje que los pasos se ejecuten sin una persona
description: Una secuencia puede enviar correo, agregar notas o cambiar campos sola. Un propietario o administrador permite antes cada versión y puede revocar el permiso.
order: 4
updated: "2026-12-25"
related: [help/sequences/create-a-sequence, help/sequences/enroll-people-in-a-sequence, help/email-and-calendar/connect-your-google-account]
source: 783e2df572ad
---

Publique la secuencia, actívela, abra después sus **Ajustes** y haga clic en **Activar la versión 1** en **Trabajo sin una persona**. Hasta entonces estos pasos quedan retenidos y no se envía nada.

:::who
{{ fact:roles.can.members.manage }} Los miembros pueden preparar los pasos, y cada persona autoriza el uso de su propio buzón.
:::

## Qué necesita activación

| Paso | Qué hace una vez activo |
|---|---|
| **Nota** | Agrega una nota al registro inscrito |
| **Cambio en el registro** | Define o vacía campos de una empresa, una persona o una oportunidad |
| Correo con **Borrador para revisar** | Prepara el correo y espera hasta que su remitente apruebe ese mensaje exacto |
| Correo con **Enviar automáticamente** | Envía el correo sin ningún clic más. No puede contener un [texto de IA](/es/help/sequences/create-a-sequence#deje-que-la-ia-escriba-una-parte-del-correo) |

Esto se elige para cada paso de correo en el editor, en **Al vencer**. Todo correo empieza como **Avisar a una persona**.

## Active una versión

::::steps
1. Haga clic en **Publicar** y luego en **Activar**.
2. Abra **Ajustes** y lea **Trabajo sin una persona**. Muestra cada paso, cuándo ocurre, el texto y a quién se puede inscribir.
3. Como propietario o administrador, haga clic en **Activar la versión 1**. El número es el de la versión que publicó.
4. Si la secuencia envía correo, cada persona cuyo buzón usa la secuencia hace clic en **Permitir mi buzón** en **Buzones de envío**.
::::

Ponga la secuencia en marcha con **Activar** antes de activar la versión. La activación de una versión cubre solo lo que se revisó. Si la secuencia estaba desactivada, al ponerla en marcha después necesita una segunda activación. Lo mismo ocurre si más tarde alguien conecta un buzón al espacio de trabajo.

Mientras tanto, las tareas de recordatorio siguen como siempre. Una versión nueva necesita su propia activación, porque sus pasos pueden haber cambiado.

Para retirar la activación, haga clic en **Revocar**: estos pasos se detienen para todos los registros de esa versión.

## Permita un buzón

Un correo sale del buzón elegido en **Enviar desde** cuando se inscribió a la persona. El dueño de ese buzón lo permite, solo para esta secuencia.

Un compañero puede pedirle su buzón. La pregunta espera en su **Bandeja de entrada**, en **Solicitudes**. Si hace clic en **Permitir**, usted es el responsable de las personas inscritas desde su buzón, con sus respuestas, borradores y tareas.

Para retirarlo, haga clic en **Dejar de permitir** en **Ajustes**. Si no puede editar la secuencia, encuentra **Dejar de permitir** en la página **Secuencias**. Un propietario o administrador también puede detenerlo.

## Lo que lleva cada correo

Abra **Ajustes** y mire en **Correos**. Haga clic en **Publicar** después de un cambio.

| Ajuste | Qué hace |
|---|---|
| **Una sola conversación** | Activado al principio. Cada correo siguiente responde al anterior, con "Re:" y el primer asunto. Desactívelo para dar a cada correo su propio asunto |
| **Firma** | Activado al principio. Agrega la [firma](/es/help/email-and-calendar/read-and-reply-to-email#agregue-una-firma) predeterminada del buzón que envía |
| **Enlace para darse de baja** | Cuatro textos para elegir, como "Darse de baja" o "¿No es la persona indicada? Darse de baja". El enlace siempre se mantiene |

La ley de Estados Unidos pide una dirección postal en el correo comercial. Para agregar la suya, un propietario o administrador abre **Configuración del espacio de trabajo**, **General**, escribe la **Dirección postal** en **Secuencias** y hace clic en **Guardar**. Aparece entonces debajo del enlace de baja en todos los correos que envía una secuencia.

La firma, el enlace y la dirección solo van en los correos que envía Relaticle. Cuando un paso le recuerda enviar el correo, usted agrega su propia firma.

## Cuándo sale el correo

El correo sale en los días y horas activos de **Ajustes**, con al menos {{ fact:sequences.gap_minutes }} minutos entre un correo y otro en cada buzón. Los seguimientos salen antes que los primeros correos. Por eso una lista larga puede tardar días, y la [ventana de inscripción](/es/help/sequences/enroll-people-in-a-sequence#inicie-una-lista-larga) muestra el día en que sale el primer correo a la última persona.

Un buzón envía hasta {{ fact:sequences.daily_limit }} correos de secuencias al día. Si definió su propio [límite de envíos](/es/help/email-and-calendar/connect-your-google-account#administre-un-buzón-conectado) para el buzón, las secuencias usan como máximo tres cuartas partes de él. Así todavía puede escribir usted mismo a otras personas.

En un paso **Borrador para revisar**, el remitente abre **Destinatarios**, lee el mensaje y elige uno de tres botones:

- **Aprobar y poner en cola** lo envía en el siguiente momento libre.
- **Editar** cambia el asunto y el texto solo para esta persona. La secuencia y las demás personas conservan su texto. La firma y el enlace de baja se mantienen, y un correo que responde a uno anterior conserva su asunto.
- **Omitir paso** no envía nada y sigue con el paso siguiente. Un paso **Obligatorio** no se puede omitir.

Un paso queda retenido, con el motivo a la vista, cuando falla una comprobación. Por ejemplo, un buzón desconectado, un valor que falta o una dirección que se dio de baja. Corrija la causa y el responsable hace clic en **Comprobar de nuevo**. El correo nunca pasa a otro buzón.

Si su proveedor de correo no confirma un correo, Relaticle nunca lo envía otra vez por su cuenta. Mire en su carpeta **Enviados** y márquelo como enviado o envíelo de nuevo.

## Lista de exclusión

Ninguna secuencia del espacio de trabajo envía correo a una dirección de esta lista. Un recordatorio para ella sigue convirtiéndose en tarea, con un aviso.

| Por qué está la dirección en ella | ¿Se puede quitar? |
|---|---|
| La persona hizo clic en el enlace para darse de baja | No |
| Usted eligió **Registrar baja** en el menú **Más acciones** de una ejecución | Sí, por un propietario o administrador |
| Un correo a esa persona rebotó de forma permanente | Sí, por un propietario o administrador |

En **Secuencias**, haga clic en **Lista de exclusión** para verla, agregar una dirección o **Quitar** una.

## Cuando un valor cambió entretanto

Un paso **Cambio en el registro** nunca sobrescribe un valor que alguien editó después de empezar la ejecución. Muestra el valor al inscribir, el valor actual y el que pondría. El responsable de la inscripción hace clic en **Aplicar el cambio** u omite el paso.

## Límites y lo que no puede hacer

| Límite | Detalle |
|---|---|
| Correo | Necesita un buzón conectado de [Google](/es/help/email-and-calendar/connect-your-google-account) o [Microsoft](/es/help/email-and-calendar/connect-your-microsoft-account) que pueda enviar |
| Un límite de envíos de 1 | No deja ningún correo para las secuencias. Ponga los límites por hora y por día del buzón en 2 o más |
| Buzón de Microsoft | Un correo siguiente puede esperar hasta un día a que Outlook vincule el anterior. Después sale como un correo nuevo |
| Tareas | Siempre las hace una persona |
| Cambio en el registro | Nunca elimina ni crea un registro |
| Rela y los asistentes de IA conectados | Pueden preparar estos pasos, pero no activarlos |
| Un propietario o administrador deja el espacio de trabajo | Lo que activó se detiene hasta que otro propietario o administrador lo revise |
