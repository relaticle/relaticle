<?php

declare(strict_types=1);

return [
    'continue_with_assistant' => 'Continua con :name',
    'unresolved_values_warning' => '{1} :count riga contiene un valore non valido o senza corrispondenza che resterà vuoto durante l\'importazione. Torna a Verifica per correggerlo.|[2,*] :count righe contengono valori non validi o senza corrispondenza che resteranno vuoti durante l\'importazione. Torna a Verifica per correggerli.',
    'unmatched' => 'Nessuna corrispondenza',
    'start_import_warning_description' => '{1} :count riga contiene ancora un valore non valido o senza corrispondenza che resterà vuoto durante l\'importazione. Vuoi continuare?|[2,*] :count righe contengono ancora valori non validi o senza corrispondenza che resteranno vuoti durante l\'importazione. Vuoi continuare?',
    'no_match_field_warning' => 'Nessuna colonna di corrispondenza univoca è mappata. Ogni riga creerà un nuovo record, quindi reimportare lo stesso file creerà duplicati.',
    'timestamp_timezone' => 'I timestamp senza fuso orario usano :timezone',
    'failed' => 'Importazione non riuscita',
    'failed_description' => 'Questa importazione si è fermata prima della fine. Le righe contate qui sono salvate.',
];
