---
title: Cree una secuencia
description: Agregue pasos de seguimiento, escriba los correos, defina las esperas y publique. Empiece de cero o con una secuencia lista, y cópiela o archívela después.
order: 1
updated: "2026-12-25"
related: [help/sequences/enroll-people-in-a-sequence, help/sequences/let-steps-run-without-a-person, help/sequences/share-a-sequence]
source: f05a77bf9cdd
---

Haga clic en **Secuencias** en la barra lateral y luego en **Nueva secuencia**, agregue sus pasos y publíquelos. No empieza nada hasta que usted [inscriba un registro](/es/help/sequences/enroll-people-in-a-sequence).

:::who
{{ fact:roles.can.records.create }}
:::

Por ejemplo, una secuencia le recuerda enviar un resumen por correo el día de una demo, llamar dos días después y luego cerrar el tema. Si la persona responde, se detiene ahí.

## Créela y publíquela

::::steps
1. Haga clic en **Secuencias** en la barra lateral y luego en **Nueva secuencia**. Escriba un **Nombre**, como "Seguimiento después de una demo".
2. Haga clic en **Añadir paso a la secuencia** y elija un paso.
3. Póngale un título al paso. Un paso de correo tiene además **Asunto** y **Mensaje**.
4. Defina la espera antes de cada paso en días naturales o días laborables. La línea encima del paso 1 dice cuándo empieza, por ejemplo **de inmediato**.
5. Haga clic en **Publicar** en la parte superior de la página.
6. Haga clic en **Activar**. La secuencia ya acepta nuevas inscripciones, y el botón pasa a ser **Inscribir**.
::::

![Una secuencia en el editor. El paso 1 empieza de inmediato y es un recordatorio de correo con asunto y mensaje, seguido de una espera y una tarea para llamar a la persona](/help-assets/sequences/create-a-sequence-1.png)

Mientras no tenga ninguna secuencia, la página ofrece también tres ya preparadas: **Después de una demo**, **Seguimiento de presupuesto** y **Cliente sin noticias**. Haga clic en una para abrirla como borrador y cambie lo que quiera.

**Vista previa** muestra los pasos sin los controles de edición.

## Escriba un correo

Los botones debajo del mensaje dan formato al texto y agregan enlaces, listas, una **Imagen** o un **Archivo**.

Haga clic en **Insertar variable**, o escriba dos llaves de apertura, para agregar un valor como el nombre de la persona. Relaticle lo completa para cada persona. Después haga clic en la variable dentro del texto y escriba una palabra en **Si está vacío, usar**, como "buenos días" cuando falte el nombre. Sin esa palabra, un valor vacío deja el paso retenido.

Si su espacio de trabajo tiene plantillas de correo, **Insertar una plantilla** copia una en el paso. Cambiar la plantilla más adelante no cambia el paso.

Los correos siguientes muestran **Misma conversación** en lugar de un asunto, porque responden al primero. Puede cambiarlo en [Lo que lleva cada correo](/es/help/sequences/let-steps-run-without-a-person#lo-que-lleva-cada-correo).

## Deje que la IA escriba una parte del correo

La IA puede escribir una frase o un párrafo distinto para cada persona, como una línea sobre lo que hace la empresa de esa persona.

::::steps
1. Haga clic en el lugar del mensaje donde va el texto y luego en **IA**, debajo del mensaje.
2. En **¿Qué debe escribir la IA?**, escriba una instrucción, como "Una frase sobre lo que hace la empresa de esta persona".
3. Elija **Una frase** o **Un párrafo** y haga clic en **Insertar**. La instrucción queda en el mensaje.
::::

Para cambiar la instrucción, haga clic en ella dentro del mensaje, edítela y haga clic en **Actualizar**.

Relaticle escribe el texto una sola vez para cada persona, en los minutos siguientes a que venza el paso. Hasta entonces, **Vista previa** y la ventana de inscripción muestran la instrucción.

La IA lee los nombres y los campos de la persona, de su empresa y de la oportunidad inscrita. Deja fuera los campos de correo electrónico, de teléfono y de texto enriquecido, y los enlaces a otros registros. No lee notas ni correos. Si el registro no dice lo suficiente, el paso queda [retenido](/es/help/sequences/work-through-the-steps#cuando-una-ejecución-lo-necesita).

La IA puede equivocarse en un dato, así que una persona lee cada texto antes de que salga el correo. Puede usarlo en un **Recordatorio de correo** o en un **Borrador para revisar**. Un paso con **Enviar automáticamente** no se puede publicar con un texto de IA.

En Relaticle Cloud, cada texto usa [1 crédito de IA](/es/help/ai-assistant/ai-credits-and-limits#lo-que-cuesta-un-texto-de-ia-en-una-secuencia) por persona.

## Cámbiela más adelante

Relaticle guarda cada cambio en el borrador por sí solo. Las nuevas inscripciones usan la versión publicada hasta que haga clic de nuevo en **Publicar**.

Un paso sin terminar, por ejemplo uno sin título, impide guardar todo el borrador. La parte superior de la página dice entonces **No guardado** y el motivo. Termine el paso y se guarda todo.

Para descartar cambios que no ha publicado, haga clic en el estado junto a **Vista previa** y luego en **Descartar cambios**. El borrador vuelve a la versión publicada. Esto no se puede deshacer.

## Los pasos

| Paso | Qué ocurre en su día |
|---|---|
| **Recordatorio de correo** | Una tarea para enviar el correo que usted escribió. Relaticle no lo envía |
| **Tarea** | Una tarea para una persona, como una llamada, un mensaje de LinkedIn o una cotización |
| **Nota** | Relaticle agrega una nota al registro |
| **Cambio en el registro** | Relaticle define o vacía campos del registro |

Un paso de correo puede hacer algo más que recordárselo. En **Al vencer**, elija **Borrador para revisar** o **Enviar automáticamente**. Estos dos modos y los pasos **Nota** y **Cambio en el registro** esperan hasta que un propietario o administrador los active. Consulte [Deje que los pasos se ejecuten sin una persona](/es/help/sequences/let-steps-run-without-a-person).

Una tarea va a la persona indicada como **Responsable de la inscripción**, salvo que el paso nombre a otro miembro. **En caso de retraso** decide qué ocurre cuando nadie responde un paso a tiempo:

- **Cerrarlo en el siguiente paso** es la opción predeterminada. El paso se cierra cuando vence el siguiente. El último paso se cierra {{ fact:sequences.listen_days }} días después de su fecha. Antes de una **Nota**, un **Cambio en el registro** o un correo con **Enviar automáticamente**, la opción dice **Esperar hasta que esté hecho**, y el paso sigue abierto hasta que usted lo responda.
- **Preguntarme** mantiene el paso abierto hasta que usted lo responda o lo omita.
- **Obligatorio** lo mantiene abierto y no se puede omitir.

## Edite una secuencia con Rela

Abra una secuencia, haga clic en **Preguntar a Rela** y diga qué cambiar, como "acorta el primer correo" o "espera tres días laborables antes de la llamada". Rela, el asistente de IA integrado, sabe qué secuencia está abierta y muestra el cambio en una tarjeta, con el texto anterior y el nuevo.

Haga clic en **Guardar** en la tarjeta. La página abierta se actualiza sola y marca cada paso cambiado con **Recién cambiado**.

Relaticle guarda lo que ha escrito antes de que se envíe su mensaje. Si cambia la secuencia mientras la tarjeta espera, la tarjeta queda desactualizada y no se puede guardar. Pregunte de nuevo a Rela.

## Encuentre, copie o retire una secuencia

En **Secuencias**, use **Ordenar**, **Agrupar** y los filtros para encontrar una. Haga clic en su estrella para tenerla en la barra lateral. El menú de cada secuencia contiene el resto:

- **Nombre y descripción** cambia ambos.
- **Duplicar** crea un borrador con los mismos pasos y ajustes. La copia está desactivada, sin nadie dentro, sin activación y sin buzones permitidos.
- **Archivar** desactiva la secuencia y la quita de la lista. Si todavía hay personas en ella, usted elige si se detienen o siguen. Para recuperarla, ponga **Estado** en **Archivada** y haga clic en **Restaurar**. Sigue desactivada hasta que haga clic en **Activar**.
- **Eliminar** aparece solo en una secuencia que nunca se publicó. No se puede deshacer.

Para que no entren personas nuevas sin archivar la secuencia, haga clic en el estado junto a **Vista previa** y desactive **Nuevas inscripciones**.

## Límites y lo que no puede hacer

| Límite | Detalle |
|---|---|
| Pasos | Hasta {{ fact:sequences.max_steps }} en una secuencia |
| Espera | De 0 a {{ fact:sequences.max_wait_days }} días antes de un paso |
| Días laborables | Excluyen sábado y domingo. Los festivos cuentan como días laborables |
| Días y horas activos | Al principio, de lunes a viernes, de 09:00 a 17:00 en su zona horaria. Cámbielos en **Ajustes**, en **Horario** |
| Archivos | Hasta {{ fact:sequences.max_files }} en un correo, cada uno de hasta {{ fact:email.max_attachment_size }} y todos juntos de hasta {{ fact:email.max_attachments_total }}. Un buzón de Microsoft [permite menos](/es/help/email-and-calendar/connect-your-microsoft-account#límites-y-lo-que-no-puede-hacer) |
| Textos de IA | Hasta {{ fact:sequences.max_prompts }} en un correo, nunca en el asunto. Una instalación autoalojada necesita una [clave de Claude o GPT, o un modelo en Ollama](/es/developers/self-hosting#variables-de-entorno) |
| Imágenes | JPG, PNG, GIF o WebP |
| Rela | Escribe el texto de un correo y no puede agregar archivos ni imágenes |
| Plan | En Relaticle Cloud, un plan de pago. La [prueba](/es/help/workspace/billing-and-plans) no incluye secuencias |
| Cuando termina el plan | No empieza nada nuevo y no se envía nada. Todavía puede leer sus secuencias y detener a las personas que están en ellas |
| Roles | Los lectores pueden ver una secuencia, pero no cambiarla ni inscribir a nadie |
