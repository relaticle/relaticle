<?php

declare(strict_types=1);

return [
    'navigation_label' => 'Möten',
    'view' => [
        'heading' => 'Möte',
    ],
    'time' => [
        'all_day' => 'Heldag',
    ],
    'sections' => [
        'participants' => [
            'heading' => 'Deltagare',
            'empty' => 'Inga deltagare',
        ],
        'linked_records' => [
            'heading' => 'Länkade poster',
            'empty' => [
                'heading' => 'Inga länkade poster',
                'description' => 'Länka personer, företag eller affärsmöjligheter till det här mötet.',
            ],
        ],
        'description' => [
            'heading' => 'Beskrivning',
        ],
    ],
    'attendees' => [
        'host' => 'Värd',
        'guest' => 'Gäst',
        'show_more' => 'Visa fler',
        'show_less' => 'Visa färre',
    ],
    'actions' => [
        'link_records' => [
            'label' => 'Länka poster',
        ],
        'unlink_record' => [
            'label' => 'Ta bort länk till :name',
            'heading' => 'Ta bort länken mellan :name och det här mötet?',
            'submit' => 'Ta bort länk',
            'description' => 'Mötet ligger kvar i kalendern. Det visas inte längre på den här posten.',
        ],
        'join' => [
            'label' => 'Anslut',
        ],
        'rsvp' => [
            'label' => 'Svar',
            'accepted' => [
                'label' => 'Acceptera',
            ],
            'tentative' => [
                'label' => 'Kanske',
            ],
            'declined' => [
                'label' => 'Avböj',
                'heading' => 'Avböja det här mötet?',
                'description' => 'Din kalender uppdateras till avböjd. Mötet ligger kvar i kalendern för andra gäster.',
            ],
        ],
    ],
    'linked_record_types' => [
        'people' => 'Person',
        'companies' => 'Företag',
        'opportunities' => 'Affärsmöjlighet',
    ],
    'fields' => [
        'record_type' => [
            'label' => 'Typ',
        ],
        'record' => [
            'label' => 'Post',
        ],
        'organizer' => [
            'label' => 'Arrangör',
        ],
        'email_address' => [
            'label' => 'E-post',
        ],
        'html_link' => [
            'label' => 'Öppna i kalendern',
        ],
    ],

    'columns' => [
        'starts_at' => [
            'label' => 'Tid',
        ],
        'organizer_name' => [
            'label' => 'Arrangör',
        ],
        'attendees_count' => [
            'label' => 'Deltagare',
        ],
        'people_count' => [
            'label' => 'Personer',
        ],
        'companies_count' => [
            'label' => 'Företag',
        ],
        'opportunities_count' => [
            'label' => 'Affärsmöjligheter',
        ],
        'response_status' => [
            'label' => 'Mitt svar',
        ],
    ],

    'filters' => [
        'response_status' => [
            'label' => 'Mitt svar',
        ],
    ],

    'notifications' => [
        'rsvp' => [
            'accepted' => [
                'title' => 'Inbjudan accepterad. Din kalender är uppdaterad.',
            ],
            'tentative' => [
                'title' => 'Markerat som kanske. Din kalender är uppdaterad.',
            ],
            'declined' => [
                'title' => 'Inbjudan avböjd. Din kalender är uppdaterad.',
            ],
            'failed' => [
                'title' => 'Det gick inte att uppdatera ditt svar.',
                'body' => 'Återanslut brevlådan och försök igen.',
            ],
            'not_synced' => [
                'title' => 'Det gick inte att uppdatera ditt svar.',
                'body' => 'Det här mötet har inte dykt upp i din kalender ännu. Försök igen om en stund.',
            ],
        ],
    ],

    'empty_state' => [
        'heading' => 'Inga möten ännu',
        'description' => 'Möten från din synkroniserade kalender visas här.',
    ],
];
