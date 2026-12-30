<?php

declare(strict_types=1);

return [
    'title' => 'Konfigurera din arbetsyta',
    'opens_in_new_tab' => '(öppnas i en ny flik)',
    'assistant_prompt' => 'Flytta in mina nuvarande kunder i Relaticle: lägg till varje företag och personerna jag arbetar med där, samt en affärsmöjlighet för varje affär som fortfarande är öppen.',
    'buttons' => [
        'add_client' => [
            'label' => 'Lägg till en kund',
            'prompt' => 'Jag vill lägga till ett företag jag arbetar med och personerna där. Fråga mig om uppgifterna.',
        ],
        'show_synced' => [
            'label' => 'Visa mina synkroniserade företag',
            'prompt' => 'Visa företagen som synkroniserades från min brevlåda.',
        ],
        'add_outside_email' => [
            'label' => 'Lägg till någon som inte finns i min e-post',
            'prompt' => 'Jag vill lägga till en person eller ett företag som inte finns i min e-post. Fråga mig om uppgifterna.',
        ],
        'upload_file' => [
            'label' => 'Ladda upp min fil',
        ],
        'connect_assistant' => [
            'label' => 'Anslut Claude eller ChatGPT',
            'prompt' => 'Hur ansluter jag Claude eller ChatGPT till den här arbetsytan?',
        ],
        'pick_first' => [
            'label' => 'Välj vem jag ska börja med',
            'prompt' => 'Visa företagen som precis kom in så att jag kan välja vem jag ska arbeta med först.',
        ],
        'later' => [
            'label' => 'Senare',
            'prompt' => 'Jag väljer vem jag ska arbeta med först senare.',
        ],
    ],
];
