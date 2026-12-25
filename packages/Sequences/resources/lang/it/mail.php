<?php

declare(strict_types=1);

return [
    'new_unnamed' => 'Nuova conversazione. Dopo un giorno Outlook non aveva ancora collegato l’email precedente.',
    'new_unavailable' => 'Nuova conversazione. L’email precedente non è in questa casella.',
    'unsubscribe' => [
        'default' => 'Annulla l’iscrizione a queste email',
        'short' => 'Annulla l’iscrizione',
        'polite' => 'Se preferisce non ricevere altre mie email, può annullare l’iscrizione qui',
        'person' => 'Non è la persona giusta? Annulla l’iscrizione',
    ],
    'address' => [
        'title' => 'Sequenze',
        'description' => 'Come termina ogni email di una sequenza.',
        'label' => 'Indirizzo postale',
        'help' => 'Facoltativo. Compare sotto il link di disiscrizione di ogni email inviata da una sequenza. La legge degli Stati Uniti lo richiede nelle email commerciali. Le email già preparate non cambiano.',
    ],
    'files' => 'File',
    'too_many' => 'Un’email può contenere al massimo :files file.',
    'not_image' => 'Non aggiunto: :files. Aggiungi un’immagine JPG, PNG, GIF o WebP.',
    'upload_failed' => 'Il file non è arrivato. Controlla la connessione e riprova.',
    'files_gone' => 'Un file o un’immagine del passaggio :position non c’è più. Rimuovilo e aggiungilo di nuovo.',
    'files_too_large' => 'I file del passaggio :position sono troppo grandi per :provider. Ogni file deve essere inferiore a :max e tutti i file insieme inferiori a :total.',
    'editor' => [
        'strike' => 'Barrato',
        'link' => 'Link',
        'link_address' => 'Indirizzo del link',
        'link_apply' => 'Applica',
        'link_remove' => 'Rimuovi link',
        'link_invalid' => 'Inserisci un indirizzo web come acme.com o un indirizzo email.',
        'bullets' => 'Elenco puntato',
        'numbers' => 'Elenco numerato',
        'image' => 'Immagine',
        'file' => 'File',
        'remove_file' => 'Rimuovi :name',
        'uploading' => 'Caricamento in corso',
        'same_conversation' => 'Stessa conversazione',
        'signature' => 'Firma della casella che invia',
    ],
    'settings' => [
        'heading' => 'Email',
        'conversation' => 'Un’unica conversazione',
        'conversation_hint' => 'Ogni email risponde alla precedente, con “Re:” e il primo oggetto. Disattiva questa opzione per dare a ogni email un proprio oggetto.',
        'signature' => 'Firma',
        'signature_hint' => 'Aggiunge la firma predefinita della casella che invia l’email.',
        'unsubscribe' => 'Link per annullare l’iscrizione',
        'unsubscribe_hint' => 'Ogni email che Relaticle invia per questa sequenza termina con questo link. Sotto compare l’indirizzo postale delle impostazioni dello spazio di lavoro.',
    ],
];
