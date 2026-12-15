---
title: Envíe un correo a muchas personas
description: Seleccione personas o empresas, haga clic en Enviar correo y escriba un mensaje. Cada persona recibe su propia copia con las variables completadas para ella.
order: 4
updated: "2026-12-06"
related: [help/email-and-calendar/read-and-reply-to-email, help/email-and-calendar/connect-your-google-account, help/records/people-records]
source: 8987434b1d26
---

Marque personas o empresas en su lista y haga clic en **Enviar correo** para escribir un mensaje que llega a cada persona como un correo aparte. Hasta {{ fact:email.max_queued }} de sus correos pueden esperar a la vez, y salen como máximo {{ fact:email.default_hourly_limit }} por hora y {{ fact:email.default_daily_limit }} por día, salvo que cambie los límites.

::::steps
1. Abra **Personas** o **Empresas**.
2. Marque los registros a los que quiere llegar.
3. Haga clic en **Enviar correo** en la barra que aparece. Si elige empresas, el correo va a las personas de esas empresas.
4. El editor se abre como **Nuevo envío masivo** con los destinatarios en la lista. **Agregar destinatarios** agrega más.
5. Escriba el **Asunto** y el mensaje. **Insertar variable** agrega una variable como **Full name** o **Company**, que se completa para cada persona.
6. Haga clic en **Enviar correos electrónicos**. El botón muestra cuántos saldrán, y "Envío masivo en cola" lo confirma.
::::

Nadie ve a los demás destinatarios. **Enviar correo** aparece en la barra cuando usted tiene un buzón conectado que puede enviar.

También puede empezar desde cualquier correo nuevo: active **Envío masivo** en el editor y agregue los destinatarios allí.

## Reutilice un mensaje con una plantilla

Escriba el mensaje y haga clic en **Usar plantilla** y **Guardar como plantilla** en el editor. Escriba un **Nombre de la plantilla** y active **Compartir con el espacio de trabajo** para que todos puedan usarla. **Plantillas** en **Correos** las enumera, y **Nueva plantilla** permite crear una desde cero.

## Siga el envío

Un envío masivo espera en su bandeja de salida y sale según lo permitan los límites de envío, así que uno grande puede tardar horas. Abra **Correos** y luego **Bandeja de salida** para seguirlo. Seleccione correos y haga clic en **Cancelar seleccionados** para detener lo que aún no salió. Para cambiar los límites, haga clic en el buzón en **Configuración del espacio de trabajo**, **Correo electrónico y calendario**, y defínalos en **General**. Un límite en blanco usa el valor predeterminado.

## Límites y lo que no puede hacer

| Límite | Detalle |
|---|---|
| Quién lo recibe | La primera dirección de correo de cada persona, una vez por dirección. Las personas sin dirección se omiten, y "Se omitieron algunos destinatarios" indica cuántas |
| Nadie a quien enviar | "No hay destinatarios válidos" aparece cuando ninguna de las personas seleccionadas tiene dirección de correo |
| Ritmo de envío | {{ fact:email.default_hourly_limit }} por hora y {{ fact:email.default_daily_limit }} por día por buzón, salvo que defina los suyos |
| Tamaño de un envío | Hasta {{ fact:email.max_queued }} de sus correos pueden esperar a la vez en la bandeja de salida. Un envío masivo que superaría esa cifra no se pone en cola en absoluto, y "No se pudo poner el correo electrónico en cola" explica por qué |
| Archivos adjuntos | Los mismos para cada copia. Cada archivo hasta {{ fact:email.max_attachment_size }}, y todos juntos hasta {{ fact:email.max_attachments_total }}. Un buzón de Microsoft permite menos, consulte [Conecte su cuenta de Microsoft](/es/help/email-and-calendar/connect-your-microsoft-account#límites-y-lo-que-no-puede-hacer) |
| Asunto | Obligatorio, hasta {{ fact:email.subject_max_length }} caracteres |
| **Nombre de la plantilla** | Hasta {{ fact:email.template_name_max_length }} caracteres |
| Deshacer | Un envío masivo no se puede deshacer. Cancele en la **Bandeja de salida** lo que siga en cola |
