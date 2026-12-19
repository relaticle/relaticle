<?php

declare(strict_types=1);

return [
    'edit_conflict' => 'Alguien ha cambiado este campo. Revisa el valor actual antes de guardar los cambios.',
    'autofill' => [
        'label' => 'Rellenar automáticamente',
        'off' => 'Desactivado',
        'ai' => 'Con IA',
        'mode_required' => 'Elige cómo se rellena este atributo.',
        'prompt_required' => 'Escribe lo que la IA debe rellenar.',
        'prompt' => 'Instrucción',
        'template' => 'Empezar con una plantilla',
        'templates' => [
            'summarize' => ['label' => 'Resumir este registro', 'prompt' => 'Resume este registro en dos frases.'],
            'describe' => ['label' => 'Describir esta empresa', 'prompt' => 'Describe en una frase a qué se dedica esta empresa.'],
            'news' => ['label' => 'Noticias recientes', 'prompt' => 'Busca las noticias más recientes sobre este registro y resúmelas en dos frases.'],
        ],
        'web' => 'Buscar en la web',
        'web_help' => 'Hasta 3 búsquedas y 3 páginas leídas por registro. Tu espacio de trabajo debe permitir la búsqueda web.',
        'run' => 'Rellenar con IA',
        'run_column' => 'Rellenar una columna con IA',
        'attribute' => 'Atributo',
        'confirm' => 'Rellenar',
        'cost' => '{1} Rellena 1 valor por hasta :credits créditos de IA.|[2,*] Rellena :count valores por hasta :credits créditos de IA.',
        'free' => '{1} Rellena 1 valor.|[2,*] Rellena :count valores.',
        'nothing' => 'Todos los valores ya están rellenos.',
        'queued' => 'La IA está rellenando los valores. Cada uno aparece cuando está listo.',
        'credits' => 'Tu espacio de trabajo no tiene créditos de IA.',
        'partial' => 'La IA está rellenando :queued de :count valores. Tu espacio de trabajo no tiene créditos de IA para el resto.',
        'confidence' => ':percent % de confianza',
        'never' => 'Aún no rellenado por la IA',
        'sources' => 'Fuentes',
    ],
    'badge' => 'Enriquecido',
    'marker' => [
        'enriched' => 'Este es un atributo enriquecido. Relaticle lo completa con datos de GetLeads, Descovo, Crawl4AI y HarvestAPI.',
        'ai_autofill' => 'Autocompletado con IA',
    ],
    'attributes' => [
        'location' => 'Ubicación',
        'description' => 'Descripción',
        'industry' => 'Sector',
        'employee_range' => 'Rango de empleados',
        'founded_year' => 'Año de fundación',
        'revenue_range' => 'Rango de ingresos',
    ],
];
