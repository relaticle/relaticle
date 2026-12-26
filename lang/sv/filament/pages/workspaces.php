<?php

declare(strict_types=1);

return [
    'create_workspace' => [
        'label' => 'Skapa arbetsyta',
        'steps' => [
            'workspace' => 'Arbetsyta',
            'attribution' => 'Hänvisning',
        ],
        'actions' => [
            'continue' => 'Fortsätt',
            'get_started' => 'Kom igång',
            'cancel' => 'Avbryt',
            'back' => 'Tillbaka',
        ],

        'headings' => [
            'workspace' => 'Skapa din arbetsyta',
            'attribution' => 'Hur hörde du talas om oss?',
            'attribution_description' => 'Välj nedan var du hittade Relaticle. Det här steget är valfritt.',
            'use_case' => 'Hjälp oss anpassa din arbetsyta',
            'use_case_description' => 'Relaticle ger dig kraften att bygga precis det CRM du behöver, oavsett hur komplext det är.',
            'use_case_hint' => 'Berätta om ditt användningsområde så sätter vi upp en pipelinemall som passar.',
        ],
        'form' => [
            'your_name' => [
                'label' => 'Ditt namn',
                'placeholder' => 'Anna Andersson',
            ],
            'company_logo' => [
                'label' => 'Företagslogotyp',
            ],
            'workspace_name' => [
                'label' => 'Företagsnamn',
                'placeholder' => 'Ange ditt företagsnamn',
            ],
            'workspace_handle' => [
                'label' => 'Arbetsytans adressnamn',
                'placeholder' => 'min-arbetsyta',
                'helper_text' => 'Endast gemener, siffror och bindestreck är tillåtna.',
            ],
            'use_case_label' => 'Vad ska du använda Relaticle till?',
            'use_case_validation_attribute' => 'användningsområde',
            'use_case_context_label' => 'Välj det som stämmer in på dig.',
            'use_case_context_validation_attribute' => 'detaljer om användningsområde',
            'other_use_case_label' => 'Vad vill du följa upp?',
            'other_use_case_placeholder' => 'Kandidater, givare, grossistkunder',
            'other_use_case_validation_attribute' => 'vad du vill följa upp',
            'referral_detail_label' => 'Vilken assistent var det?',
            'referral_prompt_label' => 'Vad frågade du den?',
            'referral_prompt_placeholder' => 'Ett CRM med öppen källkod för ett litet säljteam',
            'referral_prompt_validation_attribute' => 'vad du frågade',
        ],
        'notifications' => [
            'workspace_created' => [
                'title' => 'Arbetsyta skapad',
                'body' => 'Din arbetsyta ":name" är redo att användas.',
            ],
            'workspace_limit_reached' => [
                'title' => 'Gränsen för arbetsytor är nådd',
                'body' => 'Du äger redan maximalt antal arbetsytor. Ta bort en eller be om en inbjudan till en befintlig arbetsyta.',
            ],
        ],
        'preview' => [
            'company_placeholder' => 'Ditt företag',
        ],
        'validation' => [
            'context_required' => 'Välj minst ett alternativ för det valda användningsområdet.',
            'context_invalid' => 'Ett av de valda alternativen hör inte till det valda användningsområdet.',
            'referral_detail_invalid' => 'Den valda assistenten hör inte till den valda källan.',
        ],
    ],
    'setup_workspace' => [
        'title' => 'Konfigurera din arbetsyta',
        'email' => [
            'heading' => 'Börja med personerna du redan mejlar med',
            'description' => 'Anslut din brevlåda så bygger Relaticle upp ditt CRM medan du slutför konfigurationen.',
            'google' => 'Fortsätt med Google',
            'microsoft' => 'Fortsätt med Microsoft',
            'privacy' => 'Bara du kan läsa din e-post. Du väljer i nästa steg vad ditt team får se.',
            'benefit_records' => 'Personer och företag du mejlar läggs till åt dig',
            'benefit_timeline' => 'E-post och möten på rätt post',
            'benefit_send' => 'Skicka från Relaticle med din egen adress',
            'skip' => 'Jag lägger till personer och företag själv',
            'skip_confirm' => [
                'heading' => 'Fortsätta utan din brevlåda?',
                'description' => 'Om du ansluter din brevlåda görs det här arbetet åt dig.',
                'submit' => 'Ja, jag är säker',
            ],
        ],
        'sharing' => [
            'heading' => 'Välj vad ditt team ska se',
            'syncing' => 'Din brevlåda synkroniseras.',
            'description' => 'Bara du kan läsa din e-post. Välj hur den ska visas för andra medlemmar.',
            'connected' => 'Ansluten',
            'footer' => 'Du kan ändra detta när som helst i inställningarna.',
        ],
        'invite' => [
            'heading' => 'Bjud in ditt team',
            'description' => 'Lägg till personerna du arbetar med. De får ett mejl med en länk för att gå med.',
            'emails_label' => 'E-postadresser',
            'emails_placeholder' => 'maja@acme.se, leo@acme.se',
            'helper' => 'Klistra in flera på en gång. Alla får samma roll.',
            'invalid_emails' => 'Kontrollera dessa adresser: :emails',
            'send_and_start' => 'Skicka inbjudningar och kom igång',
            'not_sent' => [
                'title' => 'Vissa inbjudningar skickades inte',
                'body' => 'Din arbetsyta är redo. Kontrollera Medlemmar i inställningarna och bjud in dem som saknas.',
            ],
        ],
        'preview' => [
            'people' => 'Personer',
            'person' => 'Person',
            'company' => 'Företag',
            'from_mailbox' => 'Från din brevlåda',
            'found' => '{0} Läser din brevlåda|{1} :count person hittad|[2,*] :count personer hittade',
        ],
    ],
];
