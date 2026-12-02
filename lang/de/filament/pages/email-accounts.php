<?php

declare(strict_types=1);

return [
    'title' => 'E-Mail- und Kalender-Postfächer',
    'navigation_label' => 'Postfächer',
    'subheading' => 'Verwalten und synchronisieren Sie Ihre E-Mail- und Kalender-Postfächer, um den Überblick zu behalten.',
    'actions' => [
        'connect_gmail' => 'Mit Google verbinden',
        'connect_azure' => 'Mit Microsoft verbinden',
        'manage' => 'Verwalten',
        'reconnect' => 'Neu verbinden',
        'set_default' => 'Als Standard festlegen',
        'retry_sync' => 'Synchronisierung wiederholen',
        'disconnect' => 'Postfach trennen',
        'sync_calendar' => [
            'enable_label' => 'Kalender synchronisieren',
            'disable_label' => 'Kalendersynchronisierung deaktivieren',
            'enable_heading' => 'Kalendersynchronisierung aktivieren',
            'disable_heading' => 'Kalendersynchronisierung deaktivieren',
            'disable_description' => 'Dadurch werden Kalendertermine für dieses Postfach nicht mehr synchronisiert.',
            'enable_description' => 'Sie werden zu :provider weitergeleitet, um den Kalenderzugriff zu erteilen.',
            'fallback_provider' => 'dem Anbieter',
        ],
        'sync_calendar_now' => 'Jetzt synchronisieren',
        'reimport_history' => [
            'label' => 'Verlauf erneut importieren',
            'heading' => 'Postfachverlauf erneut importieren?',
            'description' => 'Bereits synchronisierte E-Mails und Meetings bleiben in Relaticle. Wir legen fehlende Personen und Unternehmen gemäß der Einstellung Ihres Arbeitsbereichs zur Erstellung von Einträgen an und importieren alle noch nicht gespeicherten Nachrichten. Bei einem großen Postfach kann das dauern.',
        ],
        'retry_failed_import' => [
            'label' => 'Erneut versuchen',
        ],
    ],
    'settings' => [
        'sync_inbox' => [
            'label' => 'Posteingang synchronisieren',
            'helper_text' => 'Empfangene E-Mails in Relaticle übernehmen.',
        ],
        'sync_sent' => [
            'label' => 'Gesendete synchronisieren',
            'helper_text' => 'E-Mails, die Sie aus diesem Postfach senden, in Relaticle übernehmen.',
        ],
        'hourly_send_limit' => [
            'label' => 'Sendelimit pro Stunde',
            'placeholder' => 'Standard: :default',
            'helper_text' => 'Leer lassen, um den Standard des Arbeitsbereichs zu verwenden.',
        ],
        'daily_send_limit' => [
            'label' => 'Sendelimit pro Tag',
            'placeholder' => 'Standard: :default',
            'helper_text' => 'Leer lassen, um den Standard des Arbeitsbereichs zu verwenden.',
        ],
        'modal_heading' => 'Postfacheinstellungen',
        'submit_label' => 'Speichern',
    ],
    'notifications' => [
        'connected' => [
            'title' => 'Postfach verbunden.',
            'body' => 'E-Mails und Meetings erscheinen, während der Import läuft.',
        ],
        'cancelled' => [
            'title' => 'Es wurde nichts verbunden. Sie können jederzeit ein Postfach verbinden.',
        ],
        'limit_reached' => [
            'title' => '{1}Postfachlimit erreicht. Dieser Arbeitsbereich kann 1 Postfach verbinden. Upgraden Sie, um mehr zu verbinden.|[2,*]Postfachlimit erreicht. Dieser Arbeitsbereich kann :count Postfächer verbinden. Upgraden Sie, um mehr zu verbinden.',
            'trial' => 'Postfachlimit der kostenlosen Testphase erreicht. Upgraden Sie jetzt, um mehr Postfächer zu synchronisieren.',
            'upgrade' => 'Upgraden',
        ],
        'calendar_sync_queued' => [
            'title' => 'Kalendersynchronisierung gestartet.',
            'body' => 'Ihre Meetings werden auf dieser Seite aktualisiert, sobald die Synchronisierung abgeschlossen ist.',
        ],
        'disconnected' => [
            'title' => 'Postfach getrennt.',
            'body' => 'Das Postfach und seine Signaturen wurden entfernt.',
        ],
        'default_set' => [
            'title' => 'Standardpostfach aktualisiert.',
            'body' => ':email ist jetzt Ihr Standardpostfach zum Senden.',
        ],
        'reimport_queued' => [
            'title' => 'Verlaufsimport eingeplant.',
            'body' => 'Personen und Unternehmen erscheinen, während der Import läuft. Sie können Relaticle weiter nutzen.',
        ],
        'sync_retry_queued' => [
            'title' => 'Neuer Synchronisierungsversuch eingeplant.',
            'body' => 'Wir rufen ab, was nicht gespeichert werden konnte. Diese Seite wird aktualisiert, sobald der Vorgang abgeschlossen ist.',
        ],
        'retry_failed_import_queued' => [
            'title' => 'Neuer Versuch eingeplant.',
            'body' => 'Wir versuchen erneut, Nachrichten zu importieren, die nicht importiert werden konnten. Diese Seite wird aktualisiert, sobald der Vorgang abgeschlossen ist.',
        ],
        'retry_failed_import_unavailable' => [
            'title' => 'Neuer Versuch nicht möglich',
            'body' => 'Für diesen Import gibt es keine fehlgeschlagenen Importe, die erneut versucht werden könnten.',
        ],
    ],
    'default_badge' => 'Standard',
    'synced_at' => 'Synchronisiert :time',
    'in_sync' => 'Synchron',
    'sync_error' => [
        'badge' => 'Sync-Problem',
        'heading' => 'Einige Elemente konnten nicht synchronisiert werden',
        'reasons' => [
            'google_mail_disabled' => 'Gmail ist für dieses Google-Workspace-Konto nicht aktiviert. Bitten Sie Ihren Google-Administrator, es zu aktivieren, und verbinden Sie das Postfach dann neu.',
            'microsoft_mailbox_not_enabled' => 'Dieses Microsoft-Konto hat kein Postfach, das Relaticle lesen kann. Verbinden Sie stattdessen das Konto, das Ihr Outlook-Postfach enthält.',
        ],
    ],
    'importing' => 'Synchronisierung läuft',
    'importing_percent' => ':percent%',
    'importing_count' => '{1}:count E-Mail|[2,*]:count E-Mails',
    'statuses' => [
        'active' => 'Aktiv',
        'error' => 'Sync-Problem',
        'disconnected' => 'Getrennt',
        'reauth_required' => 'Neu verbinden erforderlich',
    ],
    'history_import' => [
        'processed' => ':processed von :total verarbeitet',
        'successful_jobs' => ':count erfolgreich importiert',
    ],
    'history_import_failure' => [
        'max_attempts' => 'Diese Nachricht konnte nach mehreren Versuchen nicht gespeichert werden. Nutzen Sie oben „Erneut versuchen“. Schlägt es weiter fehl, warten Sie einige Minuten und versuchen Sie es erneut.',
    ],
    'capabilities' => [
        'email' => 'E-Mail',
        'calendar' => 'Kalender',
    ],
    'not_connected' => [
        'inbox' => [
            'heading' => 'E-Mails in Relaticle senden',
            'description' => 'Verbinden Sie Ihr Postfach, um E-Mails zu lesen und zu beantworten, ohne Relaticle zu verlassen. Dazu kommen Massenversand, Vorlagen und Anhänge.',
        ],
        'meetings' => [
            'heading' => 'Ihre Meetings in Relaticle sehen',
            'description' => 'Verbinden Sie Ihr Postfach, um Meetings neben Ihren CRM-Einträgen zu verfolgen.',
        ],
    ],
    'undo_send' => [
        'heading' => 'Senden',
        'label' => 'Senden rückgängig machen',
        'seconds' => ':seconds Sekunden',
        'help' => 'Nach dem Senden haben Sie so lange Zeit, die E-Mail zurückzuholen. Das gilt für jedes Postfach, das Sie verbinden.',
    ],
    'health' => [
        'labels' => [
            'healthy' => 'In Ordnung',
            'stale' => 'Synchronisiert nicht',
            'reauth_required' => 'Neu verbinden erforderlich',
            'error' => 'Synchronisierungsproblem',
            'paused_billing' => 'Pausiert',
        ],
        'banner' => [
            'stale' => ':mailbox synchronisiert nicht mehr. Letzte Synchronisierung: :ago. Verbinden Sie es neu, um neue E-Mails zu empfangen.',
            'stale_never' => ':mailbox synchronisiert nicht mehr. Verbinden Sie es neu, um neue E-Mails zu empfangen.',
            'reauth_required' => 'Relaticle hat den Zugriff auf :mailbox verloren. Verbinden Sie es neu, damit die Synchronisierung weiterläuft.',
            'error' => 'Die E-Mail-Synchronisierung für :mailbox schlägt immer wieder fehl. Verbinden Sie es neu, um neue E-Mails zu empfangen.',
            'paused_billing' => 'Die E-Mail-Synchronisierung für :mailbox ist pausiert, bis die Abrechnung wieder aufgenommen wird.',
            'billing_action' => 'Abrechnung ansehen',
        ],
    ],
    'connect_card' => [
        'no_provider' => [
            'line' => 'E-Mail ist auf diesem Server nicht eingerichtet.',
            'heading' => 'E-Mail ist auf diesem Server nicht eingerichtet',
            'description' => 'Bitten Sie Ihre Administration, eine Google- oder Microsoft-App hinzuzufügen. Die Anleitung zum Selbsthosten zeigt, wie das geht.',
            'guide' => 'Anleitung zum Selbsthosten öffnen',
        ],
        'not_connected' => [
            'line' => 'Verbinden Sie Ihr Postfach, um Ihre E-Mails hier zu sehen.',
            'heading' => 'Verbinden Sie Ihr Postfach',
            'description' => 'Relaticle ordnet Ihre E-Mails dem richtigen Unternehmen, der richtigen Person und der richtigen Verkaufschance zu. Sie wählen, was Mitglieder sehen.',
        ],
        'sharing_unanswered' => [
            'line' => 'Bis Sie wählen, sehen Mitglieder bei Ihren E-Mails nur, wer und wann.',
            'heading' => 'Wählen Sie, was Mitglieder sehen',
            'description' => 'Ihr Postfach ist verbunden. Bis Sie wählen, sehen Mitglieder höchstens, wer und wann.',
            'choose' => 'Jetzt wählen',
        ],
        'connected' => [
            'heading' => 'Ihr Postfach ist verbunden',
            'description' => 'Mitglieder sehen Ihre E-Mails in der Stufe, die Sie gewählt haben.',
        ],
    ],
    'sharing_step' => [
        'title' => 'Wählen Sie, was Mitglieder sehen',
        'description' => 'Nur Sie können Ihre E-Mails lesen. Wählen Sie, wie :mailbox für andere Mitglieder Ihres Arbeitsbereichs erscheint.',
        'importing' => 'Ihr Postfach wird synchronisiert.',
        'save' => 'Speichern und fortfahren',
        'more_options' => 'Weitere Freigabeoptionen',
        'preview' => [
            'heading' => 'So sieht ein Mitglied Ihre E-Mails',
            'empty' => 'Noch ist nichts mit einem Eintrag verknüpft. Mitglieder sehen nur verknüpfte E-Mails.',
            'subject_hidden' => 'Betreff ausgeblendet',
        ],
    ],
];
