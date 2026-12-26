---
title: Lea y responda correos en un registro
description: Abra la pestaña Correos electrónicos de una empresa, persona u oportunidad para leer el correo que puede ver, y responda, reenvíe o escriba desde allí.
order: 3
updated: "2026-12-25"
related: [help/email-and-calendar/connect-your-google-account, help/email-and-calendar/send-email-to-many-people, help/email-and-calendar/choose-who-sees-your-email, help/email-and-calendar/request-access-to-an-email]
source: 8f213fc99d1e
---

Abra una empresa, persona u oportunidad y haga clic en su pestaña **Correos electrónicos** para leer sus conversaciones sincronizadas, según el nivel de uso compartido de cada buzón. Abra un correo y haga clic en **Responder**, **Responder a todos** o **Reenviar**, o use **Redactar correo electrónico** arriba en el registro para escribir uno nuevo.

::::steps
1. Abra el registro y haga clic en su pestaña **Correos electrónicos**. **Buscar correos…** filtra la lista.
2. Haga clic en una fila para abrir el correo. La vista muestra el remitente y los destinatarios, además del mensaje y los archivos adjuntos cuando su acceso lo permite.
3. Haga clic en **Responder**, **Responder a todos** o **Reenviar**.
4. Escriba su mensaje y haga clic en **Enviar correo electrónico**. Aparece "Correo electrónico en cola" con **Deshacer** durante {{ fact:email.undo_seconds }} segundos, y luego se envía desde su buzón según lo permitan sus límites de envío.
::::

![La pestaña Correos electrónicos de una persona con cuatro conversaciones, dos completamente visibles y dos del buzón de otro miembro con un botón para solicitar acceso](/help-assets/email-and-calendar/read-and-reply-to-email-1.png)

## Qué muestra una fila

Cada fila muestra el asunto, los participantes, la primera línea y el buzón por el que llegó, como **a través de** y un nombre. Relaticle vincula un correo a una persona cuya dirección de correo aparece en él, y a una empresa cuyo dominio aparece.

Una fila del buzón de otro miembro muestra solo lo que ese miembro comparte. Un asunto oculto se lee **(asunto oculto)**, y **Solicitar acceso a** con su nombre le pide más. Consulte [Solicite acceso a un correo de otro miembro](/es/help/email-and-calendar/request-access-to-an-email).

En su propio correo, la vista también tiene **Uso compartido**, que define quién puede ver ese correo, y **Resumir conversación**, que escribe un resumen con IA cuando usted puede ver el mensaje.

## Escriba un correo nuevo

Haga clic en **Redactar** en la pestaña **Correos electrónicos**, o en **Redactar correo electrónico** en la parte superior del registro. **Para** empieza con la dirección de correo de la persona. En una empresa es una persona de esa empresa, y en una oportunidad su **Persona de contacto**. Queda vacío cuando no hay ninguna.

- **De** elige el buzón conectado desde el que se envía. **CC** y **CCO** agregan sus campos.
- **Insertar variable** agrega una variable de combinación: **Full name**, **Company**, **Phone number**, **Job title**, **LinkedIn** o **Today's date**.
- **Adjuntar archivos**, **Firma** y **Usar plantilla** están debajo del mensaje.

Si cierra el editor antes de enviar, el mensaje se guarda como borrador. Sin un buzón conectado, **Redactar correo electrónico** abre **Correo electrónico y calendario** para que conecte uno.

## Agregue una firma

En el editor, haga clic en **Firma** y luego en **Nueva firma**. Escriba un **Nombre de la firma** y la **Firma**, y active **Usar como mi firma predeterminada** para agregarla a cada correo de ese buzón. La pestaña **Firmas** del buzón en **Configuración del espacio de trabajo** también las enumera y edita.

## Siga lo que envió

**Correos** en la barra lateral tiene tres pestañas para su propio correo saliente:

- **Borradores**: mensajes que cerró antes de enviar. **Seguir escribiendo** reabre uno.
- **Bandeja de salida**: correo que espera salir, en **En cola**, **Programados**, **Enviando**, **Fallidos** y **Enviados en las últimas 24 horas**. **Cancelar** detiene un correo en cola, **Reprogramar** cambia su hora en **Enviar el**, y **Reintentar** vuelve a enviar uno fallido. Los correos que una [secuencia](/es/help/sequences/let-steps-run-without-a-person) envía desde su buzón también esperan aquí. Si cancela uno, la secuencia se pausa para esa persona.
- **Plantillas**: mensajes guardados para reutilizar.

Si el editor muestra "Relaticle aún no puede enviar desde este buzón.", el buzón se conectó sin permiso de envío. Haga clic en **Conceder permiso** y permítalo en Google o Microsoft.

## Límites y lo que no puede hacer

| Límite | Detalle |
|---|---|
| Asunto | Obligatorio, hasta {{ fact:email.subject_max_length }} caracteres |
| Mensaje | Obligatorio. Enviar uno vacío muestra "Escriba un mensaje antes de enviar." |
| Archivos adjuntos | Cada archivo hasta {{ fact:email.max_attachment_size }}, y todos juntos hasta {{ fact:email.max_attachments_total }}. Un buzón de Microsoft permite menos, consulte [Conecte su cuenta de Microsoft](/es/help/email-and-calendar/connect-your-microsoft-account#límites-y-lo-que-no-puede-hacer) |
| Deshacer | {{ fact:email.undo_seconds }} segundos después de **Enviar correo electrónico**. Después, **Cancelar** en la **Bandeja de salida** lo detiene mientras siga esperando |
| Bandeja de salida | Hasta {{ fact:email.max_queued }} de sus correos pueden esperar a la vez, incluidos los programados. Por encima de eso, enviar muestra "No se pudo poner el correo electrónico en cola" |
| **Nombre de la firma** | Hasta {{ fact:email.signature_name_max_length }} caracteres |
| Correo de otro miembro | Solo con el nivel que comparte. No puede responder desde un buzón que no es suyo |
