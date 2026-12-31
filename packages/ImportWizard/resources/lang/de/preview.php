<?php

declare(strict_types=1);

return [
    'continue_with_assistant' => 'Weiter mit :name',
    'unresolved_values_warning' => '{1} :count Zeile enthält einen ungültigen oder nicht zugeordneten Wert, der beim Import leer bleibt. Gehen Sie zurück zu Prüfen, um ihn zu korrigieren.|[2,*] :count Zeilen enthalten ungültige oder nicht zugeordnete Werte, die beim Import leer bleiben. Gehen Sie zurück zu Prüfen, um sie zu korrigieren.',
    'unmatched' => 'Kein Treffer',
    'start_import_warning_description' => '{1} :count Zeile enthält noch einen ungültigen oder nicht zugeordneten Wert, der beim Import leer bleibt. Möchten Sie fortfahren?|[2,*] :count Zeilen enthalten noch ungültige oder nicht zugeordnete Werte, die beim Import leer bleiben. Möchten Sie fortfahren?',
    'no_match_field_warning' => 'Keine eindeutige Zuordnungsspalte zugeordnet. Jede Zeile erstellt einen neuen Datensatz, sodass ein erneuter Import derselben Datei Duplikate erzeugt.',
    'timestamp_timezone' => 'Zeitstempel ohne Zeitzone verwenden :timezone',
    'failed' => 'Import fehlgeschlagen',
    'failed_description' => 'Dieser Import wurde vor dem Ende abgebrochen. Die hier gezählten Zeilen sind gespeichert.',
];
