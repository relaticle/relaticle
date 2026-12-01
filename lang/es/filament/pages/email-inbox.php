<?php

declare(strict_types=1);

return [
    'navigation_label' => 'Correos',
    'account_filter' => [
        'label' => 'Buzón',
    ],
    'tabs' => [
        'drafts' => 'Borradores',
        'outbox' => 'Bandeja de salida',
        'templates' => 'Plantillas',
    ],
    'drafts' => [
        'columns' => [
            'subject' => 'Borrador',
            'last_edited' => 'Última edición',
        ],
        'actions' => [
            'open' => 'Seguir escribiendo',
            'delete' => 'Eliminar borrador',
            'delete_selected' => 'Eliminar borradores',
        ],
        'empty' => [
            'heading' => 'No hay borradores',
            'description' => 'Los mensajes que cierre sin enviar se guardan aquí.',
        ],
        'notifications' => [
            'deleted' => 'Borrador eliminado',
            'bulk_deleted' => '{1}1 borrador eliminado|[2,*]:count borradores eliminados',
        ],
    ],
    'outbox' => [
        'empty' => [
            'heading' => 'No hay correos en la bandeja de salida',
            'description' => 'Los correos en cola y programados aparecen aquí hasta que se envían.',
        ],
    ],
    'search' => [
        'placeholder' => 'Buscar correos…',
        'clear' => 'Borrar búsqueda',
    ],
    'subject' => [
        'none' => '(sin asunto)',
        'hidden' => '(asunto oculto)',
    ],
    'pagination' => [
        'previous' => 'Anterior',
        'next' => 'Siguiente',
        'range' => ':first–:last de :total',
    ],
    'list_empty' => [
        'no_results' => 'No hay resultados para ":search"',
        'all' => 'No hay correos',
        'sent' => 'No hay correos enviados',
        'inbox' => 'No hay correos recibidos',
    ],
    'list_row' => [
        'via' => 'a través de :name',
        'via_mailboxes' => '{1}a través de 1 buzón|[2,*]a través de :count buzones',
        'access_granted_via' => 'Acceso concedido a través de',
        'timestamp_yesterday' => 'Ayer, :time',
        'request_access' => 'Solicitar acceso a :name',
        'requested' => 'Solicitado',
        'opening' => 'Abriendo…',
    ],
    'pending_access' => [
        'heading' => '{1}1 solicitud de acceso pendiente|[2,*]:count solicitudes de acceso pendientes',
        'unknown_user' => 'Persona desconocida',
        'approve' => 'Aprobar',
        'deny' => 'Denegar',
    ],
    'compose' => [
        'label' => 'Redactar',
        'notifications' => [
            'queued' => [
                'title' => 'Correo en cola',
                'body' => 'Su correo se está enviando.',
            ],
        ],
    ],
    'privacy_gate' => [
        'metadata_only' => [
            'heading' => 'El cuerpo y el asunto del correo están restringidos',
            'description' => 'Puede ver los participantes y la fecha. Solicite acceso para ver el asunto y el cuerpo.',
        ],
        'subject_only' => [
            'heading' => 'El cuerpo del correo está restringido',
            'description' => 'Puede ver el asunto. El cuerpo completo del correo está oculto. Solicite acceso para ver más.',
        ],
        'private' => [
            'heading' => 'Este correo es privado',
            'description' => 'Solo el propietario del correo puede ver este contenido.',
        ],
        'request_hint' => 'Seleccione :action arriba para pedir más acceso.',
        'request_pending' => 'Su solicitud de acceso está pendiente.',
    ],
    'reader' => [
        'heading' => 'Ver correo',
        'internal' => 'Correo interno. Solo los miembros del espacio de trabajo pueden verlo.',
        'unknown_sender' => '(remitente desconocido)',
        'no_body' => '(sin cuerpo del mensaje)',
        'attachments' => [
            'unnamed' => 'Archivo sin nombre',
            'processing' => 'procesando…',
        ],
    ],
    'back_to_list' => 'Volver a la lista',
    'recipients' => [
        'from' => 'De',
        'to' => 'para',
        'to_heading' => 'Para',
        'cc' => 'cc',
        'cc_heading' => 'Cc',
        'more' => '{1}y 1 más|[2,*]y :count más',
        'details' => 'Remitente y destinatarios',
    ],
    'row_actions' => [
        'label' => 'Acciones del correo',
    ],
    'mark_all_read' => [
        'label' => 'Marcar todo como leído',
    ],
    'reply_forward' => [
        'modal_headings' => [
            'reply_all' => 'Responder a todos',
            'forward' => 'Reenviar',
            'reply' => 'Responder',
        ],
        'notifications' => [
            'queued' => [
                'title' => 'Correo en cola',
            ],
        ],
    ],
    'sharing' => [
        'label' => 'Uso compartido',
        'modal_heading' => 'Configuración de uso compartido',
        'fields' => [
            'privacy_tier' => [
                'label' => '¿Quién puede ver este correo?',
            ],
            'shares' => [
                'label' => 'Compartir con miembros específicos',
                'description' => 'Dé a miembros concretos más acceso del que permite la opción de arriba.',
                'add_action_label' => 'Agregar miembro',
                'new_item' => 'Nuevo miembro',
            ],
            'shared_with' => [
                'label' => 'Miembro',
                'placeholder' => 'Elija un miembro…',
            ],
            'tier' => [
                'label' => 'Nivel de acceso',
            ],
        ],
        'notifications' => [
            'saved' => [
                'title' => 'Configuración de uso compartido guardada.',
            ],
        ],
    ],
    'request_access' => [
        'label' => 'Solicitar acceso',
        'fields' => [
            'tier_requested' => [
                'label' => 'Nivel de acceso solicitado',
            ],
        ],
        'notifications' => [
            'pending' => [
                'title' => 'Ya tiene una solicitud pendiente para este correo.',
            ],
            'sent' => [
                'title' => 'Solicitud de acceso enviada.',
            ],
        ],
    ],
    'compose_form' => [
        'signature' => [
            'label' => 'Firma',
        ],
    ],
    'health' => [
        'nav_badge' => '!',
        'nav_tooltip' => 'Uno de sus buzones necesita atención',
    ],
    'filters' => [
        'mailbox' => 'Buzón',
        'from' => 'De',
        'to' => 'Para',
        'direction' => 'Dirección',
        'has_attachment' => 'Con archivo adjunto',
        'sent_at' => 'Fecha',
        'record' => 'Vinculado a',
        'category' => 'Categoría',
        'label' => 'Filtros',
        'chip' => ':filter: :value',
        'apply' => 'Aplicar',
        'remove' => 'Quitar el filtro :filter',
        'edit' => 'Editar el filtro :filter como texto',
        'clear_all' => 'Borrar todo',
        'yes' => 'Sí',
        'no' => 'No',
        'after' => 'después del :date',
        'before' => 'antes del :date',
        'on_or_before' => 'en o antes del :date',
        'starts_with' => 'que empieza por :name',
        'count' => '{1}1 seleccionado|[2,*]:count seleccionados',
        'one_record_type' => 'Elija registros de un solo tipo: empresas, personas u oportunidades.',
        'ignored' => 'Se ignoró el filtro de este enlace. :reason',
        'fields' => [
            'mailboxes' => 'Buzones',
            'after' => 'En o después de',
            'before' => 'En o antes de',
            'records' => 'Registros',
            'categories' => 'Categorías',
        ],
    ],
    'categories' => [
        'scheduling' => 'Agenda',
        'marketing' => 'Marketing',
        'invoice' => 'Factura',
        'support' => 'Soporte',
        'sales' => 'Ventas',
        'personal' => 'Personal',
        'other' => 'Otro',
    ],
    'automated_reasons' => [
        'list' => 'Lista de correo',
        'auto_submitted' => 'Respuesta automática',
        'bulk' => 'Correo masivo',
        'role_sender' => 'Enviado desde una dirección genérica como no-reply o marketing',
        'provider_category' => 'Archivado en una categoría de Gmail',
    ],
    'views' => [
        'needs_reply' => 'Por responder',
        'awaiting_reply' => 'Esperando respuesta',
        'all' => 'Todas',
        'unlinked' => 'Sin vincular',
        'automated' => 'Automáticas',
        'done' => 'Hechas',
        'newer' => 'Más recientes',
        'older' => 'Más antiguas',
        'no_match' => 'Ninguna conversación coincide.',
        'no_match_hint' => 'La búsqueda abarca los asuntos y cuerpos que puede leer, y todos los nombres y direcciones.',
        'empty' => [
            'needs_reply' => 'No hay nada pendiente para usted.',
            'awaiting_reply' => 'Nadie le debe una respuesta.',
            'all' => 'Aún no hay conversaciones.',
            'unlinked' => 'Cada conversación está en un registro.',
            'automated' => 'No hay correos automáticos.',
            'done' => 'Las conversaciones que marque como hechas aparecen aquí. Vuelven cuando alguien escribe de nuevo.',
        ],
    ],
    'conversation_row' => [
        'me' => 'Yo',
        'unread' => 'No leída',
        'unlinked' => 'Sin vincular',
        'more_records' => '+:count',
    ],
    'triage' => [
        'too_many' => 'Seleccione como máximo :max conversaciones a la vez.',
        'stale' => 'La lista cambió. Actualícela e inténtelo de nuevo.',
        'skipped' => [
            'not_available' => 'no disponible',
            'not_in_your_mailbox' => 'no está en su buzón',
        ],
        'done_badge' => 'Hecha',
        'actions' => [
            'done' => 'Marcar como hecha',
            'reopen' => 'Reabrir',
            'mark_read' => 'Marcar como leída',
            'mark_unread' => 'Marcar como no leída',
        ],
        'selection' => [
            'toolbar' => 'Conversaciones seleccionadas',
            'count' => ':count seleccionadas',
            'select' => 'Seleccionar :subject',
            'select_page' => 'Seleccionar todo en esta página',
            'clear' => 'Borrar selección',
        ],
        'toast' => [
            'markDone' => 'Conversación marcada como hecha en Relaticle.|:count conversaciones marcadas como hechas en Relaticle.',
            'reopen' => 'Conversación reabierta.|:count conversaciones reabiertas.',
            'markRead' => 'Conversación marcada como leída.|:count conversaciones marcadas como leídas.',
            'markUnread' => 'Conversación marcada como no leída.|:count conversaciones marcadas como no leídas.',
            'unchanged' => [
                'markDone' => 'La conversación ya estaba marcada como hecha.|:count conversaciones ya estaban marcadas como hechas.',
                'reopen' => 'La conversación ya estaba abierta.|:count conversaciones ya estaban abiertas.',
                'markRead' => 'La conversación ya estaba leída.|:count conversaciones ya estaban leídas.',
                'markUnread' => 'La conversación ya estaba sin leer.|:count conversaciones ya estaban sin leer.',
            ],
            'skipped' => ':count omitidas: :reason.',
            'undo' => 'Deshacer',
            'undo_hint' => 'Puede deshacerlo durante 5 segundos.',
            'undo_key_hint' => 'Pulse Z para deshacer.',
            'dismiss' => 'Descartar',
        ],
    ],
    'shortcuts' => [
        'heading' => 'Atajos de teclado',
        'close' => 'Cerrar',
        'single_keys_on' => 'Los atajos de una tecla están activados.',
        'single_keys_off' => 'Los atajos de una tecla están desactivados.',
        'profile_link' => 'Cambiar en su perfil',
        'labels' => [
            'next' => 'Siguiente conversación',
            'previous' => 'Conversación anterior',
            'open' => 'Abrir conversación',
            'close' => 'Cerrar',
            'clear_selection' => 'Borrar selección',
            'reply' => 'Responder',
            'reply_all' => 'Responder a todos',
            'forward' => 'Reenviar',
            'done' => 'Marcar como hecha o reabrir',
            'mark_unread' => 'Marcar como no leída',
            'focus_search' => 'Buscar',
            'compose' => 'Nuevo correo',
            'help' => 'Atajos de teclado',
            'undo' => 'Deshacer',
            'select' => 'Seleccionar conversación',
            'link' => 'Vincular registro',
            'send' => 'Enviar correo',
            'send_later' => 'Enviar más tarde',
            'draft_with_rela' => 'Redactar con Rela',
            'summarize' => 'Resumir conversación',
        ],
        'scopes' => [
            'list' => 'Lista de conversaciones',
            'reader' => 'Al leer una conversación',
            'composer' => 'Al redactar un correo',
            'global' => 'En cualquier lugar',
        ],
    ],
    'unlinked_senders' => [
        'conversations' => '{1} :count conversación|[2,*] :count conversaciones',
        'wrote' => '{1} Escribió una vez|[2,*] Escribió :count veces',
        'expand' => 'Mostrar conversaciones de :name',
        'link' => 'Vincular',
        'newer' => 'Más recientes',
        'older' => 'Más antiguos',
        'create_person' => [
            'label' => 'Crear persona',
            'heading' => 'Crear una persona para este remitente',
            'submit' => 'Crear',
            'exists_heading' => ':name ya tiene esta dirección',
            'exists_description' => 'Vincule las conversaciones de :address con :name en lugar de crear una segunda persona.',
            'link_to' => 'Vincular a :name',
            'kept_removed' => '{1}Una conversación quitada antes de :name sigue quitada.|[2,*]:count conversaciones quitadas antes de :name siguen quitadas.',
        ],
        'link_existing' => [
            'label' => 'Vincular a una persona existente',
            'heading' => 'Agregar :address a una persona',
            'submit' => 'Agregar dirección',
        ],
        'fields' => [
            'name' => 'Nombre',
            'email' => 'Dirección de correo electrónico',
            'person' => 'Persona',
        ],
        'notifications' => [
            'created' => 'Se creó :name',
            'added' => 'Se agregó :address a :name',
        ],
    ],
    'drawer' => [
        'reply' => 'Responder',
        'source' => 'Visible a través del buzón de :name',
        'previous' => 'Conversación anterior',
        'next' => 'Siguiente conversación',
        'resize' => 'Cambiar el tamaño del lector',
        'resize_value' => ':width %',
        'not_available' => 'Este correo no está disponible para usted.',
        'gate' => [
            'metadata_only' => [
                'heading' => 'Puede ver quién y cuándo',
                'description' => ':name solo comparte quién escribió este correo y cuándo.',
            ],
            'subject' => [
                'heading' => 'Puede ver el asunto',
                'description' => ':name solo comparte el asunto de este correo.',
            ],
            'request' => 'Solicitar acceso',
            'requested' => 'Solicitado',
        ],
        'links' => [
            'add' => 'Vincular registro',
            'menu' => 'Opciones de :name',
            'open' => 'Abrir registro',
            'unlink' => 'Desvincular',
            'unlink_named' => 'Desvincular :name',
            'more' => '{1}+1 registro vinculado más|[2,*]+:count registros vinculados más',
            'not_reached' => 'Solo quienes tienen esta conversación, o recibieron acceso completo a ella, pueden cambiar sus registros.',
            'this_record' => 'este registro',
            'types' => [
                'company' => 'Empresa',
                'people' => 'Persona',
                'opportunity' => 'Oportunidad',
            ],
            'picker' => [
                'heading' => 'Vincular esta conversación a un registro',
                'description' => 'Sus compañeros verán esta conversación en el registro con su nivel de uso compartido.',
                'type' => 'Tipo',
                'record' => 'Registro',
                'search' => 'Escriba un nombre para buscar',
                'submit' => 'Vincular',
            ],
            'confirm' => [
                'heading' => '¿Quitar esta conversación de :name?',
                'description' => 'Permanece en su correo y no se volverá a vincular automáticamente con :name.',
                'submit' => 'Desvincular',
            ],
            'notifications' => [
                'linked' => 'Vinculada a :name',
                'unlinked' => 'Quitada de :name',
                'unlinked_teammate_keeps' => 'Se quitaron sus copias. La copia de un compañero la mantiene en :name.',
                'nothing_restored' => 'No hay nada que volver a poner en :name. Puede que haya cambiado desde entonces.',
                'undo' => 'Deshacer',
            ],
        ],
    ],
];
