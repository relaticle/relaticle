---
title: Llamar a herramientas MCP y filtrar registros
description: Las herramientas del MCP server de Relaticle, el lenguaje de filtros de sus listas, sus recursos de esquema, su prompt CRM Overview y sus límites.
order: 7
updated: "2026-12-25"
related: [docs/mcp/overview, docs/mcp/any-mcp-client, docs/rest-api/overview]
source: c92d47c97595
---

El MCP server de Relaticle ofrece {{ fact:mcp.tool_count }} herramientas para los registros, las secuencias de seguimiento, el correo y los archivos de un espacio de trabajo. Las herramientas de lista de empresas, personas, oportunidades, tareas y notas devuelven hasta 25 registros por página y aceptan un `filter` JSON de hasta 20 condiciones.

## Herramientas disponibles

El servidor ofrece {{ fact:mcp.tool_count }} herramientas. Cubren el contexto de la cuenta, el descubrimiento entre entidades, el análisis del espacio de trabajo, CRUD completo en cinco entidades del CRM, la administración de relaciones, las secuencias de seguimiento, la subida de archivos, la lectura del correo sincronizado, la administración de borradores de correo y el envío y la programación de correo. Una conexión sin acceso al correo ve {{ fact:mcp.tool_count_without_email }} herramientas.

### Descubrimiento entre entidades

{{ fact:mcp.tools.discovery }}

### Cuenta

{{ fact:mcp.tools.account }}

### Inteligencia del espacio de trabajo

{{ fact:mcp.tools.workspace }}

### Empresas

{{ fact:mcp.tools.companies }}

### Personas

{{ fact:mcp.tools.people }}

### Oportunidades

{{ fact:mcp.tools.opportunities }}

### Tareas

{{ fact:mcp.tools.tasks }}

### Notas

{{ fact:mcp.tools.notes }}

### Secuencias

Una secuencia es una lista ordenada de pasos, cada uno con una espera previa: un correo, una tarea, una nota o un cambio en el registro. Una llamada es una tarea cuyo título lo dice. Un paso de correo o tarea se convierte en una tarea para un miembro del espacio de trabajo, salvo que un paso de correo esté configurado para ejecutarse sin una persona. Un paso de nota y un paso de cambio escriben en el registro de la ejecución sin una persona. Ninguna herramienta envía, aprueba ni reintenta un correo de una secuencia. Leer requiere acceso de lectura. Inscribir requiere además el permiso de creación, publicar o actualizar una inscripción requiere el de actualización, y guardar un borrador requiere los tres. Duplicar, archivar, restaurar o eliminar requiere esos tres y el de eliminación.

Una herramienta ve y cambia una secuencia solo hasta donde su usuario puede en la aplicación. Compartir una secuencia, añadir archivos a un correo, inscribir más de {{ fact:sequences.max_records }} registros en una llamada y exportar solo se hace en la aplicación.

{{ fact:mcp.tools.sequences }}

En Relaticle Cloud, estas herramientas necesitan un plan de pago. Sin él, cada llamada devuelve un error que lo indica.

Las herramientas de escritura aceptan hasta {{ fact:sequences.max_records }} registros en `records` y devuelven un resultado por registro, en el orden enviado. Un registro rechazado lleva `error`, así que lea cada resultado.

`list-sequences-tool` filtra por `status` (`draft`, `on`, `off` o `archived`), `author_id` y `favorite`, y ordena por `name`, `created_at`, `last_activity` o `in_progress`. Omite las secuencias archivadas salvo que pida ese estado.

`manage-sequences-tool` acepta el comando `duplicated`, `archived`, `restored` o `deleted`. Una copia es un borrador nuevo con los mismos pasos, ajustes y descripción, sin personas, activación ni permiso de buzón. `archived` desactiva la secuencia. Las personas que están en ella siguen, salvo que pase `stop_runs: true`, así que pregunte al usuario. `restored` la deja desactivada. `deleted` solo funciona con una secuencia que nunca se publicó.

Para inscribir un registro, llame a `preview-enrollment-tool` y pase cada `record` devuelto a `enroll-records-tool` con un `request_id`. Cada resultado lleva una `disposition`: `started`, `pending`, `existing`, `review` o `skip`. Solo `started` y `pending` indican que existe una inscripción. Las otras tres no llevan `error`. `request_id` es una clave de idempotencia, al inscribir y en `update-sequence-run-tool`: una repetición con el mismo id no cambia nada y devuelve la inscripción tal como está ahora. Use un id nuevo en cada intento nuevo, también después de `review`.

Cuando una persona tiene varias direcciones, la vista previa indica `review` y las enumera en `addresses`. Pase la que elija el usuario como `address`, o una cadena vacía para ninguna. `starts_on` fija el día desde el que se planifica el primer paso. `mailbox_id` fija el buzón desde el que salen los correos: uno propio del usuario, de `list-email-accounts-tool`, que el usuario haya permitido para la secuencia en la aplicación. Sin él, envía el buzón predeterminado del responsable de la inscripción. Ninguna herramienta puede usar ni pedir el buzón de un compañero.

`publish-sequence-tool` publica el borrador guardado y establece `accept_starts`. Para activar o desactivar las nuevas inscripciones sin publicar los cambios del borrador, pase `publish: false` junto con `accept_starts`.

Un paso de correo puede llevar `subject` y `body`. Escriba una variable como `{{recipient.first_name}}`, o como `{{recipient.first_name|there}}` para usar un texto alternativo cuando el valor esté vacío. `get-sequence-tool` enumera todas las variables del espacio de trabajo en `variables`. `preview-enrollment-tool` devuelve el texto rellenado para cada registro en `messages`. Los valores se rellenan de nuevo cuando llega el paso. Un número, una fecha o una opción que aparece en la vista previa queda protegido: si cambia después de la inscripción, la ejecución informa `review_needed` con un `hold`, y su responsable revisa el valor nuevo en la aplicación.

Un paso de correo también puede contener hasta {{ fact:sequences.max_prompts }} textos que la IA escribe para cada persona. Dé al paso `prompts`. Cada uno lleva un `id`, que es un ULID nuevo, una `instruction` y una `length`, que es `sentence` o `paragraph`. Ponga `{{ai.<id>}}` en el lugar del `body` donde va el texto. Se rechaza en el `subject` y no admite valor alternativo. Omita `prompts` para conservar los textos del paso. Uno que el `body` ya no nombra se elimina. La IA escribe cada texto una sola vez, cuando vence el paso, con los datos del registro. Una vista previa muestra la instrucción. Una persona lee el texto antes de que salga el correo, así que un paso con `mode` `automatic` no se puede publicar con uno. En Relaticle Cloud, cada texto usa 1 crédito de IA por persona.

Tres ajustes de `save-sequence-tool` se aplican a los correos de una secuencia. Con `one_conversation`, activado al principio, cada correo responde al anterior, con «Re:» y el primer asunto. `signature`, activado al principio, añade la firma predeterminada del buzón de envío. `unsubscribe` elige el texto del enlace para darse de baja: `default`, `short`, `polite` o `person`. La firma y el enlace van debajo de los correos que se ejecutan sin una persona.

Una secuencia puede finalizar una ejecución por sí misma. `save-sequence-tool` acepta `exit_on_meeting` y `exit_stages`, y `get-sequence-tool` enumera las etapas disponibles en `exit_stage_options`. Una respuesta en una conversación vinculada a la ejecución siempre la finaliza. Un correo que envió Relaticle queda vinculado por sí solo. También uno que una persona envió a la dirección de la ejecución desde el buzón conectado de la persona asignada o del responsable, y ese correo registra además como hecho el paso de correo abierto. Una ejecución finalizada así informa `replied`, `meeting_booked` o `stage_reached`.

Cuando un correo o una reunión puede pertenecer a una ejecución, la ejecución se pausa e informa `match_needed` con un `match`. Su `reason` es `ambiguous`, `automatic`, `conversation`, `new_email` o `report`. `new_email` significa que la persona escribió un correo nuevo en lugar de responder. Si es una respuesta o una reunión, pregunte al usuario si tenía que ver con la ejecución. `update-sequence-run-tool` acepta entonces `contacted` para sí, que finaliza la ejecución, o `resumed` para no, que continúa donde estaba. Un posible rebote lo confirma el responsable en la aplicación. Sin respuesta, la ejecución termina como `finished` después de {{ fact:sequences.listen_days }} días. Si una respuesta automática en inglés indica una fecha de regreso, se fija `resumes_at` en su lugar: la ejecución sigue por sí sola el día después de esa fecha.

Una secuencia puede proponer registros por sí sola. `save-sequence-tool` acepta `trigger`: una empresa, una persona o una oportunidad que se crea, o un campo de selección única de una de ellas que cambia a una opción. Puede llevar un `filter` y los interruptores `imports` y `mailbox`. Los cambios hechos en la app, por la API, por MCP y por el asistente siempre cuentan. Guardar o publicar un disparador no activa nada. Un propietario o administrador lo activa en la app para cada versión publicada, y nunca propone registros que ya coincidían antes. `get-sequence-tool` devuelve su estado en `entry` (`none`, `off`, `review`, `automatic`, `fallback` o `blocked`) y lista en `entry.proposals` los registros que esperan a una persona, cada uno con el motivo de la coincidencia. Un disparador está `blocked` cuando nadie que lo haya activado puede ya inscribir registros. Entonces no propone nada hasta que un propietario o administrador lo activa de nuevo en la app. Una propuesta no inicia nada. Para iniciar una, previsualiza e inscribe su registro como cualquier otro, lo que responde a la propuesta. Ninguna herramienta activa un disparador ni lo pone a iniciar por sí solo.

Un paso de correo puede configurarse para ejecutarse sin una persona. Dale el `mode` `draft`, que prepara el correo para que su remitente lo revise, o `automatic`, que lo envía. Ninguna herramienta puede permitirlo. Tras publicar, un propietario o administrador revisa y activa la versión en la aplicación, y cada responsable de una inscripción permite allí su propio buzón. Hasta que la versión esté activa, `save-sequence-tool`, `publish-sequence-tool` y `get-sequence-tool` devuelven `automation`, una `automation_note` y una `review_url` para dar al usuario. Inscribir un registro en una versión así, o reanudar su ejecución, requiere una conexión con acceso de envío de correo, y la ejecución queda vinculada a esa conexión. Una conexión solo puede hacer ambas cosas cuando su propio usuario es el responsable de la inscripción, y un paso de este tipo no se puede reasignar. Cuando la versión publicada solo crea tareas mientras una versión anterior sigue activada para registros en curso, `automation` vale `earlier`.

Cuando un paso de este tipo vence y supera todas las comprobaciones, produce un solo correo, enviado desde el buzón elegido al inscribir. Con `draft`, la ejecución informa `approval_needed` hasta que ese remitente aprueba el mensaje exacto en la aplicación. El remitente puede editar antes el mensaje allí, solo para este destinatario. El resultado `skipped` no envía nada y sigue con el paso siguiente, salvo que el paso sea obligatorio. Con `automatic`, o tras la aprobación, la ejecución informa `queued`. Solo avanza cuando el correo queda registrado como enviado, contando desde el momento en que salió de verdad. `list-sequence-runs-tool` devuelve el correo en `delivery`: su `state` (`review`, `queued`, `sending`, `sent`, `failed`, `uncertain` o `cancelled`), su `sender`, su `recipient` y el `error` de un envío fallido. Pausar o detener la ejecución cancela un correo que sigue en cola, y nunca uno ya entregado al proveedor de correo. Cuando una comprobación falla, no se envía nada y la ejecución informa `automation_held` con un `automation_hold`. El motivo `send_failed` significa que el proveedor de correo rechazó el correo: el responsable corrige lo que indica `delivery.error` y vuelve a comprobar en la aplicación, y el mismo correo entra en cola para la siguiente hora de envío. El motivo `uncertain` significa que el proveedor pudo aceptar el correo sin confirmarlo. Nunca se vuelve a enviar por sí solo. El responsable mira en la carpeta de enviados y después lo marca como enviado o lo envía de nuevo en la aplicación.

Un paso de tipo `note` añade una nota con su `body` al registro de la ejecución. Un paso de tipo `update` establece o borra campos de ese registro. Pase `entity` (`company`, `people` u `opportunity`) y `changes`, que acepta `name` y `custom_attributes`, donde `null` borra un valor. Ambos tipos se ejecutan en nombre del propietario de la inscripción, así que la versión publicada necesita la misma activación en la aplicación. No necesitan buzón, y una conexión no necesita acceso de envío de correo para una versión que no envía correos. Un paso de cambio nunca sobrescribe un valor que cambió después de empezar la ejecución. La ejecución informa entonces `automation_held` con el motivo `change_conflict`, y `change` enumera cada campo con su valor en la inscripción, el actual y el propuesto. Solo el propietario de la inscripción confirma el cambio, en la aplicación. El resultado `skipped` conserva el valor actual.

`update-sequence-run-tool` acepta el comando `opted_out` cuando un destinatario pidió no recibir más correos. Pone la dirección de la inscripción en la lista de exclusión del espacio de trabajo. Ningún paso de correo que se ejecuta sin una persona vuelve a enviarse a esa dirección, en ninguna secuencia, y un recordatorio sigue convirtiéndose en tarea. La inscripción conserva su estado, y una sin dirección rechaza el comando. Un destinatario también puede darse de baja con el enlace del correo, y un rebote permanente pone la dirección en la lista. Una dirección que se dio de baja con el enlace permanece en ella. Un propietario o administrador puede quitar cualquier otra dirección, en la aplicación. `list-sequence-runs-tool` informa `suppressed` para una dirección así. Un paso que vence para ella queda retenido con el motivo `suppressed`, y `skipped` lo omite salvo que el paso sea obligatorio. Un paso de este tipo que vence para una inscripción sin dirección queda retenido con el motivo `address`, y `skipped` lo omite del mismo modo. `preview-enrollment-tool` indica `review` para una dirección suprimida cuando la versión tiene pasos que se ejecutan sin una persona. Si la versión solo crea tareas, el registro se inicia y lleva un aviso en `notices`. Un informe de entrega que no deja claro que la dirección falló de forma permanente informa `match_needed`, como una respuesta dudosa.

Un paso de correo puede esperar un momento antes de seguir. La ejecución informa entonces `wait`. Un recordatorio solo informa `ai_text`:

| `wait` | Qué espera el paso |
|---|---|
| `sync_stale` | Que el buzón de envío sincronice su correo entrante, para que una respuesta todavía pueda detener la ejecución |
| `signals` | Que se compruebe si hay respuestas en el correo entrante nuevo |
| `pace` | Su turno. Los correos de secuencias salen de un buzón con al menos {{ fact:sequences.gap_minutes }} minutos de diferencia, durante el horario de envío, primero los seguimientos |
| `conversation` | Que Outlook vincule el correo anterior al que responde. Después de un día sale como correo nuevo |
| `outbox_full` | Sitio en la bandeja de salida del remitente |
| `outbox` | Que la bandeja de salida envíe el correo en cola |
| `ai_text` | Que la IA escriba el texto para esta persona. Tarda unos minutos |
| `approval` | Que el remitente apruebe el correo en la aplicación |

Todos menos `approval` se resuelven solos. Cuando puede faltar correo entrante, el paso queda retenido con un motivo que empieza por `sync_`. `automation_hold.recovery` indica entonces qué hace el propietario del buzón en la aplicación, y `preview-enrollment-tool` indica `review` para ese propietario hasta que lo haga.

Cuando la IA no pudo escribir un texto, la ejecución informa `automation_held` con el motivo `ai_failed`, o `ai_credits` si el espacio de trabajo no tiene más créditos de IA. `automation_hold.recovery` es `retry_text`. No se envió nada, y un texto fallido no usa ningún crédito. El responsable vuelve a comprobar en la aplicación, o `skipped` omite el paso salvo que sea obligatorio.

`sequence-report-tool` devuelve los totales de una secuencia sobre las inscripciones que el usuario puede ver. `from` y `to` son el primer y el último día, como `YYYY-MM-DD`, y limitan el informe a las inscripciones que empezaron entre ellos. Sin ellos, el informe abarca toda la vida de la secuencia. `statuses` cuenta cada inscripción una vez según su estado actual: `waiting`, `review`, `paused`, `held`, `failed`, `active` o `finished`. Los siete suman `runs` con cualquier filtro, y `opened` cuenta las inscripciones que abren todos los filtros juntos. `events` cuenta los resultados registrados e indica cuántas inscripciones contienen alguno: `emails_sent`, `replies`, `contacts_made`, `meetings`, `opt_outs` y `bounces`. `exits` reparte las inscripciones finalizadas según el motivo por el que terminaron. `contacts_made` cuenta las veces que una persona registró que habló con el destinatario, lo que también termina la ejecución como `contacted`. Una salida no es un éxito. Cada total incluye `criteria`. Páselos a `list-sequence-runs-tool` para obtener las inscripciones que lo componen. Las inscripciones sin responsable aparecen con el valor `none` en `owner`.

El informe también devuelve tasas, cada una como `count` de `of`. Cuentan personas, así que una persona con varias inscripciones cuenta una vez.

| Campo | Qué contiene |
|---|---|
| `reply_rate` | Las personas que respondieron, de las que recibieron un correo. `null` mientras no haya un buzón conectado, porque entonces no se puede encontrar ninguna respuesta. No lo lea nunca como 0 % |
| `contact_rate` | Las personas cuya ejecución terminó como `contacted`, `replied` o `meeting_booked`, de las que empezaron |
| `steps` | Para cada paso, las personas que llegaron a él, los correos enviados y la tasa de respuesta. Una respuesta pertenece al último correo enviado antes de ella |
| `owners` | Para cada responsable, las inscripciones y ambas tasas |
| `weeks` | Las personas que empezaron cada semana, identificada por su lunes, y cuántas de ellas respondieron |
| `deleted` | Las inscripciones cuyo registro o persona se eliminó. Ningún otro número las incluye |

### Correo electrónico

Estas herramientas aparecen solo para una conexión a la que se dio acceso al correo. Las herramientas de lectura muestran el correo sincronizado que su usuario puede ver, con el nivel de uso compartido que eligió el propietario del buzón, además de los borradores y la bandeja de salida del propio usuario. Las herramientas de buzón, borrador, envío y bandeja de salida trabajan sobre los buzones y correos del propio usuario.

Las dos herramientas de lectura necesitan acceso de lectura. La herramienta de buzón aparece para una conexión con permiso de redactar o enviar, y las tres herramientas de borrador para una con permiso de redactar. Las herramientas de envío, cancelación, reprogramación y reintento necesitan el permiso de envío y un rol que pueda enviar mediante un asistente. Un envío programado nunca sale antes de la retención. Un correo va a un máximo de {{ fact:mcp.email_max_recipients }} destinatarios en total entre Para, CC y CCO. Un usuario puede tener hasta {{ fact:mcp.email_max_due }} correos del asistente programados para salir en las próximas 24 horas. Los correos programados para más tarde no cuentan para ese límite.

Un correo en cola sigue ligado a la conexión que lo puso en cola. No se envía si esa conexión se revoca, se elimina o vence antes de la hora de envío. Lo mismo ocurre si el rol de su usuario ya no permite enviar mediante un asistente. Entonces espera en la bandeja de salida, en **Fallidos**, con el motivo.

{{ fact:mcp.tools.email }}

### Archivos

{{ fact:mcp.tools.files }}

Las subidas quedan pendientes durante 24 horas. Guardar un registro cuyo cuerpo de editor de texto enriquecido incrusta el archivo lo reclama. Los archivos no reclamados se purgan.

## Listar y escribir registros

Las herramientas de lista de entidades aceptan `filter`, `sort`, `include`, `fields`, `compact_links`, `per_page` (15 por defecto, máximo 25) y `page`. `sort` es un objeto con `field` y `direction` (`asc` o `desc`). `include` indica registros relacionados o conteos de relaciones. Una relación a muchos devuelve como máximo 10 registros por elemento, los más recientes primero, y `relationship_meta` da su total. Una herramienta de lista rechaza cualquier otro argumento. Para encontrar registros por palabras en todas las entidades, use la herramienta `search`.

Para acortar la lista, use `"fields": ["name", "custom_attributes.amount"]`. Se conservan los identificadores, las URL y los conteos solicitados. Si falta el importe, recibe `null`. Con `compact_links` en `true`, los registros vinculados muestran el identificador y el nombre, y las oportunidades también la etapa. Omita ambas opciones para ver todos los detalles.

`sort` acepta un campo nativo o un atributo personalizado que guarde un solo valor. Un campo que guarda una lista, como correo, teléfono, enlace o etiquetas, no se puede ordenar.

Las respuestas de lista incluyen `page`, `per_page`, `total`, `has_more` y `next_page`. Las herramientas de creación y actualización aceptan `custom_attributes` como pares clave-valor. Una escritura guarda un teléfono en formato E.164, un dominio como host simple y una fecha y hora como su instante UTC. Una fecha sin hora escrita en un atributo de fecha y hora se guarda como el inicio de ese día en la zona horaria del usuario del token. Una hora sin desfase se sigue leyendo como UTC.

Un atributo de registro acepta una lista de IDs de registros, y la lista reemplaza todos los vínculos del atributo. Pase la lista completa. `[]` o `null` quita todos los vínculos. Algunos vínculos permiten que un registro pertenezca a un solo registro. Nombrar un registro que ya tiene otro registro falla con el nombre de ese registro. Para moverlo, pase `{"ids": ["01JZ8K3M5N7P9Q2R4S6T8V0W1X"], "replace": true}`.

## Filtrar registros

Pase `filter` a una herramienta de lista para acotar los registros que devuelve. Un filtro es un objeto JSON. La [API REST](/es/developers/rest-api) y Rela, el asistente de IA integrado, leen el mismo filtro.

Cada clave de un filtro es una de estas:

| Clave | Significado |
|---|---|
| `$and`, `$or`, `$not` | Lógica |
| `$eq`, `$in`, `$contains` y los demás operadores | Una prueba sobre el campo o la relación que los rodea |
| Un campo nativo como `name` o `created_at` | Una condición sobre una de las columnas propias del registro |
| Una relación como `company` o `assignees` | Una condición sobre registros vinculados |
| `custom_attributes` | Condiciones sobre sus atributos personalizados, con el código del campo como clave |
| Un subcampo como `domain` | Una parte de un valor de correo o de enlace |

Una clave que empieza con `$` es una palabra clave. Toda otra clave es un nombre. No hay forma abreviada: `{"stage": "Won"}` es un error, y también lo es un operador sin su `$`.

Los campos nativos y las relaciones van en el nivel superior. Los atributos personalizados van bajo `custom_attributes`, así que un atributo personalizado con el código `name` nunca choca con el `name` nativo.

### Campos nativos y relaciones

| Entidad | Nombres de filtro |
|---|---|
| Empresas | Campos nativos `name`, `created_at`, `updated_at`, `creation_source`. Relaciones de registro `people`, `opportunities`. Relaciones de miembro `creator`, `accountOwner`. |
| Personas | Campos nativos `name`, `created_at`, `updated_at`, `creation_source`. Relación de registro `company`. Relación de miembro `creator`. |
| Oportunidades | Campos nativos `name`, `created_at`, `updated_at`, `creation_source`, `stale_days`, `is_open`. Relaciones de registro `company`, `contact`, `tasks`, `notes`. Relación de miembro `creator`. |
| Tareas | Campos nativos `title`, `created_at`, `updated_at`, `creation_source`, `assigned_to_me`, `is_open`, `company_history`. Relaciones de registro `companies`, `people`, `opportunities`. Relaciones de miembro `creator`, `assignees`. |
| Notas | Campos nativos `title`, `created_at`, `updated_at`, `creation_source`, `company_history`. Relaciones de registro `companies`, `people`, `opportunities`. Relación de miembro `creator`. |

`is_open` acepta `{"$eq": true}` o `{"$eq": false}`. Los registros sin etapa o estado cuentan como abiertos. Para filtrar oportunidades con `is_open`, marque una etapa como ganada.

Para buscar oportunidades abiertas sin tareas abiertas, use `{"is_open":{"$eq":true},"$not":{"tasks":{"is_open":{"$eq":true}}}}`. Pase el mismo `filter` a `aggregate-opportunities-tool` para sumar los importes y contar los registros de todas las páginas. El resumen cuenta las oportunidades abiertas sin tareas abiertas y las que no tienen tareas ni notas. Solo cuentan los vínculos directos.

En tareas y notas, `companies` busca vínculos directos. Use `{"company_history":{"$in":["01J8Z4Y6T5Q2M9N3B7K1W0X8VD"]}}` con el identificador de una empresa para incluir sus personas y oportunidades. Cada resultado aparece una vez con sus vínculos directos.

`name` y `title` aceptan los operadores de texto. `created_at` y `updated_at` aceptan los operadores de fecha y hora. Un operando de fecha es `YYYY-MM-DD` o una fecha y hora ISO 8601 como `2026-10-01T09:30:00Z`, y cualquier otro formato es un error. Una fecha y hora con desfase, como `2026-10-01T13:00:00+05:00`, se lee como el mismo instante en UTC. En estos campos y en un atributo personalizado de fecha y hora, una fecha sin hora cubre ese día completo en la zona horaria del usuario del token, que devuelve la herramienta de identidad. `creation_source` es una selección única con los valores `web`, `sample`, `import`, `api`, `mcp`, `chat`, `mailbox`, `system` y `sequence`. `stale_days` coincide con oportunidades por días completos sin actividad, como en `{"$gte": 30}`. `assigned_to_me` acepta `{"$eq": true}`.

### Combinar condiciones

- Las claves de un mismo objeto se combinan con AND.
- `$or` recibe una lista de objetos de condición y devuelve los registros que cumplen cualquiera de ellos.
- `$and` también recibe una lista. Úselo cuando un objeto necesitaría dos claves `$or`.
- `$not` recibe un objeto de condición. Devuelve todos los registros que ese objeto no devuelve, incluidos los registros donde el campo está vacío.
- Una lista `$and` o `$or` vacía, un objeto `$not` vacío y un nodo de relación vacío son errores. Un filtro vacío significa que no hay filtro.

### Filtrar mediante una relación

Un nodo de relación contiene la misma gramática de filtro, aplicada a los registros relacionados. Los nombres dentro de él pertenecen a la entidad relacionada.

- Las relaciones de registro aceptan `$in`, `$not_in` (IDs de registro) y `$is_empty`, o condiciones sobre el registro relacionado.
- Las relaciones de miembro aceptan `$in`, `$not_in` (IDs de miembro) y `$is_empty`. Los nombres y correos de los miembros no se pueden filtrar. Quien dejó el espacio de trabajo ya no cuenta como miembro, así que un registro que creó coincide con `{"creator": {"$is_empty": true}}`.
- Una relación de varios registros coincide cuando al menos un registro relacionado coincide. Todas las condiciones de un mismo nodo de relación se aplican al mismo registro relacionado. Para encontrar registros sin ninguno, envuelva el nodo en `$not`.
- Las relaciones se anidan como máximo 2 niveles, como `company` y luego `people`.

### Operadores por tipo de campo

Los campos nativos aceptan los operadores del tipo de campo con el que coinciden. `$is_empty` acepta `true` o `false`.

| Tipo de campo | Operadores |
|---|---|
| Selección única (selección, estado, opciones excluyentes, botones de alternancia), `creation_source` | `$eq`, `$in`, `$not_in`, `$is_empty` |
| Selección múltiple (selección múltiple, lista de casillas), etiquetas | `$has_any`, `$has_none`, `$is_empty` |
| Registro, relación | `$has_any`, `$has_none`, `$contains`, `$is_empty` |
| Correo electrónico, teléfono, enlace, dominio | `$has_any`, `$has_none`, `$contains`, `$starts_with`, `$ends_with`, `$is_empty` |
| Texto | `$eq`, `$in`, `$contains`, `$starts_with`, `$ends_with`, `$is_empty` |
| Número, moneda, fecha, fecha y hora | `$eq`, `$gt`, `$gte`, `$lt`, `$lte`, `$is_empty` |
| Casilla, interruptor | `$eq`, `$is_empty` |

Los campos de correo y de enlace también aceptan un subcampo `domain` con `$in` y `$not_in`. Coincide con el dominio de cada valor, así que `{"domain": {"$in": ["canva.com"]}}` encuentra todas las direcciones de `canva.com`. Un dominio es un host simple. Una ruta, un usuario o un puerto es un error.

Los campos de texto largo, texto enriquecido y color no aceptan filtro. Tampoco un campo cifrado antiguo o inactivo.

### Cómo coinciden los valores

- Los valores de selección aceptan la etiqueta de la opción o su ID. Una etiqueta desconocida devuelve un error con las etiquetas válidas. Una etiqueta ambigua pide el ID de la opción.
- Los valores de correo y de enlace coinciden sin distinguir mayúsculas de minúsculas. Un enlace también coincide con o sin su esquema, así que `acme.com/team` encuentra `https://acme.com/team`.
- Los valores de dominio coinciden como host simple o como URL completa, con o sin `www.`, así que `https://www.acme.com/about` encuentra `acme.com`.
- Los valores de teléfono coinciden en cualquier formato. Un operando de teléfono necesita un código de país, como `+1 415 555 0100`. Un operando sin él devuelve el error `phone_number needs a country code, for example +1 415 555 0100.`
- Las etiquetas coinciden con el valor almacenado exacto.
- Un campo de registro o de relación acepta los IDs de los registros a los que se vincula. `$contains` sobre él coincide con parte del nombre de un registro vinculado.
- `$contains`, `$starts_with` y `$ends_with` ignoran las mayúsculas y minúsculas. En un campo con varios valores, coinciden cuando cualquier valor coincide. Comparan el operando tal como se escribió con el valor tal como está almacenado. Un teléfono se almacena como `+14155550100`, con una extensión como `;ext=12` y sin espacios, así que `+1415` coincide y `+1 415` no. Un enlace conserva un esquema solo cuando se escribió uno, así que `https://acme` coincide con `https://acme.com/team` y `acme` no. Un dominio se almacena como host simple, sin esquema ni `www.`.
- En un campo de texto, `$eq` y `$in` comparan el valor completo, distinguiendo mayúsculas y minúsculas.
- `$not_in` y `$has_none` también coinciden con los registros donde el campo está vacío.
- El vínculo de un campo de registro con un registro eliminado equivale a no tener vínculo.

### Límites del filtro

Un filtro contiene como máximo 20 condiciones, contadas como cada operador a cualquier profundidad. Anida `$and`, `$or` y `$not` como máximo 3 niveles y las relaciones como máximo 2 niveles. Una lista contiene como máximo 100 valores.

### Ejemplos

Oportunidades de al menos 10,000 que están en Proposal/Price Quote o Negotiation/Review. La condición fuera de `$or` se combina con él mediante AND.

```json
{
  "custom_attributes": {"amount": {"$gte": 10000}},
  "$or": [
    {"custom_attributes": {"stage": {"$eq": "Proposal/Price Quote"}}},
    {"custom_attributes": {"stage": {"$eq": "Negotiation/Review"}}}
  ]
}
```

Oportunidades de empresas con el interruptor `icp` activado. `company` es una relación, así que su nodo contiene condiciones sobre la empresa, incluidos sus atributos personalizados.

```json
{"company": {"custom_attributes": {"icp": {"$eq": true}}}}
```

Personas con una dirección de correo en un dominio. Funciona igual con un campo de enlace.

```json
{"custom_attributes": {"emails": {"domain": {"$in": ["canva.com"]}}}}
```

Las etiquetas de etapa y los códigos de campo pertenecen a su espacio de trabajo. Llame a `get-crm-schema-tool` para leer los suyos.

### Leer el vocabulario de filtros

`get-crm-schema-tool` devuelve `filterable_fields` para un tipo de entidad. Tiene tres partes:

- Cada campo nativo y relación por nombre, con su `type`, sus `operators` y un `example`. Las relaciones agregan la `entity` relacionada. `creation_source` agrega sus `values`. Las relaciones y los filtros calculados agregan un `operand` que indica lo que aceptan.
- `types` asigna cada tipo de atributo personalizado presente en su espacio de trabajo a sus `operators`, a su regla `matching`, a su regla `partial_matching` cuando la tiene y a cualquier `sub_fields`. Un tipo cuyos valores se escriben libremente también lleva un `example`, y un tipo de selección lo lleva en el campo.
- `custom_attributes` enumera cada atributo personalizado filtrable por código, con su `name` y su `type`. Un campo de selección también lleva sus `options` y un `example` construido con ellas.

### Errores de filtro

Un filtro no válido devuelve un error que nombra la parte que hay que corregir. Por ejemplo, un código de atributo personalizado desconocido devuelve `"stagee" is not a filterable custom attribute on opportunity. Available: amount, close_date, stage.` Un operador sin `$` devuelve `Operators start with $. Use $eq.`

Los nombres planos del filtro anterior ya no existen. Dentro de `filter`, claves como `search`, `created_after`, `company_id` y `assignee_ids` devuelven un error que nombra el reemplazo, por ejemplo `company_id was replaced. Use company (or companies) with $in.` Los mismos nombres enviados junto a `filter` devuelven ese error también.

{#schema-resources}
## Recursos de esquema

El servidor expone cinco recursos de esquema que describen los campos de cada entidad, incluidos los atributos personalizados que haya configurado su espacio de trabajo, además de un recurso de resumen:

| URI del recurso | Descripción |
|---|---|
| `relaticle://schema/company` | Campos y atributos personalizados de la empresa |
| `relaticle://schema/people` | Campos y atributos personalizados de la persona |
| `relaticle://schema/opportunity` | Campos y atributos personalizados de la oportunidad |
| `relaticle://schema/task` | Campos y atributos personalizados de la tarea |
| `relaticle://schema/note` | Campos y atributos personalizados de la nota |
| `relaticle://summary/crm` | Conteos de registros, el pipeline por etapa, las oportunidades abiertas sin tareas abiertas o sin tareas ni notas, y el estado de las tareas |

La compatibilidad con recursos varía según el cliente MCP. Use `get-crm-schema-tool` antes de escribir un atributo personalizado cuando su cliente no exponga los recursos automáticamente.

## Prompt CRM Overview

El servidor incluye un prompt integrado, `crm-overview-prompt`. Le da al agente una instantánea del espacio de trabajo: los conteos de registros de cada entidad y las empresas y personas creadas más recientemente.

## Prompts de ejemplo

Una vez conectado, pruebe estos en su asistente de IA:

- "Liste todas mis empresas"
- "Cree una empresa nueva llamada Acme Corp"
- "Muéstreme las personas de la empresa X"
- "Cree una tarea para dar seguimiento a John la próxima semana"
- "Deme una visión general de mi CRM"
- "Cambie el nombre de la empresa X a Y"
- "Elimine la tarea con el ID abc-123"

## Solución de problemas

### Error Unauthorized o 401

El token es incorrecto, venció o se eliminó, y el servidor responde `{"message":"Unauthenticated."}`. Cree uno nuevo en **Tokens de acceso**, desde el menú de su avatar, y actualice el cliente.

### Invalid ability provided

Al token le falta el permiso que necesita la herramienta, como **Eliminar** para una herramienta de eliminación. Abra **Tokens de acceso** desde el menú de su avatar, haga clic en **Editar permisos** (el icono del candado) en la fila del token y márquelo.

### No se devuelven datos

El MCP server limita todos los datos al espacio de trabajo asociado a su token. Asegúrese de que el token se creó para el espacio de trabajo correcto y de que el espacio de trabajo tiene datos.

### Conexión rechazada

Verifique que el cliente apunte a `{{ fact:mcp.url }}`.

### Los atributos personalizados no aparecen

Los atributos personalizados son específicos de cada espacio de trabajo. Si no los ve, confirme que están configurados para su espacio de trabajo en **Configuración > Atributos personalizados**. Luego llame a `get-crm-schema-tool` para el tipo de entidad.

## Límites y lo que no puede hacer

| Límite | Detalle |
|---|---|
| Solicitudes de herramientas | {{ fact:mcp.limits }} por minuto por usuario autenticado. En Relaticle Cloud, los planes con límites de API más altos lo elevan en el mismo factor |
| Endpoints de inicio de sesión de OAuth | 20 por minuto por dirección IP |
| Registros por página | 25, y 15 cuando se omite `per_page` |
| Tamaño del filtro | 20 condiciones, 3 niveles de lógica, 2 niveles de relaciones y 100 valores en una lista |
| Atributo de registro | {{ fact:links.max_ids }} IDs de registros en un valor |
| Destinatarios de correo | {{ fact:mcp.email_max_recipients }} en total entre Para, CC y CCO |
| Correos del asistente programados | {{ fact:mcp.email_max_due }} por usuario en las próximas 24 horas |
| Cargas pendientes | Se eliminan a las 24 horas si ningún registro las reclama |
| Reuniones | No disponibles |
