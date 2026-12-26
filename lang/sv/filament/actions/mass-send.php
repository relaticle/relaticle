<?php

declare(strict_types=1);

return [
    'label' => 'Skicka e-post',

    'notifications' => [
        'no_recipients' => [
            'title' => 'Inga giltiga mottagare',
            'body' => 'Ingen av de valda personerna har en e-postadress.',
        ],
        'skipped' => [
            'title' => 'Vissa mottagare hoppades över',
            'body' => '{1}1 vald post saknar e-postadress och lades inte till.|[2,*]:count valda poster saknar e-postadress och lades inte till.',
        ],
    ],
];
