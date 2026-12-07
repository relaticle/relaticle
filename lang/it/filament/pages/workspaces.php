<?php

declare(strict_types=1);

return [
    'create_workspace' => [
        'label' => 'Crea spazio di lavoro',
        'steps' => [
            'workspace' => 'Spazio di lavoro',
            'attribution' => 'Provenienza',
        ],
        'actions' => [
            'continue' => 'Continua',
            'get_started' => 'Inizia',
            'cancel' => 'Annulla',
            'back' => 'Indietro',
        ],
        'headings' => [
            'workspace' => 'Crea il tuo spazio di lavoro',
            'attribution' => 'Come ci hai conosciuto?',
            'attribution_description' => 'Seleziona qui sotto dove hai scoperto Relaticle. Questo passaggio è facoltativo.',
            'use_case' => 'Aiutaci a personalizzare il tuo spazio di lavoro',
            'use_case_description' => 'Con Relaticle puoi costruire esattamente il CRM di cui hai bisogno, per quanto complesso sia.',
            'use_case_hint' => 'Raccontaci il tuo caso d\'uso e prepariamo un modello di pipeline adatto.',
        ],
        'form' => [
            'your_name' => [
                'label' => 'Il tuo nome',
                'placeholder' => 'Mario Rossi',
            ],
            'company_logo' => [
                'label' => 'Logo dell\'azienda',
            ],
            'workspace_name' => [
                'label' => 'Nome dell\'azienda',
                'placeholder' => 'Inserisci il nome della tua azienda',
            ],
            'workspace_handle' => [
                'label' => 'Identificativo dello spazio di lavoro',
                'placeholder' => 'mio-spazio',
                'helper_text' => 'Sono ammessi solo lettere minuscole, numeri e trattini.',
            ],
            'use_case_label' => 'Per cosa userai Relaticle?',
            'use_case_validation_attribute' => 'caso d\'uso',
            'use_case_context_label' => 'Scegli le opzioni che ti riguardano.',
            'use_case_context_validation_attribute' => 'dettagli del caso d\'uso',
            'other_use_case_label' => 'Di cosa vuoi tenere traccia?',
            'other_use_case_placeholder' => 'Candidati, donatori, acquirenti all\'ingrosso',
            'other_use_case_validation_attribute' => 'elementi da tracciare',
            'referral_detail_label' => 'Quale assistente era?',
            'referral_prompt_label' => 'Cosa gli hai chiesto?',
            'referral_prompt_placeholder' => 'Un CRM open source per un piccolo team di vendita',
            'referral_prompt_validation_attribute' => 'richiesta',
        ],
        'notifications' => [
            'workspace_created' => [
                'title' => 'Spazio di lavoro creato',
                'body' => 'Il tuo spazio di lavoro ":name" è pronto.',
            ],
            'workspace_limit_reached' => [
                'title' => 'Limite di spazi di lavoro raggiunto',
                'body' => 'Possiedi già il numero massimo di spazi di lavoro. Eliminane uno o chiedi di essere invitato in uno spazio di lavoro esistente.',
            ],
        ],
        'preview' => [
            'company_placeholder' => 'La tua azienda',
        ],
        'validation' => [
            'context_required' => 'Scegli almeno un\'opzione per il caso d\'uso selezionato.',
            'context_invalid' => 'Una delle opzioni scelte non appartiene al caso d\'uso selezionato.',
            'referral_detail_invalid' => 'L\'assistente scelto non appartiene alla fonte selezionata.',
        ],
    ],
    'setup_workspace' => [
        'title' => 'Configura il tuo spazio di lavoro',
        'email' => [
            'heading' => 'Inizia dalle persone a cui scrivi già',
            'description' => 'Collega la tua casella di posta e Relaticle costruisce il tuo CRM mentre completi la configurazione.',
            'google' => 'Continua con Google',
            'microsoft' => 'Continua con Microsoft',
            'privacy' => 'Solo tu puoi leggere le tue email. Dopo scegli cosa vede il tuo team.',
            'benefit_records' => 'Le persone e le aziende a cui scrivi, aggiunte per te',
            'benefit_timeline' => 'Email e riunioni sul record giusto',
            'benefit_send' => 'Invia da Relaticle con il tuo indirizzo',
            'skip' => 'Aggiungo io persone e aziende',
            'skip_confirm' => [
                'heading' => 'Continuare senza la tua casella di posta?',
                'description' => 'Se colleghi la tua casella di posta, questo lavoro lo fa lei al posto tuo.',
                'submit' => 'Sì, continua',
            ],
        ],
        'sharing' => [
            'heading' => 'Scegli cosa vede il tuo team',
            'syncing' => 'La tua casella di posta è in sincronizzazione.',
            'description' => 'Solo tu puoi leggere le tue email. Scegli come appaiono agli altri membri.',
            'connected' => 'Collegata',
            'footer' => 'Puoi cambiarlo in qualsiasi momento nelle impostazioni.',
        ],
        'invite' => [
            'heading' => 'Invita il tuo team',
            'description' => 'Aggiungi le persone con cui lavori. Riceveranno un\'email con un link per unirsi.',
            'emails_label' => 'Indirizzi email',
            'emails_placeholder' => 'maya@acme.com, leo@acme.com',
            'helper' => 'Puoi incollarne diversi insieme. Tutti ricevono lo stesso ruolo.',
            'invalid_emails' => 'Controlla questi indirizzi: :emails',
            'send_and_start' => 'Invia gli inviti e inizia',
            'not_sent' => [
                'title' => 'Alcuni inviti non sono stati inviati',
                'body' => 'Il tuo spazio di lavoro è pronto. Controlla Membri nelle impostazioni e invita chi manca.',
            ],
        ],
        'preview' => [
            'people' => 'Persone',
            'person' => 'Persona',
            'company' => 'Azienda',
            'from_mailbox' => 'Dalla tua casella di posta',
            'found' => '{0} Lettura della tua casella di posta|{1} :count persona trovata|[2,*] :count persone trovate',
        ],
    ],
];
