<?php

declare(strict_types=1);

return [
    'new_unnamed' => 'Neue Unterhaltung. Outlook hatte die frühere E-Mail nach einem Tag noch nicht zugeordnet.',
    'new_unavailable' => 'Neue Unterhaltung. Die frühere E-Mail liegt nicht in diesem Postfach.',
    'unsubscribe' => [
        'default' => 'Diese E-Mails abbestellen',
        'short' => 'Abbestellen',
        'polite' => 'Wenn Sie nichts mehr von mir hören möchten, können Sie sich hier abmelden',
        'person' => 'Nicht die richtige Person? Hier abmelden',
    ],
    'address' => [
        'title' => 'Sequenzen',
        'description' => 'Womit jede E-Mail einer Sequenz endet.',
        'label' => 'Postanschrift',
        'help' => 'Optional. Sie steht unter dem Abmeldelink jeder E-Mail, die eine Sequenz sendet. In den USA verlangt das Gesetz sie in Werbe-E-Mails. Bereits vorbereitete E-Mails bleiben, wie sie sind.',
    ],
    'files' => 'Dateien',
    'too_many' => 'Eine E-Mail kann höchstens :files Dateien enthalten.',
    'not_image' => 'Nicht hinzugefügt: :files. Fügen Sie ein Bild als JPG, PNG, GIF oder WebP hinzu.',
    'upload_failed' => 'Die Datei ist nicht angekommen. Prüfen Sie Ihre Verbindung und versuchen Sie es erneut.',
    'files_gone' => 'Eine Datei oder ein Bild in Schritt :position fehlt. Entfernen Sie sie und fügen Sie sie erneut hinzu.',
    'files_too_large' => 'Die Dateien in Schritt :position sind zu groß für :provider. Jede Datei muss kleiner als :max sein, alle Dateien zusammen kleiner als :total.',
    'editor' => [
        'strike' => 'Durchgestrichen',
        'link' => 'Link',
        'link_address' => 'Linkadresse',
        'link_apply' => 'Übernehmen',
        'link_remove' => 'Link entfernen',
        'link_invalid' => 'Geben Sie eine Webadresse wie acme.com oder eine E-Mail-Adresse ein.',
        'bullets' => 'Aufzählung',
        'numbers' => 'Nummerierte Liste',
        'image' => 'Bild',
        'file' => 'Datei',
        'remove_file' => ':name entfernen',
        'uploading' => 'Wird hochgeladen',
        'same_conversation' => 'Gleiche Unterhaltung',
        'signature' => 'Signatur des sendenden Postfachs',
    ],
    'settings' => [
        'heading' => 'E-Mails',
        'conversation' => 'Eine Unterhaltung',
        'conversation_hint' => 'Jede E-Mail antwortet auf die vorherige, mit „Re:“ und dem ersten Betreff. Schalten Sie das aus, damit jede E-Mail einen eigenen Betreff hat.',
        'signature' => 'Signatur',
        'signature_hint' => 'Fügt die Standardsignatur des Postfachs hinzu, das die E-Mail sendet.',
        'unsubscribe' => 'Abmeldelink',
        'unsubscribe_hint' => 'Jede E-Mail, die Relaticle für diese Sequenz sendet, endet mit diesem Link. Darunter steht die Postanschrift aus den Workspace-Einstellungen.',
    ],
];
