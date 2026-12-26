<?php

declare(strict_types=1);

return [
    'button' => 'IA',
    'add' => 'Aggiungi un testo IA',
    'instruction' => 'Che cosa deve scrivere l’IA?',
    'instruction_placeholder' => 'Una frase sul suo ultimo ordine',
    'length' => 'Lunghezza',
    'sentence' => 'Una frase',
    'paragraph' => 'Un paragrafo',
    'insert' => 'Inserisci',
    'update' => 'Aggiorna',
    'required' => 'Indica che cosa deve scrivere l’IA.',
    'hint' => 'L’IA scrive questo testo per ogni persona quando il passaggio arriva a scadenza, in base ai dati del tuo CRM. Una persona lo legge prima dell’invio dell’email.',
    'cost' => 'Ogni testo usa 1 credito IA.',
    'needs_reader' => 'Una persona deve leggere un testo IA, e nessuno legge un’email automatica prima dell’invio. Scegli una bozza da verificare o un promemoria per questo passaggio.',
    'unwritten' => 'L’IA scrive questo testo quando il passaggio arriva a scadenza.',
    'wait' => 'L’IA sta scrivendo il testo di questo passaggio. Sarà pronto tra pochi minuti.',
    'ai_failed' => 'L’IA non è riuscita a scrivere il testo di questo passaggio. Non è stato inviato nulla, e un testo non riuscito non usa alcun credito. Controlla che il record contenga ciò di cui deve parlare il testo, poi verifica di nuovo. Se non manca nulla, forse il servizio di IA non risponde: riprova più tardi.',
    'ai_credits' => 'Questo spazio di lavoro non ha più crediti IA, quindi il testo di questo passaggio non è scritto. Non è stato inviato nulla. Verifica di nuovo quando ci sono di nuovo crediti.',
    'automatic' => 'Il passaggio :position contiene un testo IA, e nessuno legge un’email automatica prima dell’invio. Usa una bozza o un promemoria per questo passaggio.',
    'body_only' => 'Il passaggio :position usa un testo IA nell’oggetto o con un valore alternativo. Un testo IA va nel messaggio e non ha un valore alternativo.',
    'invalid' => 'Un testo IA richiede un’istruzione di massimo 1.000 caratteri e una lunghezza, sentence o paragraph. Un’email ne contiene al massimo :max.',
];
