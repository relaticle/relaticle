<?php

declare(strict_types=1);

return [
    'navigation_label' => 'E-post',
    'account_filter' => [
        'label' => 'Konto',
    ],
    'tabs' => [
        'drafts' => 'Utkast',
        'outbox' => 'Utkorg',
        'templates' => 'Mallar',
    ],
    'drafts' => [
        'columns' => [
            'subject' => 'Utkast',
            'last_edited' => 'Senast redigerat',
        ],
        'actions' => [
            'open' => 'Fortsätt skriva',
            'delete' => 'Ta bort utkast',
            'delete_selected' => 'Ta bort utkast',
        ],
        'empty' => [
            'heading' => 'Inga utkast',
            'description' => 'Meddelanden du stänger innan du skickar sparas här.',
        ],
        'notifications' => [
            'deleted' => 'Utkast borttaget',
            'bulk_deleted' => '{1}1 utkast borttaget|[2,*]:count utkast borttagna',
        ],
    ],
    'outbox' => [
        'empty' => [
            'heading' => 'Ingen e-post i utkorgen',
            'description' => 'Köade och schemalagda e-postmeddelanden visas här tills de skickas.',
        ],
    ],
    'search' => [
        'placeholder' => 'Sök e-post…',
        'clear' => 'Rensa sökning',
    ],
    'subject' => [
        'none' => '(inget ämne)',
        'hidden' => '(ämne dolt)',
    ],
    'pagination' => [
        'previous' => 'Föregående',
        'next' => 'Nästa',
        'range' => ':first–:last av :total',
    ],
    'list_empty' => [
        'no_results' => 'Inga resultat för ":search"',
        'all' => 'Ingen e-post',
        'sent' => 'Ingen skickad e-post',
        'inbox' => 'Ingen mottagen e-post',
    ],
    'list_row' => [
        'via' => 'via :name',
        'via_mailboxes' => '{1}via 1 brevlåda|[2,*]via :count brevlådor',
        'access_granted_via' => 'Åtkomst beviljad via',
        'timestamp_yesterday' => 'Igår, :time',
        'request_access' => 'Begär åtkomst från :name',
        'requested_level' => 'Begärt: :level',
        'opening' => 'Öppnar…',
    ],
    'pending_access' => [
        'heading' => '{1}1 väntande åtkomstförfrågan|[2,*]:count väntande åtkomstförfrågningar',
        'unknown_user' => 'Okänd användare',
        'deny' => 'Neka',
    ],
    'compose' => [
        'label' => 'Skriv',
        'notifications' => [
            'queued' => [
                'title' => 'E-post köat',
                'body' => 'Ditt e-postmeddelande skickas.',
            ],
        ],
    ],
    'privacy_gate' => [
        'metadata_only' => [
            'heading' => 'Brödtext och ämne är begränsade',
            'description' => 'Du kan se deltagare och datum. Begär åtkomst för att visa ämne och brödtext.',
        ],
        'subject_only' => [
            'heading' => 'Brödtexten är begränsad',
            'description' => 'Du kan se ämnesraden. Hela brödtexten är dold. Begär åtkomst för att se mer.',
        ],
        'private' => [
            'heading' => 'Det här e-postmeddelandet är privat',
            'description' => 'Endast ägaren av e-postmeddelandet kan se det här innehållet.',
        ],
        'request_hint' => 'Välj :action ovan för att begära utökad åtkomst.',
        'request_pending' => 'Din åtkomstförfrågan väntar på svar.',
    ],
    'reader' => [
        'heading' => 'Visa e-post',
        'internal' => 'Internt e-postmeddelande. Bara medlemmar i arbetsytan kan se det.',
        'unknown_sender' => '(okänd avsändare)',
        'no_body' => '(ingen brödtext)',
        'attachments' => [
            'unnamed' => 'Namnlös fil',
            'processing' => 'bearbetar…',
        ],
    ],
    'back_to_list' => 'Tillbaka till listan',
    'recipients' => [
        'from' => 'Från',
        'to' => 'till',
        'to_heading' => 'Till',
        'cc' => 'kopia',
        'cc_heading' => 'Kopia',
        'more' => '{1}och 1 till|[2,*]och :count till',
        'details' => 'Avsändare och mottagare',
    ],
    'row_actions' => [
        'label' => 'E-poståtgärder',
    ],
    'mark_all_read' => [
        'label' => 'Markera alla som lästa',
    ],
    'reply_forward' => [
        'modal_headings' => [
            'reply_all' => 'Svara alla',
            'forward' => 'Vidarebefordra',
            'reply' => 'Svara',
        ],
        'notifications' => [
            'queued' => [
                'title' => 'E-post köat',
            ],
        ],
    ],
    'sharing' => [
        'label' => 'Delning',
        'modal_heading' => 'Delningsinställningar',
        'fields' => [
            'privacy_tier' => [
                'label' => 'Vem kan se det här e-postmeddelandet?',
            ],
            'shares' => [
                'label' => 'Dela med specifika kollegor',
                'description' => 'Ge namngivna personer mer åtkomst än inställningen ovan tillåter.',
                'add_action_label' => 'Lägg till kollega',
                'new_item' => 'Ny kollega',
            ],
            'shared_with' => [
                'label' => 'Kollega',
                'placeholder' => 'Välj en kollega…',
            ],
            'tier' => [
                'label' => 'Åtkomstnivå',
            ],
        ],
        'notifications' => [
            'saved' => [
                'title' => 'Delningsinställningarna sparades.',
            ],
        ],
    ],
    'request_access' => [
        'label' => 'Begär åtkomst',
        'fields' => [
            'tier_requested' => [
                'label' => 'Begärd åtkomstnivå',
            ],
        ],
        'notifications' => [
            'pending' => [
                'title' => 'Du har redan en väntande förfrågan för det här e-postmeddelandet.',
            ],
            'sent' => [
                'title' => 'Åtkomstförfrågan skickad.',
            ],
        ],
    ],
    'compose_form' => [
        'signature' => [
            'label' => 'Signatur',
        ],
    ],
];
