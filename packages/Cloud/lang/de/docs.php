<?php

declare(strict_types=1);

return [
    'copy_code' => 'Code in die Zwischenablage kopieren',
    'agent_index' => 'Für KI-Agenten sind alle Seiten dieser Dokumentation als Markdown unter :url aufgeführt.',
    'stale_translation' => 'Diese Seite wurde nach der Übersetzung geändert. Sie lesen daher die englische Fassung.',
    'menu' => [
        'open_in_chatgpt' => 'In ChatGPT öffnen',
        'open_in_claude' => 'In Claude öffnen',
        'prompt' => 'Lesen Sie :url und beantworten Sie meine Fragen dazu.',
    ],
    'feedback' => [
        'question' => 'War diese Seite hilfreich?',
        'yes' => 'Ja',
        'no' => 'Nein',
        'comment_label' => 'Was hat gefehlt oder war falsch?',
        'comment_hint' => 'Optional, bis zu 500 Zeichen.',
        'send' => 'Senden',
        'thanks' => 'Vielen Dank für Ihr Feedback.',
        'failed' => 'Ihre Antwort wurde nicht gesendet. Bitte versuchen Sie es erneut.',
        'reload' => 'Ihre Sitzung ist abgelaufen. Laden Sie die Seite neu und versuchen Sie es erneut.',
    ],
    'hub' => [
        'questions_heading' => 'Häufige Fragen',
        'questions' => [
            'help' => [
                'custom_attribute' => ['question' => 'Wie füge ich ein benutzerdefiniertes Attribut hinzu?', 'search' => 'Attribut hinzufügen'],
                'roles' => ['question' => 'Was darf jede Rolle?', 'search' => 'Rollen'],
                'restore' => ['question' => 'Kann ich einen gelöschten Eintrag wiederherstellen?', 'search' => 'wiederherstellen'],
                'approval' => ['question' => 'Ändert der KI-Assistent Einträge ohne Rückfrage?', 'search' => 'Änderungen genehmigen'],
            ],
            'docs' => [
                'docker' => ['question' => 'Wie hoste ich Relaticle selbst mit Docker?', 'search' => 'Self-Hosting Docker'],
                'upgrade' => ['question' => 'Wie aktualisiere ich eine selbst gehostete Installation?', 'search' => 'Self-Hosting aktualisieren'],
                'authentication' => ['question' => 'Wie authentifiziere ich Anfragen an die REST-API?', 'search' => 'API Authentifizierung'],
                'rate_limits' => ['question' => 'Welche Ratenlimits gelten für die REST-API?', 'search' => 'Ratenlimits der API'],
            ],
        ],
        'start_here' => 'Hier beginnen',
        'start_here_intro' => 'Vom leeren Arbeitsbereich zur laufenden Pipeline.',
        'connect_agent' => 'KI-Agenten verbinden',
        'connect_agent_intro' => 'Lesen und ändern Sie Ihr CRM mit dem Assistenten, den Sie bereits nutzen.',
        'browse' => 'Alle Themen',
        'building' => 'Entwickeln Sie auf Relaticle?',
    ],
    'tabs' => [
        'help' => 'Hilfe',
        'developers' => 'Entwickler',
        'api' => 'API',
    ],
    'facts' => [
        'plan' => 'Tarif',
        'workspace_requests' => 'Anfragen pro Minute und Arbeitsbereich',
        'token_reads' => 'Lesezugriffe pro Minute und Token',
        'token_writes' => 'Schreibzugriffe pro Minute und Token',
        'billed_monthly' => 'Monatliche Abrechnung',
        'billed_yearly' => 'Jährliche Abrechnung',
        'credits' => 'KI-Credits pro Monat',
        'mailboxes' => 'Verbundene Postfächer',
        'throughput' => 'Durchsatz von REST-API und MCP-Server',
        'messages' => 'Nachrichten pro Minute',
        'a_month' => ':price pro Monat',
        'a_year' => ':price pro Jahr (:per_month pro Monat)',
        'from_a_year' => 'Ab :price pro Jahr',
        'yearly_only' => 'Nur jährlich',
        'unlimited' => 'Unbegrenzt',
        'standard_throughput' => 'Standard',
        'multiplied_throughput' => ':multiplierx Standard',
        'trial' => ':plan Testphase',
    ],
];
