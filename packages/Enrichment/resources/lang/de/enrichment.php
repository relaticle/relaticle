<?php

declare(strict_types=1);

return [
    'edit_conflict' => 'Jemand hat dieses Feld geändert. Prüfe den aktuellen Wert, bevor du deine Änderungen speicherst.',
    'autofill' => [
        'label' => 'Automatisch ausfüllen',
        'off' => 'Aus',
        'ai' => 'Mit KI',
        'mode_required' => 'Wähle, wie dieses Attribut gefüllt wird.',
        'prompt_required' => 'Schreibe, was die KI ausfüllen soll.',
        'prompt' => 'Anweisung',
        'template' => 'Mit einer Vorlage beginnen',
        'templates' => [
            'summarize' => ['label' => 'Diesen Datensatz zusammenfassen', 'prompt' => 'Fasse diesen Datensatz in zwei Sätzen zusammen.'],
            'describe' => ['label' => 'Dieses Unternehmen beschreiben', 'prompt' => 'Beschreibe in einem Satz, was dieses Unternehmen tut.'],
            'news' => ['label' => 'Aktuelle Nachrichten', 'prompt' => 'Finde die neuesten Nachrichten zu diesem Datensatz und fasse sie in zwei Sätzen zusammen.'],
        ],
        'web' => 'Im Web suchen',
        'web_help' => 'Bis zu 3 Suchen und 3 gelesene Seiten pro Datensatz. Dein Workspace muss die Websuche erlauben.',
        'run' => 'Mit KI ausfüllen',
        'run_column' => 'Eine Spalte mit KI ausfüllen',
        'attribute' => 'Attribut',
        'confirm' => 'Ausfüllen',
        'cost' => '{1} Füllt 1 Wert für bis zu :credits KI-Credits.|[2,*] Füllt :count Werte für bis zu :credits KI-Credits.',
        'free' => '{1} Füllt 1 Wert.|[2,*] Füllt :count Werte.',
        'nothing' => 'Alle Werte sind bereits ausgefüllt.',
        'queued' => 'Die KI füllt die Werte aus. Jeder erscheint, sobald er fertig ist.',
        'credits' => 'Dein Workspace hat keine KI-Credits mehr.',
        'partial' => 'Die KI füllt :queued von :count Werten. Für den Rest hat dein Workspace keine KI-Credits mehr.',
        'confidence' => ':percent % sicher',
        'never' => 'Noch nicht von der KI ausgefüllt',
        'sources' => 'Quellen',
    ],
    'badge' => 'Angereichert',
    'marker' => [
        'enriched' => 'Dies ist ein angereichertes Attribut. Relaticle füllt es mit Daten von GetLeads, Descovo, Crawl4AI und HarvestAPI.',
        'ai_autofill' => 'KI-Autofill',
    ],
    'attributes' => [
        'location' => 'Standort',
        'description' => 'Beschreibung',
        'industry' => 'Branche',
        'employee_range' => 'Mitarbeiterspanne',
        'founded_year' => 'Gründungsjahr',
        'revenue_range' => 'Umsatzspanne',
    ],
];
