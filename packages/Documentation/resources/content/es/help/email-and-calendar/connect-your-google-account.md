---
title: Conecte su cuenta de Google
description: Haga clic en Conectar cuenta de Google en Correo electrónico y calendario, dentro de la configuración, y Gmail y su calendario aparecen en sus registros.
order: 1
updated: "2026-12-25"
related: [help/email-and-calendar/connect-your-microsoft-account, help/email-and-calendar/choose-who-sees-your-email, help/email-and-calendar/read-and-reply-to-email, help/email-and-calendar/see-meetings-and-link-them-to-records]
source: 7e76453318db
---

Abra **Configuración del espacio de trabajo**, luego **Correo electrónico y calendario**, y haga clic en **Conectar cuenta de Google**. Permita el acceso que Google indica, y Relaticle importa ese buzón y su calendario en segundo plano mientras usted sigue trabajando.

::::steps
1. Haga clic en el nombre del espacio de trabajo en la parte superior de la barra lateral y elija **Configuración del espacio de trabajo**.
2. Abra la pestaña **Correo electrónico y calendario**. Se abre en **Buzones**.
3. Haga clic en **Conectar cuenta de Google**. La página **Correos**, la pestaña **Correos electrónicos** de un registro y el panel **Reuniones** de **Inicio** muestran el mismo botón hasta que haya un buzón conectado.
4. Elija la cuenta en Google y permita el acceso que indica.
5. Google lo devuelve a Relaticle. El buzón aparece con **Sincronizando** y un porcentaje, y luego con **Sincronizado** cuando la importación se pone al día.
::::

![La pestaña Buzones en Correo electrónico y calendario, con un buzón de Google conectado, marcado como predeterminado y sincronizado, sobre los botones para conectar Google y Microsoft](/help-assets/email-and-calendar/connect-your-google-account-1.png)

## Qué solicita Relaticle a Google

- **Read your email**, para que los mensajes aparezcan en sus registros.
- **Send email**, para que lo que escribe en Relaticle salga desde su dirección.
- **See and change your calendar events**, para que las reuniones aparezcan y su respuesta a una invitación llegue a su calendario.

La primera importación abarca todo el buzón. Omite sus borradores y las categorías de Gmail Promotions, Social, Forums y Updates. Los mensajes de formularios de contacto que llegaron a Updates en los últimos 90 días sí se importan. Después siguen llegando los correos y eventos nuevos.

Lo que su espacio de trabajo ve de cada correo depende del nivel de uso compartido del buzón. Un espacio de trabajo nuevo empieza en **Solo participantes**. Para compartir menos, cambie el nivel una vez conectado el buzón, como explica [Elija quién ve su correo](/es/help/email-and-calendar/choose-who-sees-your-email). El cambio también se aplica al correo ya sincronizado.

## Administre un buzón conectado

Haga clic en la fila del buzón para abrir su configuración, que tiene tres pestañas:

- **General** contiene **Uso compartido del correo**, **Sincronizar bandeja de entrada**, **Sincronizar enviados**, **Límite de envíos por hora** y **Límite de envíos por día**.
- **Lista de bloqueo solo de este buzón** oculta el correo de direcciones y dominios solo en este buzón.
- **Firmas** contiene las firmas del correo que envía desde este buzón.

El menú **Administrar** al final de la fila tiene **Establecer como predeterminado**, **Reconectar** y **Desconectar buzón**. **Establecer como predeterminado** elige el buzón desde el que envía el editor cuando tiene más de uno.

Si la fila muestra **Debe reconectar**, Google dejó de aceptar el acceso guardado. Haga clic en **Reconectar** en el menú **Administrar** y permita el acceso de nuevo.

## Límites y lo que no puede hacer

| Límite | Detalle |
|---|---|
| Buzones por espacio de trabajo | Su plan puede limitarlos. Al llegar al límite, los botones dan paso a "Se alcanzó el límite de buzones" y a un botón **Mejorar plan** |
| Envío | **Límite de envíos por hora** y **Límite de envíos por día** por buzón. En blanco, son {{ fact:email.default_hourly_limit }} por hora y {{ fact:email.default_daily_limit }} por día |
| Envío desde secuencias | Una [secuencia](/es/help/sequences/let-steps-run-without-a-person#cuándo-sale-el-correo) de seguimiento usa como máximo tres cuartas partes del límite que usted defina, de modo que queda margen para los correos que escriba usted mismo |
| Su buzón | Relaticle nunca cambia, etiqueta ni elimina mensajes en Google. En su calendario solo cambia su propia respuesta a una invitación |
| Un espacio de trabajo | El buzón pertenece al espacio de trabajo donde lo conectó. Para usarlo en otro espacio de trabajo, conéctelo también allí |
| **Desconectar buzón** | Detiene la sincronización, elimina el acceso que Relaticle guardaba y quita las firmas y la lista de bloqueo del buzón. Relaticle también pide a Google que revoque su aprobación, salvo que la misma cuenta de Google siga conectada en otro espacio de trabajo |
