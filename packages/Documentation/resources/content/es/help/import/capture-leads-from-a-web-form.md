---
title: Capture prospectos desde un formulario web
description: Relaticle no tiene creador de formularios. Maxforms se conecta a Relaticle Cloud y convierte cada envío en registros vinculados que usted activa por formulario.
order: 5
updated: "2026-12-04"
related: [help/import/update-existing-records, docs/rest-api/overview, help/ai-assistant/connect-claude-or-chatgpt]
source: 3dcf8b068089
---

Maxforms, un creador de formularios, se conecta a Relaticle Cloud y convierte cada envío en registros vinculados que usted activa por formulario: una empresa, una persona, una oportunidad, una nota y una tarea. Conéctelo desde la pestaña **Integrate** del formulario en Maxforms y apruébelo una vez en Relaticle con **Autorizar**.

:::who
{{ fact:roles.can.records.create }} Maxforms escribe como la persona que lo conectó.
:::

::::steps
1. En Maxforms, abra la pestaña **Integrate** del formulario, busque la tarjeta **Relaticle** y haga clic en **Connect**.
2. Haga clic en **Connect New Account** e inicie sesión en Relaticle si se lo pide.
3. En la pantalla de Relaticle, elija el espacio de trabajo en **¿Qué espacio de trabajo?** si pertenece a más de uno, y haga clic en **Autorizar**.
4. De vuelta en Maxforms, en **What each submission creates**, active los registros que quiera, como **Create Company**, y asigne cada atributo de Relaticle a una respuesta del formulario. Sus atributos personalizados aparecen junto a los integrados.
5. Guarde, envíe una prueba y abra los registros nuevos en Relaticle.
::::

Maxforms muestra sus etiquetas en inglés.

## Qué crea un envío

| Registro | Qué suele contener |
|---|---|
| Empresa | La organización de quien envía el formulario |
| Persona | Quien envía el formulario, vinculada a la empresa |
| Oportunidad | Lo que abre el formulario, vinculada a la empresa y a la persona |
| Nota | Las respuestas, asociadas a los registros anteriores |
| Tarea | Un seguimiento, asociado de la misma forma |

Un formulario que solo necesita una persona y una nota crea solo esos dos registros.

## Evite personas y empresas duplicadas

Maxforms puede encontrar una persona o empresa que usted ya tiene en lugar de agregar una segunda. Las personas coinciden por **Correos electrónicos** y las empresas por **Dominios**, porque no hay dos registros con el mismo correo o dominio.

En la configuración de Relaticle del formulario en Maxforms, asigne la respuesta de correo a **Correos electrónicos** y elija **Correos electrónicos** en **Match existing people by**. Haga lo mismo con **Dominios** para las empresas. Así, quien envía el formulario otra vez actualiza su persona y su empresa, y la oportunidad, la nota y la tarea se agregan nuevas cada vez.

## Vea o revoque la conexión

Abra **Tokens de acceso** desde el menú de su avatar. Maxforms aparece en **Conectores de IA** con el espacio de trabajo en el que escribe. **Revocar** corta su acceso de inmediato para cada formulario que conectó, y los envíos nuevos dejan de llegar hasta que lo conecte de nuevo.

## Límites y lo que no puede hacer

| Límite | Detalle |
|---|---|
| Creador de formularios | Relaticle no tiene creador de formularios propio. El formulario está en [Maxforms](https://maxforms.com/integrations/relaticle) |
| Solo Relaticle Cloud | Maxforms no puede conectarse a una instalación autoalojada. Una instalación autoalojada puede recibir datos de formularios mediante la [API REST](/es/developers/rest-api#upsert-de-una-persona-o-empresa), cuyos endpoints de upsert actualizan una persona o empresa por un atributo único |
| Permisos | Maxforms pide leer sus registros y crearlos y actualizarlos. No puede eliminar nada |
| Un espacio de trabajo | Cada conexión escribe en el único espacio de trabajo elegido al hacer clic en **Autorizar** |
| Espacios de trabajo en pausa | No se puede elegir un espacio de trabajo en pausa. Los envíos a un espacio de trabajo que se pone en pausa más tarde fallan hasta que vuelva a tener suscripción |
| Actualizaciones | Solo se actualizan personas y empresas. Las oportunidades, las notas y las tareas se agregan nuevas con cada envío |
