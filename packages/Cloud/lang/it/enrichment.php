<?php

declare(strict_types=1);

return [
    'action' => 'Arricchisci',
    'find' => 'Cerca profilo LinkedIn',
    'simulation' => 'È solo una simulazione. Nessun dato esce da Relaticle. Questa ricerca conta tra le :limit ricerche di prova mensili di HQ.',
    'email' => 'Descovo tramite Treg: :email',
    'fallback' => 'Se l’email non dà risultati, HarvestAPI usa questi dati tramite Treg: :inputs',
    'review' => 'Scegli un profilo per salvare solo il suo URL LinkedIn. Questi suggerimenti sono simulati e scadono tra 10 minuti.',
    'profile' => 'Profilo LinkedIn',
    'open' => 'Apri profilo',
    'save' => 'Salva URL LinkedIn',
    'dismiss' => 'Scarta',
    'saved' => 'URL LinkedIn salvato.',
    'choose' => 'Seleziona un profilo prima di salvare.',
    'restricted' => 'Ricerca limitata. Questa persona deve avere un indirizzo email approvato separatamente e nessuna restrizione attiva.',
    'busy' => 'È già in corso una ricerca. Riprova al termine.',
    'limit' => 'HQ ha esaurito le ricerche di prova di questo mese. Il limite si azzera il primo giorno del mese alle 00:00 UTC.',
    'expired' => 'Questa verifica è scaduta o è stata chiusa. Avvia una nuova ricerca.',
    'failed' => 'La ricerca non è riuscita. Riprova.',
    'changed' => 'I dati di questa persona o la sua autorizzazione sono cambiati. Controlla la scheda prima di riprovare.',
    'empty' => 'Nessun profilo LinkedIn corrispondente.',
    'edit_conflict' => 'Qualcuno ha modificato l’URL LinkedIn. Controlla il valore attuale prima di salvare le modifiche.',
    'evidence' => [
        'email' => 'Profilo trovato tramite email.',
        'name_match' => 'Il nome corrisponde.',
        'name_missing' => 'Manca il nome completo per il confronto.',
        'name_conflict' => 'Il nome non corrisponde.',
        'company_current' => 'Il datore di lavoro attuale corrisponde.',
        'company_former' => 'Ha lavorato presso :company.',
        'company_former_unnamed' => 'Un precedente datore di lavoro corrisponde.',
        'company_none' => 'Nessun datore di lavoro corrisponde.',
    ],
];
