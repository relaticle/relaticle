<?php

declare(strict_types=1);

return [
    'button' => 'IA',
    'add' => 'Añadir un texto de IA',
    'instruction' => '¿Qué debe escribir la IA?',
    'instruction_placeholder' => 'Una frase sobre su último pedido',
    'length' => 'Extensión',
    'sentence' => 'Una frase',
    'paragraph' => 'Un párrafo',
    'insert' => 'Insertar',
    'update' => 'Actualizar',
    'required' => 'Indique qué debe escribir la IA.',
    'hint' => 'La IA escribe este texto para cada persona cuando llega el momento del paso, con los datos de su CRM. Una persona lo lee antes de que salga el correo.',
    'cost' => 'Cada texto usa 1 crédito de IA.',
    'needs_reader' => 'Una persona tiene que leer un texto de IA, y nadie lee un correo automático antes de que salga. Elija un borrador para revisar o un recordatorio para este paso.',
    'unwritten' => 'La IA escribe este texto cuando llega el momento del paso.',
    'wait' => 'La IA está escribiendo el texto de este paso. Estará listo en unos minutos.',
    'ai_failed' => 'La IA no pudo escribir el texto de este paso. No se envió nada, y un texto fallido no usa ningún crédito. Compruebe que el registro contiene aquello de lo que debe tratar el texto y compruebe de nuevo. Si no falta nada, es posible que el servicio de IA no responda: inténtelo más tarde.',
    'ai_credits' => 'Este espacio de trabajo no tiene créditos de IA, así que el texto de este paso no está escrito. No se envió nada. Compruebe de nuevo cuando vuelva a haber créditos.',
    'automatic' => 'El paso :position contiene un texto de IA, y nadie lee un correo automático antes de que salga. Use un borrador o un recordatorio para este paso.',
    'body_only' => 'El paso :position usa un texto de IA en el asunto o con un valor alternativo. Un texto de IA va en el mensaje y no tiene valor alternativo.',
    'invalid' => 'Un texto de IA necesita una instrucción de hasta 1.000 caracteres y una extensión, sentence o paragraph. Un correo contiene como máximo :max.',
];
