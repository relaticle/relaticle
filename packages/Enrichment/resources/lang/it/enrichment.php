<?php

declare(strict_types=1);

return [
    'edit_conflict' => 'Qualcuno ha modificato questo campo. Controlla il valore attuale prima di salvare le modifiche.',
    'autofill' => [
        'label' => 'Compila automaticamente',
        'off' => 'Disattivato',
        'ai' => 'Con IA',
        'mode_required' => 'Scegli come si compila questo attributo.',
        'prompt_required' => 'Scrivi cosa deve compilare l\'IA.',
        'prompt' => 'Istruzione',
        'template' => 'Parti da un modello',
        'templates' => [
            'summarize' => ['label' => 'Riassumi questo record', 'prompt' => 'Riassumi questo record in due frasi.'],
            'describe' => ['label' => 'Descrivi questa azienda', 'prompt' => 'Descrivi in una frase di cosa si occupa questa azienda.'],
            'news' => ['label' => 'Notizie recenti', 'prompt' => 'Trova le notizie più recenti su questo record e riassumile in due frasi.'],
        ],
        'web' => 'Cerca sul web',
        'web_help' => 'Fino a 3 ricerche e 3 pagine lette per record. Il tuo workspace deve consentire la ricerca web.',
        'run' => 'Compila con l\'IA',
        'run_column' => 'Compila una colonna con l\'IA',
        'attribute' => 'Attributo',
        'confirm' => 'Compila',
        'cost' => '{1} Compila 1 valore per al massimo :credits crediti IA.|[2,*] Compila :count valori per al massimo :credits crediti IA.',
        'free' => '{1} Compila 1 valore.|[2,*] Compila :count valori.',
        'nothing' => 'Tutti i valori sono già compilati.',
        'queued' => 'L\'IA sta compilando i valori. Ognuno compare quando è pronto.',
        'credits' => 'Il tuo workspace ha finito i crediti IA.',
        'partial' => 'L\'IA sta compilando :queued valori su :count. Il tuo workspace ha esaurito i crediti IA per il resto.',
        'confidence' => 'Affidabilità :percent%',
        'never' => 'Non ancora compilato dall\'IA',
        'sources' => 'Fonti',
    ],
    'badge' => 'Arricchito',
    'marker' => [
        'enriched' => 'Questo è un attributo arricchito. Relaticle lo compila con dati di GetLeads, Descovo, Crawl4AI e HarvestAPI.',
        'ai_autofill' => 'Compilazione con IA',
    ],
    'attributes' => [
        'location' => 'Località',
        'description' => 'Descrizione',
        'industry' => 'Settore',
        'employee_range' => 'Fascia di dipendenti',
        'founded_year' => 'Anno di fondazione',
        'revenue_range' => 'Fascia di fatturato',
    ],
];
