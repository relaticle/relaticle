<?php

declare(strict_types=1);

return [
    'title' => 'Firme',
    'heading' => 'Firme email',
    'default_badge' => 'Predefinita',
    'empty' => 'Ancora nessuna firma. Seleziona :action per aggiungerne una.',
    'actions' => [
        'create' => 'Nuova firma',
        'edit' => 'Modifica',
        'delete' => 'Elimina',
    ],
    'fields' => [
        'connected_account' => 'Account email',
        'name' => 'Nome della firma',
        'content' => 'Contenuto della firma',
        'is_default' => 'Imposta come predefinita per questo account',
    ],
    'notifications' => [
        'created' => 'Firma creata.',
        'updated' => 'Firma aggiornata.',
        'deleted' => 'Firma eliminata.',
    ],
];
