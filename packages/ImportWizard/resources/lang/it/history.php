<?php

declare(strict_types=1);

return [
    'columns' => [
        'type' => 'Tipo',
        'file' => 'File',
        'total' => 'Totale',
        'created' => 'Creati',
        'updated' => 'Aggiornati',
        'skipped' => 'Saltati',
        'failed' => 'Non riusciti',
        'user' => 'Utente',
        'date' => 'Data',
    ],
    'actions' => [
        'failed_rows' => 'Righe non riuscite',
        'mark_failed' => 'Segna come non riuscita',
        'mark_failed_description' => 'Questa importazione ha smesso di rispondere. Se la segni come non riuscita, puoi avviarne una nuova dallo stesso file.',
    ],
    'title' => 'Cronologia importazioni',
];
