<?php

declare(strict_types=1);

return [
    'logo' => [
        'description' => 'PNG, JPEG o WebP, fino a :max.',
        'upload' => 'Carica',
        'replace' => 'Sostituisci',
        'remove' => 'Rimuovi',
        'failed' => 'Caricamento non riuscito. Riprova.',
    ],
    'errors' => [
        'busy' => 'Il caricamento è in elaborazione. Riprova tra poco.',
        'too_large' => 'Il file supera :max MB.',
        'mime_not_allowed' => 'I file di tipo :mime non sono accettati. Consentiti: :allowed.',
        'extension_missing' => 'Aggiungi un\'estensione al nome del file. Consentite: :allowed.',
        'not_found' => 'Il caricamento non è stato trovato o è scaduto.',
        'rate_limited' => 'Limite di caricamenti raggiunto: 60 caricamenti all\'ora per spazio di lavoro. Riprova più tardi.',
        'invalid_base64' => 'Impossibile decodificare il contenuto base64.',
        'no_source' => 'Passa esattamente uno tra base64 con filename, oppure upload_id.',
        'invalid_retention' => 'La finestra di conservazione deve essere di almeno un\'ora.',
    ],
];
