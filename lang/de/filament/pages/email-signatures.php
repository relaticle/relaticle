<?php

declare(strict_types=1);

return [
    'title' => 'Signaturen',
    'subheading' => 'Legen Sie für jedes Postfach eine Signatur an. Die Standardsignatur steht in jeder E-Mail und Antwort, die Sie aus diesem Postfach schreiben.',
    'empty_heading' => 'Keine Signaturen',
    'default_badge' => 'Standard',
    'empty' => 'Noch keine Signaturen. Wählen Sie :action, um eine hinzuzufügen.',
    'actions' => [
        'create' => 'Neue Signatur',
        'edit' => 'Bearbeiten',
        'delete' => 'Löschen',
    ],
    'fields' => [
        'connected_account' => 'Postfach',
        'name' => 'Name der Signatur',
        'content' => 'Inhalt der Signatur',
        'is_default' => 'Als Standard für dieses Postfach festlegen',
    ],
    'notifications' => [
        'created' => 'Signatur erstellt.',
        'updated' => 'Signatur aktualisiert.',
        'deleted' => 'Signatur gelöscht.',
    ],
];
