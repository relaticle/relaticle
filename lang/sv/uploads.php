<?php

declare(strict_types=1);

return [
    'logo' => [
        'description' => 'PNG, JPEG eller WebP, upp till :max.',
        'upload' => 'Ladda upp',
        'replace' => 'Ersätt',
        'remove' => 'Ta bort',
        'failed' => 'Uppladdningen misslyckades. Försök igen.',
    ],
    'errors' => [
        'busy' => 'Uppladdningen bearbetas. Försök igen om en stund.',
        'too_large' => 'Filen är större än :max MB.',
        'mime_not_allowed' => 'Filer av typen :mime godtas inte. Tillåtna: :allowed.',
        'extension_missing' => 'Ge filnamnet en filändelse. Tillåtna: :allowed.',
        'not_found' => 'Uppladdningen hittades inte eller har gått ut.',
        'rate_limited' => 'Uppladdningsgräns nådd: 60 uppladdningar per timme och arbetsyta. Försök igen senare.',
        'invalid_base64' => 'Base64-innehållet kunde inte avkodas.',
        'no_source' => 'Skicka exakt ett av base64 med filnamn, eller upload_id.',
        'invalid_retention' => 'Lagringstiden måste vara minst en timme.',
    ],
];
