---
title: Facturación y planes
description: Relaticle Cloud cobra un precio de plan por espacio de trabajo, sin importar sus miembros. El propietario se suscribe en Facturación, en la prueba o después.
order: 3
updated: "2026-12-25"
feature: Billing
related: [help/ai-assistant/ai-credits-and-limits, help/workspace/rename-or-delete-your-workspace]
source: eaf4f468bce3
---

Relaticle Cloud cobra a cada espacio de trabajo un solo precio de plan, sin importar cuántos miembros tenga. Su primer espacio de trabajo empieza con una prueba de Cloud Pro de {{ fact:trial.days }} días que no requiere tarjeta.

:::who
{{ fact:roles.can.billing.manage }}
:::

::::steps
1. Haga clic en el nombre de su espacio de trabajo en la parte superior de la barra lateral y luego en **Facturación**.
2. En **Elija su plan**, seleccione **Anual** o **Mensual**.
3. Haga clic en **Suscribirse ahora** en Cloud Pro o Cloud Scale y complete la página de pago de Stripe.
::::

Los demás miembros no ven **Facturación** en el menú ni en **Configuración del espacio de trabajo**. Un enlace a esa página, como el que aparece cuando se agotan los créditos de IA, les muestra el plan y los créditos e indica el propietario que administra la facturación.

## Lo que cuesta cada plan

{{ fact:plans.table }}

Cada plan incluye miembros y registros ilimitados. Enterprise se acuerda con nosotros: haga clic en **Hable con nosotros** en la página Facturación.

## La prueba

La prueba funciona con Cloud Pro, {{ fact:trial.credits }} créditos de IA y hasta {{ fact:trial.mailboxes }} buzón conectado. Los créditos de la prueba no se recargan. Las [secuencias](/es/help/sequences), los modelos de IA premium, los créditos mensuales del plan y los paquetes de créditos se desbloquean con el primer pago de su suscripción. Si se suscribe durante la prueba, no se cobra a su tarjeta hasta que la prueba termine. Hasta entonces se aplican los límites de la prueba.

Cada propietario tiene una prueba y un presupuesto de {{ fact:trial.credits }} créditos de IA, compartido por todos sus espacios de trabajo. El presupuesto cubre una prueba y cualquier suscripción que aún no se haya cobrado. Un espacio de trabajo que usted crea después de usarla empieza su propia prueba solo mientras paga por otro espacio de trabajo. Si no, muestra primero la elección de plan, porque Relaticle Cloud no tiene un plan gratuito.

Cuando una prueba termina sin suscripción, el espacio de trabajo se pausa. El propietario puede hacer clic una vez en **Solicitar extensión de la prueba**, en la página del espacio de trabajo pausado, para obtener {{ fact:trial.extension_days }} días más. Los créditos de IA no se recargan durante la extensión.

Conservamos un espacio de trabajo de prueba pausado durante {{ fact:trial.keep_days }} días después del último inicio de sesión. Si nadie inicia sesión ni elige un plan en ese tiempo, lo eliminamos junto con sus registros. Antes le enviamos dos correos al propietario. Los días cuentan desde el final de la prueba si nadie ha iniciado sesión desde entonces. Un espacio de trabajo que compró créditos de IA nunca se elimina de esta forma.

## Cambie o cancele el plan

**Administrar suscripción** en la página Facturación abre el portal de facturación. Ahí actualiza el método de pago, descarga facturas, cambia el plan o cancela. Un plan cancelado sigue activo hasta el final del período pagado, y la página Facturación ofrece hasta entonces un botón con el nombre del plan, como **Mantener Cloud Pro**.

Con un plan que factura Relaticle, como Enterprise, los cambios de plan pasan por nosotros. En **Administrar suscripción** paga sus facturas.

## Cuando una suscripción vence

El espacio de trabajo se pausa: la aplicación, la REST API, el MCP server y Rela, el asistente de IA integrado, se detienen, y la sincronización de correo y calendario también se pausa. Sus registros siguen guardados. El propietario reabre el espacio de trabajo con todos ellos al hacer clic en **Elegir un plan** en la página del espacio de trabajo pausado y suscribirse.

## Créditos de IA

Los créditos del plan se recargan cada mes en la fecha en que empezó la suscripción, también en los planes anuales. **Comprar más créditos** en la página Facturación agrega un paquete de créditos de compra única, sin renovación. Los créditos comprados se gastan después de los mensuales y se conservan en cada recarga. Lo que cuesta un mensaje o un texto de IA en una secuencia está en [Revisar sus créditos y límites de IA](/es/help/ai-assistant/ai-credits-and-limits).

## Límites y lo que no puede hacer

| Límite | Detalle |
|---|---|
| Quién paga | Solo el propietario del espacio de trabajo se suscribe, extiende una prueba, compra créditos o abre el portal de facturación |
| Prueba | {{ fact:trial.days }} días, una por propietario, o en otro espacio de trabajo mientras paga por uno distinto, más una extensión de {{ fact:trial.extension_days }} días cuando termina |
| Plan gratuito | Ninguno. Las instalaciones autoalojadas son gratuitas, como explica [Autoalojamiento](/es/developers/self-hosting) |
| Espacio de trabajo de prueba pausado | Se elimina después de {{ fact:trial.keep_days }} días sin inicios de sesión, salvo que haya comprado créditos de IA |
| Eliminar un espacio de trabajo | Cancela su suscripción al final del período pagado. Cancelar la eliminación no la reactiva: elija el botón para mantener el plan mientras dure el período pagado, o suscríbase de nuevo después |
| Plan que factura Relaticle | El espacio de trabajo no se puede eliminar hasta que terminemos el plan |
