<?php

declare(strict_types=1);

return [
    'activation' => [
        'heading' => 'Kom igång',
        'progress' => ':completed/:total steg klara',
        'dismiss' => 'Stäng',
        'collapse' => 'Fäll ihop checklista',
        'more_actions' => 'Fler åtgärder',
        'encouragement' => 'Nu kör vi!',
        'invite_members' => 'Bjud in kollegor',
        'sample_data' => 'Den här arbetsytan är förifylld med exempelposter så att du kan se dig omkring. Allt du lägger till hamnar bredvid dem.',
        'remove_sample_data' => 'Ta bort exempeldata',
        'remove_sample_data_confirm' => 'Ta bort alla exempelposter? Dina egna poster finns kvar.',
        'steps' => [
            'first_record' => [
                'label' => 'Lägg till din första person',
                'description' => 'Lägg in en riktig person i ditt CRM så följer resten med',
            ],
            'sync_email' => [
                'label' => 'Synkronisera ditt e-postkonto',
                'description' => 'Anslut ditt e-postkonto för att hämta konversationer och möten till ditt CRM',
                'syncing' => 'Synkroniserar e-post…',
                'syncing_percent' => 'Synkroniserar e-post (:percent%)',
            ],
            'import' => [
                'label' => 'Importera dina befintliga poster',
                'description' => 'Ta in en CSV-fil från ditt kalkylark eller gamla CRM',
            ],
            'invite' => [
                'label' => 'Bjud in en kollega',
                'description' => 'Delade säljpipelines slår privata',
            ],
            'ask_rela' => [
                'label' => 'Fråga Rela om din pipeline',
                'label_empty' => 'Fråga Rela hur du kommer igång',
                'description' => 'Din assistent kan läsa, skriva utkast och uppdatera poster åt dig',
                'prompt' => 'Vad finns i min pipeline just nu?',
                'prompt_empty' => 'Vad kan du göra för att hjälpa mig att konfigurera den här arbetsytan?',
            ],
        ],
    ],
    'meetings' => [
        'heading' => 'Möten',
        'empty' => [
            'title' => 'Inga möten',
            'description' => 'Välj ett annat datum för att planera framåt eller se tidigare möten.',
            'next_with_meetings' => 'Nästa dag med möten',
        ],
        'disconnected' => [
            'title' => 'Gör möten till affärsmöjligheter',
            'description' => 'Synkronisera din kalender för att få direkt möteskontext',
        ],
        'date' => [
            'today' => 'Idag,',
            'tomorrow' => 'Imorgon,',
            'yesterday' => 'Igår,',
            'other' => ':weekday,',
        ],
        'previous_day' => 'Föregående dag',
        'next_day' => 'Nästa dag',
        'pick_date' => 'Byt datum, just nu :date',
        'more_actions' => 'Fler mötesåtgärder',
        'go_to_today' => 'Hoppa till idag',
        'calendar_settings' => 'Kalenderinställningar',
        'open' => 'Öppna möte',
        'open_named' => 'Öppna :title',
        'expand_participants' => 'Visa deltagare för :title',
        'collapse_participants' => 'Dölj deltagare för :title',
        'all_day' => 'Heldag',
        'more_participants' => '+:count',
        'happening_now' => 'Nu',
        'time_range' => ':start till :end',
        'load_more' => 'Läs in fler',
        'syncing' => [
            'title' => 'Synkroniserar',
            'title_with_percent' => 'Synkroniserar (:percent%)',
            'description_initial' => 'Vi bearbetar dina e-postmeddelanden och kalenderhändelser…',
            'description_update' => 'Söker efter nya e-postmeddelanden och kalenderuppdateringar…',
            'emails_processed' => '{1}:count e-postmeddelande synkroniserat|[2,*]:count e-postmeddelanden synkroniserade',
            'meetings_processed' => '{1}:count möte synkroniserat|[2,*]:count möten synkroniserade',
            'emails_updated' => '{1}:count nytt e-postmeddelande|[2,*]:count nya e-postmeddelanden',
            'meetings_updated' => '{1}:count möte uppdaterat|[2,*]:count möten uppdaterade',
        ],
    ],
    'tasks' => [
        'heading' => 'Uppgifter',
        'view_all' => 'Visa alla',
        'create_action_label' => 'Ny uppgift',
        'complete' => 'Markera som klar',
        'empty' => [
            'title' => 'Håll koll på arbetet',
            'description' => 'Skapa uppgifter åt dig själv eller ditt team för att följa upp nästa steg',
        ],
    ],
];
