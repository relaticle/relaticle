<?php

declare(strict_types=1);

return [
    'notice' => [
        'subject' => 'Ora eliminiamo gli spazi di lavoro in prova sospesi dopo 60 giorni',
        'preheader' => ':workspace è al sicuro fino al :date. Scegli un piano o accedi per mantenerlo più a lungo.',
        'heading' => 'Ora eliminiamo gli spazi di lavoro in prova sospesi dopo 60 giorni',
        'body' => ':workspace è sospeso da quando è terminata la prova. Da oggi eliminiamo uno spazio di lavoro in prova sospeso dopo 60 giorni senza accessi.',
        'date' => 'I tuoi 60 giorni iniziano oggi. Se nessuno accede e nessuno sceglie un piano, elimineremo :workspace il :date.',
        'warn' => 'Ti invieremo un\'email :warning giorni e :reminder giorni prima di quella data.',
        'cta' => 'Scegli un piano',
    ],
    'warning' => [
        'subject' => ':workspace verrà eliminato il :date',
        'preheader' => 'Nessuno ha effettuato l\'accesso dal :since. Scegli un piano o accedi per mantenerlo.',
        'heading' => ':workspace verrà eliminato il :date',
        'paused' => ':workspace è sospeso e nessuno ha effettuato l\'accesso dal :since.',
        'rule' => 'Eliminiamo uno spazio di lavoro in prova sospeso dopo 60 giorni senza accessi. Il :date elimineremo :workspace e tutti i suoi record. L\'operazione non si può annullare.',
        'keep' => 'Per mantenere lo spazio di lavoro, scegli un piano prima di quella data.',
        'cta' => 'Scegli un piano',
        'sign_in' => 'Anche accedere lo mantiene per altri 60 giorni.',
    ],
    'reminder' => [
        'subject' => ':workspace verrà eliminato il :date',
        'preheader' => 'Questo è l\'ultimo promemoria. Scegli un piano o accedi per mantenerlo.',
        'heading' => ':workspace verrà eliminato il :date',
        'body' => 'Il :date elimineremo :workspace e tutti i suoi record. L\'operazione non si può annullare.',
        'keep' => 'Scegli un piano o accedi prima di quella data per mantenerlo.',
    ],
    'deleted' => [
        'subject' => ':workspace è stato eliminato',
        'preheader' => 'È rimasto sospeso per 60 giorni senza accessi.',
        'heading' => ':workspace è stato eliminato',
        'body' => ':workspace è rimasto sospeso per 60 giorni senza accessi, quindi l\'abbiamo eliminato insieme ai suoi record.',
        'restart' => 'Puoi accedere in qualsiasi momento e creare un nuovo spazio di lavoro.',
    ],
];
