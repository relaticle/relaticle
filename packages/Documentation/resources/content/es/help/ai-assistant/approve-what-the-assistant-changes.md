---
title: Aprobar los cambios que propone Rela
description: Rela prepara cada creación, actualización o eliminación como una tarjeta, y nada se guarda hasta que usted la aprueba. Puede editar un valor o excluirlo antes.
order: 2
updated: "2026-12-25"
related: [help/ai-assistant/ask-questions-about-your-data, help/getting-started/use-custom-attributes, help/email-and-calendar/use-your-email-with-an-ai-assistant]
source: b34da8bb0a4d
---

Rela, el asistente de IA integrado, nunca escribe en su CRM por su cuenta: cada creación, actualización o eliminación que prepara espera en una tarjeta en lugar del cuadro de mensaje. Nada se guarda hasta que usted hace clic en **Aprobar**, y antes puede editar un valor o excluirlo.

:::who
{{ fact:roles.can.records.update }} Al aprobar, el cambio se ejecuta a su nombre, con los permisos de su rol.
:::

::::steps
1. Pida un cambio a Rela, por ejemplo "crea una tarea de seguimiento para Acme" o "mueve esta oportunidad a Negotiation".
2. Lea la tarjeta. Muestra cada registro con todos los valores que establece, y una actualización muestra el valor anterior tachado junto al nuevo.
3. Para corregir un valor, haga clic en el lápiz que está al lado, cámbielo y haga clic en **Guardar**.
4. Para excluir algo, pase el cursor sobre un campo, una línea o un registro y haga clic en su **×**. Queda en la tarjeta, tachado, y **Conservar** lo recupera.
5. Haga clic en **Aprobar** o pulse `⌘↵`. Haga clic en **Descartar** para no escribir nada.
::::

![Una tarjeta de propuesta para crear la tarea Send updated proposal to Figma, con su título, la empresa y la oportunidad vinculadas, el responsable, el estado, la fecha de vencimiento y la prioridad, y los botones Descartar y Aprobar](/help-assets/ai-assistant/approve-what-the-assistant-changes-1.png)

El botón cuenta lo que escribe, por ejemplo **Aprobar 3 cambios**, y una eliminación dice **Eliminar 2 tareas** en rojo. Rela puede establecer cualquier campo que usted podría establecer en el formulario del registro, incluidos los atributos personalizados de su espacio de trabajo, y cada uno aparece en la tarjeta.

## Lotes y planes

"Agrega estas cinco personas de mis notas de la reunión" llega como una tarjeta con las cinco. Excluya las que no quiera y apruebe el resto. Las eliminaciones funcionan igual.

Una solicitud que necesita varios cambios vinculados, como una empresa nueva con una persona y una tarea asociadas, llega como un solo plan que usted aprueba una vez. Un registro que el plan crea y al que otro paso hace referencia aparece marcado como **nuevo**. Si excluye ese registro, los pasos que hacen referencia a él se excluyen también: la tarjeta los nombra, con **Conservar** para recuperarlos.

## Cuando alguien cambió el registro mientras tanto

Si alguien edita un campo después de que Rela propuso cambiarlo, la tarjeta indica quién lo cambió, a qué valor y cuándo. Aprobar entonces requiere un clic, nunca el teclado, y en una sola actualización el botón dice **Sobrescribir**. Excluya ese campo para conservar el valor de la otra persona (en un lote o plan, excluya ese registro), o descarte la propuesta. Una edición en un campo que la propuesta no toca no cambia nada.

Si la edición llega mientras la tarjeta está abierta, su primer clic muestra el cambio en lugar de aprobar. Haga clic de nuevo cuando lo haya leído.

## Correos e invitaciones

Un correo se aprueba por separado. Su tarjeta muestra todos los destinatarios y el mensaje completo, y su botón dice **Enviar correo electrónico**. Un plan lo muestra como "Luego enviar correo electrónico" y nunca lo envía con los demás pasos: después de aprobar el plan, el correo tiene la tarjeta para él solo. Consulte [Use su correo con un asistente de IA](/es/help/email-and-calendar/use-your-email-with-an-ai-assistant).

Invitar a alguien a su espacio de trabajo también le envía un correo, por eso una invitación tiene su propio botón **Enviar invitación**.

Inscribir a personas en una [secuencia](/es/help/sequences/enroll-people-in-a-sequence) que envía correo sola también se aprueba por separado.

## Después de decidir

La tarjeta desaparece y la conversación guarda un comprobante, por ejemplo **Se aplicaron 3 cambios**, con una línea por registro que lo enlaza. Lo que excluyó aparece tachado. Una propuesta descartada deja una línea gris, y la más reciente ofrece **Proponer de nuevo**.

## Límites y lo que no puede hacer

| Límite | Detalle |
|---|---|
| Registros en una tarjeta | {{ fact:chat.max_batch_size }} |
| Pasos vinculados en un plan | {{ fact:chat.max_plan_steps }} |
| Cuánto espera una tarjeta | {{ fact:chat.proposal_expiry_hours }} horas, o {{ fact:chat.setup_proposal_expiry_days }} días en el chat de configuración del espacio de trabajo. Después su línea dice **vencido**, y **Proponer de nuevo** genera una tarjeta nueva |
| Aprobar con el teclado | No para eliminaciones, correos, invitaciones ni sobrescrituras, que requieren un clic |
| Chatear mientras espera una tarjeta | La tarjeta ocupa el lugar del cuadro de mensaje, así que apruébela o descártela primero. No puede regenerar una respuesta cuya tarjeta está pendiente |
| Registros vinculados | Eliminar un registro nunca elimina los registros vinculados a él |
| Definiciones de atributos personalizados | Crearlas y editarlas desde el chat sigue la página **Atributos personalizados**. {{ fact:roles.can.fields.manage }} |
