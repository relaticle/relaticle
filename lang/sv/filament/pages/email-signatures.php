<?php

declare(strict_types=1);

return [
    'title' => 'Signaturer',
    'heading' => 'E-postsignaturer',
    'default_badge' => 'Standard',
    'empty' => 'Inga signaturer ännu. Välj :action för att lägga till en.',
    'actions' => [
        'create' => 'Ny signatur',
        'edit' => 'Redigera',
        'delete' => 'Ta bort',
    ],
    'fields' => [
        'connected_account' => 'E-postkonto',
        'name' => 'Signaturnamn',
        'content' => 'Signaturinnehåll',
        'is_default' => 'Ange som standard för det här kontot',
    ],
    'notifications' => [
        'created' => 'Signatur skapad.',
        'updated' => 'Signatur uppdaterad.',
        'deleted' => 'Signatur borttagen.',
    ],
];
