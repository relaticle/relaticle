<?php

declare(strict_types=1);

return [
    'copy_code' => 'Copiar código al portapapeles',
    'agent_index' => 'Para agentes de IA, todas las páginas de esta documentación están listadas en Markdown en :url.',
    'stale_translation' => 'Esta página cambió después de su traducción, por eso la está leyendo en inglés.',
    'menu' => [
        'open_in_chatgpt' => 'Abrir en ChatGPT',
        'open_in_claude' => 'Abrir en Claude',
        'prompt' => 'Lea :url y responda mis preguntas al respecto.',
    ],
    'feedback' => [
        'question' => '¿Le resultó útil esta página?',
        'yes' => 'Sí',
        'no' => 'No',
        'comment_label' => '¿Qué faltaba o qué estaba mal?',
        'comment_hint' => 'Opcional, hasta 500 caracteres.',
        'send' => 'Enviar',
        'thanks' => 'Gracias por su opinión.',
        'failed' => 'No se pudo enviar su respuesta. Inténtelo de nuevo.',
        'reload' => 'Su sesión ha caducado. Recargue la página e inténtelo de nuevo.',
    ],
    'hub' => [
        'questions_heading' => 'Preguntas frecuentes',
        'questions' => [
            'help' => [
                'custom_attribute' => ['question' => '¿Cómo agrego un atributo personalizado?', 'search' => 'agregar atributo'],
                'roles' => ['question' => '¿Qué puede hacer cada rol?', 'search' => 'roles'],
                'restore' => ['question' => '¿Puedo restaurar un registro eliminado?', 'search' => 'restaurar eliminado'],
                'approval' => ['question' => '¿El asistente de IA cambia registros sin preguntar?', 'search' => 'aprobar cambios'],
            ],
            'docs' => [
                'docker' => ['question' => '¿Cómo autoalojo Relaticle con Docker?', 'search' => 'autoalojamiento docker'],
                'upgrade' => ['question' => '¿Cómo actualizo una instalación autoalojada?', 'search' => 'actualización'],
                'authentication' => ['question' => '¿Cómo autentico las solicitudes a la API REST?', 'search' => 'api autenticación'],
                'rate_limits' => ['question' => '¿Cuáles son los límites de uso de la API REST?', 'search' => 'límites de uso de la api'],
            ],
        ],
        'start_here' => 'Empiece aquí',
        'start_here_intro' => 'De un espacio de trabajo vacío a un pipeline en marcha.',
        'connect_agent' => 'Conecte un agente de IA',
        'connect_agent_intro' => 'Consulte y actualice su CRM desde el asistente que ya usa.',
        'browse' => 'Explorar por tema',
        'building' => '¿Desarrolla sobre Relaticle?',
    ],
    'tabs' => [
        'help' => 'Ayuda',
        'developers' => 'Desarrolladores',
        'api' => 'API',
    ],
    'facts' => [
        'plan' => 'Plan',
        'workspace_requests' => 'Solicitudes por minuto por espacio de trabajo',
        'token_reads' => 'Lecturas por minuto por token',
        'token_writes' => 'Escrituras por minuto por token',
        'billed_monthly' => 'Facturación mensual',
        'billed_yearly' => 'Facturación anual',
        'credits' => 'Créditos de IA por mes',
        'mailboxes' => 'Buzones conectados',
        'throughput' => 'Rendimiento de la API REST y del MCP server',
        'messages' => 'Mensajes por minuto',
        'a_month' => ':price al mes',
        'a_year' => ':price al año (:per_month al mes)',
        'from_a_year' => 'Desde :price al año',
        'yearly_only' => 'Solo anual',
        'unlimited' => 'Ilimitado',
        'standard_throughput' => 'Estándar',
        'multiplied_throughput' => ':multiplierx el estándar',
        'trial' => 'Prueba de :plan',
    ],
];
