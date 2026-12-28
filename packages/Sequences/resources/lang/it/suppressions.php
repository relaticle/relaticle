<?php

declare(strict_types=1);

return [
    'title' => 'Lista di esclusione',
    'hint' => 'Le sequenze non inviano da sole email a questi indirizzi. Un promemoria email diventa comunque un’attività, con un avviso.',
    'address' => 'Indirizzo email',
    'add' => 'Aggiungi indirizzo',
    'added' => 'Le sequenze non inviano più email a :address.',
    'invalid' => 'Inserisci un indirizzo email completo, come nome@azienda.com.',
    'search' => 'Cerca indirizzi',
    'empty' => 'Ancora nessun indirizzo',
    'empty_hint' => 'Qui trovi gli indirizzi che annullano l’iscrizione, quelli che rimbalzano in modo permanente e quelli che aggiungi tu.',
    'no_results' => 'Nessun indirizzo corrispondente',
    'reason_unsubscribed' => 'Iscrizione annullata dal link',
    'reason_opted_out' => 'Rinuncia registrata',
    'reason_bounced' => 'Mancata consegna permanente',
    'lift' => 'Rimuovi',
    'lift_confirm' => 'Rimuovi dalla lista',
    'lift_hint' => 'Le sequenze possono di nuovo inviare email a questo indirizzo. Nulla riparte da solo.',
    'lifted' => 'L’indirizzo non è più nella lista.',
    'lift_admin' => 'Solo un proprietario o un amministratore può rimuovere un indirizzo.',
    'lift_never' => 'Un indirizzo che ha annullato l’iscrizione dal link resta nella lista.',
    'limited' => 'Sono mostrati i :count più recenti. Cerca per trovare un indirizzo precedente.',
];
