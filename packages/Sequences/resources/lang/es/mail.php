<?php

declare(strict_types=1);

return [
    'new_unnamed' => 'Conversación nueva. Outlook no había vinculado el correo anterior después de un día.',
    'new_unavailable' => 'Conversación nueva. El correo anterior no está en este buzón.',
    'unsubscribe' => [
        'default' => 'Darse de baja de estos correos',
        'short' => 'Darse de baja',
        'polite' => 'Si prefiere no recibir más correos míos, puede darse de baja aquí',
        'person' => '¿No es la persona indicada? Darse de baja',
    ],
    'address' => [
        'title' => 'Secuencias',
        'description' => 'Con qué termina cada correo de una secuencia.',
        'label' => 'Dirección postal',
        'help' => 'Opcional. Aparece bajo el enlace de baja de cada correo que envía una secuencia. La ley de EE. UU. la exige en los correos comerciales. Los correos ya preparados no cambian.',
    ],
    'files' => 'Archivos',
    'too_many' => 'Un correo puede llevar :files archivos como máximo.',
    'not_image' => 'No se añadió: :files. Añada una imagen JPG, PNG, GIF o WebP.',
    'upload_failed' => 'El archivo no ha llegado. Compruebe su conexión e inténtelo de nuevo.',
    'files_gone' => 'Falta un archivo o una imagen del paso :position. Quítelo y añádalo de nuevo.',
    'files_too_large' => 'Los archivos del paso :position son demasiado grandes para :provider. Cada archivo debe pesar menos de :max y todos juntos menos de :total.',
    'editor' => [
        'strike' => 'Tachado',
        'link' => 'Enlace',
        'link_address' => 'Dirección del enlace',
        'link_apply' => 'Aplicar',
        'link_remove' => 'Quitar enlace',
        'link_invalid' => 'Introduzca una dirección web como acme.com o una dirección de correo.',
        'bullets' => 'Lista con viñetas',
        'numbers' => 'Lista numerada',
        'image' => 'Imagen',
        'file' => 'Archivo',
        'remove_file' => 'Quitar :name',
        'uploading' => 'Subiendo',
        'same_conversation' => 'Misma conversación',
        'signature' => 'Firma del buzón que envía',
    ],
    'settings' => [
        'heading' => 'Correos',
        'conversation' => 'Una sola conversación',
        'conversation_hint' => 'Cada correo responde al anterior, con «Re:» y el primer asunto. Desactívelo para dar a cada correo su propio asunto.',
        'signature' => 'Firma',
        'signature_hint' => 'Añade la firma predeterminada del buzón que envía el correo.',
        'unsubscribe' => 'Enlace para darse de baja',
        'unsubscribe_hint' => 'Cada correo que Relaticle envía para esta secuencia termina con este enlace. Debajo aparece la dirección postal de los ajustes del espacio de trabajo.',
    ],
];
