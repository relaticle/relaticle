<?php

declare(strict_types=1);

return [
    'title' => 'Nytt e-postmeddelande',
    'title_mass_send' => 'Nytt massutskick',
    'opening' => 'Öppnar redigeraren…',
    'draft' => 'Utkast',
    'quoted' => [
        'hidden' => 'Det ursprungliga meddelandet delas inte med dig.',
    ],
    'fields' => [
        'from' => 'Från',
        'to' => 'Till',
        'cc' => 'Kopia',
        'bcc' => 'Dold kopia',
        'subject' => 'Ämne',
        'message' => 'Meddelande',
        'signature_none' => 'Ingen signatur',
        'signature_name' => 'Signaturnamn',
        'signature_content' => 'Signatur',
        'signature_default' => 'Använd som min standardsignatur',
        'template_none' => 'Inga mallar ännu',
        'subject_placeholder' => 'Lägg till ett ämne',
        'body_placeholder' => 'Skriv ditt meddelande…',
        'company_team' => 'Företagets team',
        'company_team_people' => '{1}1 person|[2,*]:count personer',
    ],
    'toolbar' => [
        'paragraph' => 'Stycke',
        'alignment' => 'Justering',
        'lists' => 'Listor',
    ],

    'mass_send' => [
        'summary' => '{0}Inga mottagare ännu|{1}Skickar till 1 mottagare|[2,*]Skickar ett separat e-postmeddelande till var och en av :count mottagare',
        'toggle' => 'Massutskick',
        'send_button' => 'Skicka e-post (:count)',
        'add_recipients' => 'Lägg till mottagare',
        'outbox_hint' => 'Leveranstiden beror på köade meddelanden i din utkorg.',
        'view_outbox' => 'Visa utkorg',
        'no_recipients' => 'Lägg till minst en mottagare innan du skickar.',
    ],
    'actions' => [
        'send' => 'Skicka e-post',
        'attach' => 'Bifoga filer',
        'signature' => 'Signatur',
        'template' => 'Använd mall',
        'create_signature' => 'Ny signatur',
        'create_template' => 'Spara som mall',
        'variable' => 'Infoga variabel',
        'remove_recipient' => 'Ta bort',
        'download_attachment' => 'Ladda ner bilaga',
        'remove_attachment' => 'Ta bort bilaga',
        'uploading' => 'Laddar upp…',
        'expand' => 'Helskärm',
        'shrink' => 'Avsluta helskärm',
        'minimize' => 'Minimera',
        'restore' => 'Återställ',
        'close' => 'Stäng',
        'discard' => 'Förkasta utkast',
        'grant_send' => [
            'label' => 'Ge behörighet',
        ],
    ],
    'grant_send' => [
        'heading' => 'Relaticle kan inte skicka från :email ännu.',
        'heading_generic' => 'Relaticle kan inte skicka från det här kontot ännu.',
        'description' => 'Ge sändbehörighet för att lösa detta.',
    ],
    'notifications' => [
        'mass_queued' => [
            'title' => 'Massutskick köat',
            'body' => '{1}Skickar till 1 mottagare.|[2,*]Skickar till :count mottagare.',
        ],
        'queued' => ['title' => 'E-post köat för utskick'],
        'outbox_full' => ['title' => 'Det gick inte att köa e-postmeddelandet'],
        'signature_created' => ['title' => 'Signatur skapad'],
        'template_created' => ['title' => 'Mall sparad'],
        'attachment_too_large' => [
            'title' => 'Vissa filer var för stora',
            'body' => 'Bifogades inte: :files. Varje fil måste vara under :max, och alla bilagor tillsammans under :total.',
        ],
        'attachment_empty' => [
            'title' => 'Vissa filer var tomma',
            'body' => 'Bifogades inte: :files. En tom fil innehåller inget att skicka.',
        ],
        'attachment_type_not_allowed' => [
            'title' => 'Vissa filer kunde inte bifogas',
            'body' => 'Bifogades inte: :files. Bifoga en PDF-, Office- eller OpenDocument-fil, CSV, text, kalenderinbjudan, bild eller ZIP-fil.',
        ],
        'attachment_too_large_for_provider' => 'Varje fil måste vara under :max, och alla bilagor tillsammans under :total efter kodning.',
        'attachment_unavailable' => [
            'title' => 'Vissa bilagor kunde inte inkluderas',
            'body' => 'Bifogades inte: :files. Ladda ner dem från det ursprungliga e-postmeddelandet och lägg till dem här om du fortfarande behöver dem.',
        ],
        'send_attachment_unavailable' => [
            'title' => 'Det gick inte att inkludera vissa bilagor',
            'body' => 'E-postmeddelandet skickades inte. Dessa filer kunde inte laddas ner: :files. Ta bort dem eller försök skicka igen.',
        ],
        'draft_account_disconnected' => [
            'title' => 'Det ursprungliga kontot är inte längre anslutet',
            'body' => 'Kontot som det här utkastet skrevs från är inte längre anslutet, så det har bytts till ditt standardkonto. Dubbelkolla avsändaren innan du skickar.',
        ],
        'draft_saved' => [
            'title' => 'Utkast sparat',
        ],
    ],
    'validation' => [
        'body_required' => 'Skriv ett meddelande innan du skickar.',
    ],
];
