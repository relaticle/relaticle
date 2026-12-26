<?php

declare(strict_types=1);

return [
    'columns' => [
        'type' => 'Typ',
        'file' => 'Fil',
        'total' => 'Totalt',
        'created' => 'Skapat',
        'updated' => 'Uppdaterat',
        'skipped' => 'Överhoppat',
        'failed' => 'Misslyckades',
        'user' => 'Användare',
        'date' => 'Datum',
    ],
    'actions' => [
        'failed_rows' => 'Misslyckade rader',
        'mark_failed' => 'Markera som misslyckad',
        'mark_failed_description' => 'Den här importen slutade svara. Om du markerar den som misslyckad kan du starta en ny från samma fil.',
    ],
    'title' => 'Importhistorik',
];
