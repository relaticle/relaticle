<?php

declare(strict_types=1);

return [
    'action' => 'Enriquecer',
    'find' => 'Buscar perfil de LinkedIn',
    'simulation' => 'Solo es una simulación. Ningún dato sale de Relaticle. Esta búsqueda consume una de las :limit búsquedas de prueba mensuales de HQ.',
    'email' => 'Descovo a través de Treg: :email',
    'fallback' => 'Si el correo no da resultados, HarvestAPI utiliza estos datos a través de Treg: :inputs',
    'review' => 'Elige un perfil para guardar solo su URL de LinkedIn. Estas sugerencias son simuladas y caducan en 10 minutos.',
    'profile' => 'Perfil de LinkedIn',
    'open' => 'Abrir perfil',
    'save' => 'Guardar URL de LinkedIn',
    'dismiss' => 'Descartar',
    'saved' => 'URL de LinkedIn guardada.',
    'choose' => 'Elige un perfil antes de guardar.',
    'restricted' => 'Búsqueda restringida. Esta persona necesita un correo aprobado por separado y no debe tener restricciones activas.',
    'busy' => 'Ya hay una búsqueda en curso. Vuelve a intentarlo cuando termine.',
    'limit' => 'HQ ha agotado las búsquedas de prueba de este mes. El cupo se restablece el primer día del mes a las 00:00 UTC.',
    'expired' => 'Esta revisión ha caducado o se ha cerrado. Inicia una nueva búsqueda.',
    'failed' => 'La búsqueda ha fallado. Vuelve a intentarlo.',
    'changed' => 'Los datos de esta persona o su autorización han cambiado. Revisa el registro antes de volver a intentarlo.',
    'empty' => 'No se encontró ningún perfil de LinkedIn que coincida.',
    'edit_conflict' => 'Alguien ha cambiado la URL de LinkedIn. Revisa el valor actual antes de guardar los cambios.',
    'evidence' => [
        'email' => 'Encontrado por correo electrónico.',
        'name_match' => 'El nombre coincide.',
        'name_missing' => 'Falta el nombre completo para comparar.',
        'name_conflict' => 'El nombre no coincide.',
        'company_current' => 'La empresa actual coincide.',
        'company_former' => 'Trabajó en :company.',
        'company_former_unnamed' => 'Una empresa anterior coincide.',
        'company_none' => 'Ninguna empresa coincide.',
    ],
];
