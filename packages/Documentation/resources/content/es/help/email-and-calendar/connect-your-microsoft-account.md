---
title: Conecte su cuenta de Microsoft
description: Haga clic en Conectar cuenta de Microsoft en Correo electrónico y calendario, dentro de la configuración, y Outlook y su calendario aparecen en sus registros.
order: 2
updated: "2026-12-25"
related: [help/email-and-calendar/connect-your-google-account, help/email-and-calendar/choose-who-sees-your-email, help/email-and-calendar/read-and-reply-to-email, help/email-and-calendar/see-meetings-and-link-them-to-records]
source: 6789dd7b101e
---

Abra **Configuración del espacio de trabajo**, luego **Correo electrónico y calendario**, y haga clic en **Conectar cuenta de Microsoft**. Inicie sesión en Microsoft y acepte el acceso que indica, y Relaticle importa ese buzón de Outlook o Microsoft 365 y su calendario en segundo plano.

::::steps
1. Haga clic en el nombre del espacio de trabajo en la parte superior de la barra lateral y elija **Configuración del espacio de trabajo**.
2. Abra la pestaña **Correo electrónico y calendario**. Se abre en **Buzones**.
3. Haga clic en **Conectar cuenta de Microsoft**. La página **Correos**, la pestaña **Correos electrónicos** de un registro y el panel **Reuniones** de **Inicio** muestran el mismo botón hasta que haya un buzón conectado.
4. Inicie sesión en Microsoft y acepte el acceso que indica.
5. Microsoft lo devuelve a Relaticle. El buzón aparece con **Sincronizando** y un porcentaje, y luego con **Sincronizado** cuando la importación se pone al día.
::::

![La pestaña Buzones en Correo electrónico y calendario, con un buzón de Microsoft conectado, marcado como predeterminado y sincronizado, sobre los botones para conectar Google y Microsoft](/help-assets/email-and-calendar/connect-your-microsoft-account-1.png)

En una instalación autoalojada, el botón aparece cuando el cliente de Microsoft está configurado. La sección [Autoalojamiento](/es/developers/self-hosting) enumera los ajustes.

## Qué solicita Relaticle a Microsoft

- **Read your mail**, para que los mensajes aparezcan en sus registros.
- **Send mail as you**, para que lo que escribe en Relaticle salga desde su dirección.
- **Read and update your calendar**, para que las reuniones aparezcan y su respuesta a una invitación llegue a su calendario.
- **Read your profile**, para que Relaticle sepa qué dirección conectó.
- **Keep this access**, para que la sincronización continúe mientras usted no tiene la sesión iniciada en Microsoft.

## Qué carpetas se sincronizan

Se sincroniza cada carpeta de correo, incluidas las carpetas dentro de su bandeja de entrada y las carpetas a las que una regla mueve correo. Relaticle excluye las carpetas Drafts, Junk Email, Deleted Items, Outbox, Clutter, Conversation History y Sync Issues, junto con cualquier carpeta dentro de ellas.

Lo que su espacio de trabajo ve de cada correo depende del nivel de uso compartido del buzón, que empieza en **Solo participantes** en un espacio de trabajo nuevo. Para compartir menos, cambie el nivel una vez conectado el buzón, como explica [Elija quién ve su correo](/es/help/email-and-calendar/choose-who-sees-your-email). El cambio también se aplica al correo ya sincronizado.

Un buzón de Microsoft tiene la misma configuración y el mismo menú **Administrar** que uno de Google. Consulte [Administre un buzón conectado](/es/help/email-and-calendar/connect-your-google-account#administre-un-buzón-conectado).

## Si Microsoft pide la aprobación de un administrador

Algunas organizaciones solo permiten que un administrador apruebe una aplicación nueva. Pida a su administrador de Microsoft 365 que apruebe Relaticle y luego conéctese de nuevo. Si más adelante la fila muestra **Debe reconectar**, haga clic en **Reconectar** en el menú **Administrar** y acepte el acceso otra vez.

## Límites y lo que no puede hacer

| Límite | Detalle |
|---|---|
| Buzones por espacio de trabajo | Su plan puede limitarlos. Al llegar al límite, los botones dan paso a "Se alcanzó el límite de buzones" y a un botón **Mejorar plan** |
| Archivos adjuntos que envía | Cada archivo por debajo de {{ fact:email.microsoft_max_attachment_size }}, y un total menor cuanto más largo es el mensaje. Un correo más grande se rechaza al enviarlo |
| Envío | **Límite de envíos por hora** y **Límite de envíos por día** por buzón. En blanco, son {{ fact:email.default_hourly_limit }} por hora y {{ fact:email.default_daily_limit }} por día |
| Envío desde secuencias | Una [secuencia](/es/help/sequences/let-steps-run-without-a-person#cuándo-sale-el-correo) de seguimiento usa como máximo tres cuartas partes del límite que usted defina, de modo que queda margen para los correos que escriba usted mismo |
| Su buzón | Relaticle nunca cambia, mueve ni elimina mensajes en Microsoft. En su calendario solo cambia su propia respuesta a una invitación |
| Un espacio de trabajo | El buzón pertenece al espacio de trabajo donde lo conectó. Para usarlo en otro espacio de trabajo, conéctelo también allí |
| **Desconectar buzón** | Detiene la sincronización y elimina el acceso que Relaticle guardaba. Microsoft sigue mostrando Relaticle entre las aplicaciones que usted aprobó, así que quítela en la configuración de su cuenta de Microsoft para terminar esa aprobación |
