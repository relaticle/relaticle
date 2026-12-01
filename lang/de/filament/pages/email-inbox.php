<?php

declare(strict_types=1);

return [
    'navigation_label' => 'E-Mails',
    'account_filter' => [
        'label' => 'Postfach',
    ],
    'tabs' => [
        'drafts' => 'Entwürfe',
        'outbox' => 'Postausgang',
        'templates' => 'Vorlagen',
    ],
    'drafts' => [
        'columns' => [
            'subject' => 'Entwurf',
            'last_edited' => 'Zuletzt bearbeitet',
        ],
        'actions' => [
            'open' => 'Weiterschreiben',
            'delete' => 'Entwurf löschen',
            'delete_selected' => 'Entwürfe löschen',
        ],
        'empty' => [
            'heading' => 'Keine Entwürfe',
            'description' => 'Nachrichten, die Sie vor dem Senden schließen, werden hier gespeichert.',
        ],
        'notifications' => [
            'deleted' => 'Entwurf gelöscht',
            'bulk_deleted' => '{1}1 Entwurf gelöscht|[2,*]:count Entwürfe gelöscht',
        ],
    ],
    'outbox' => [
        'empty' => [
            'heading' => 'Keine E-Mails im Postausgang',
            'description' => 'Eingeplante und terminierte E-Mails erscheinen hier, bis sie gesendet werden.',
        ],
    ],
    'search' => [
        'placeholder' => 'E-Mails suchen…',
        'clear' => 'Suche löschen',
    ],
    'subject' => [
        'none' => '(kein Betreff)',
        'hidden' => '(Betreff ausgeblendet)',
    ],
    'pagination' => [
        'previous' => 'Zurück',
        'next' => 'Weiter',
        'range' => ':first–:last von :total',
    ],
    'list_empty' => [
        'no_results' => 'Keine Ergebnisse für „:search“',
        'all' => 'Keine E-Mails',
        'sent' => 'Keine gesendeten E-Mails',
        'inbox' => 'Keine empfangenen E-Mails',
    ],
    'list_row' => [
        'via' => 'über :name',
        'via_mailboxes' => '{1}über 1 Postfach|[2,*]über :count Postfächer',
        'access_granted_via' => 'Zugriff gewährt über',
        'timestamp_yesterday' => 'Gestern, :time',
        'request_access' => 'Zugriff bei :name anfragen',
        'requested' => 'Angefragt',
        'opening' => 'Wird geöffnet…',
    ],
    'pending_access' => [
        'heading' => '{1}1 ausstehende Zugriffsanfrage|[2,*]:count ausstehende Zugriffsanfragen',
        'unknown_user' => 'Unbekannte Person',
        'approve' => 'Genehmigen',
        'deny' => 'Ablehnen',
    ],
    'compose' => [
        'label' => 'Verfassen',
        'notifications' => [
            'queued' => [
                'title' => 'E-Mail eingeplant',
                'body' => 'Ihre E-Mail wird gesendet.',
            ],
        ],
    ],
    'privacy_gate' => [
        'metadata_only' => [
            'heading' => 'Inhalt und Betreff der E-Mail sind eingeschränkt',
            'description' => 'Sie sehen Angaben zu Teilnehmern und Datum. Fragen Sie Zugriff an, um Betreff und Inhalt zu sehen.',
        ],
        'subject_only' => [
            'heading' => 'Der Inhalt der E-Mail ist eingeschränkt',
            'description' => 'Sie sehen die Betreffzeile. Der vollständige Inhalt ist ausgeblendet. Fragen Sie Zugriff an, um mehr zu sehen.',
        ],
        'private' => [
            'heading' => 'Diese E-Mail ist privat',
            'description' => 'Nur der Inhaber der E-Mail kann diesen Inhalt ansehen.',
        ],
        'request_hint' => 'Wählen Sie oben :action, um mehr Zugriff anzufragen.',
        'request_pending' => 'Ihre Zugriffsanfrage ist ausstehend.',
    ],
    'reader' => [
        'heading' => 'E-Mail ansehen',
        'internal' => 'Interne E-Mail. Nur Mitglieder des Arbeitsbereichs können sie sehen.',
        'unknown_sender' => '(unbekannter Absender)',
        'no_body' => '(kein Nachrichtentext)',
        'attachments' => [
            'unnamed' => 'Unbenannte Datei',
            'processing' => 'wird verarbeitet…',
        ],
    ],
    'back_to_list' => 'Zurück zur Liste',
    'recipients' => [
        'from' => 'Von',
        'to' => 'an',
        'to_heading' => 'An',
        'cc' => 'cc',
        'cc_heading' => 'Cc',
        'more' => '{1}und 1 weiterer|[2,*]und :count weitere',
        'details' => 'Absender und Empfänger',
    ],
    'row_actions' => [
        'label' => 'E-Mail-Aktionen',
    ],
    'mark_all_read' => [
        'label' => 'Alle als gelesen markieren',
    ],
    'reply_forward' => [
        'modal_headings' => [
            'reply_all' => 'Allen antworten',
            'forward' => 'Weiterleiten',
            'reply' => 'Antworten',
        ],
        'notifications' => [
            'queued' => [
                'title' => 'E-Mail eingeplant',
            ],
        ],
    ],
    'sharing' => [
        'label' => 'Freigabe',
        'modal_heading' => 'Freigabeeinstellungen',
        'fields' => [
            'privacy_tier' => [
                'label' => 'Wer kann diese E-Mail sehen?',
            ],
            'shares' => [
                'label' => 'Mit bestimmten Mitgliedern teilen',
                'description' => 'Geben Sie namentlich genannten Mitgliedern mehr Zugriff, als die obige Einstellung erlaubt.',
                'add_action_label' => 'Mitglied hinzufügen',
                'new_item' => 'Neues Mitglied',
            ],
            'shared_with' => [
                'label' => 'Mitglied',
                'placeholder' => 'Mitglied auswählen…',
            ],
            'tier' => [
                'label' => 'Zugriffsstufe',
            ],
        ],
        'notifications' => [
            'saved' => [
                'title' => 'Freigabeeinstellungen gespeichert.',
            ],
        ],
    ],
    'request_access' => [
        'label' => 'Zugriff anfragen',
        'fields' => [
            'tier_requested' => [
                'label' => 'Angefragte Zugriffsstufe',
            ],
        ],
        'notifications' => [
            'pending' => [
                'title' => 'Für diese E-Mail liegt bereits eine ausstehende Anfrage vor.',
            ],
            'sent' => [
                'title' => 'Zugriffsanfrage gesendet.',
            ],
        ],
    ],
    'compose_form' => [
        'signature' => [
            'label' => 'Signatur',
        ],
    ],
    'health' => [
        'nav_badge' => '!',
        'nav_tooltip' => 'Eines Ihrer Postfächer braucht Aufmerksamkeit',
    ],
    'filters' => [
        'mailbox' => 'Postfach',
        'from' => 'Von',
        'to' => 'An',
        'direction' => 'Richtung',
        'has_attachment' => 'Mit Anhang',
        'sent_at' => 'Datum',
        'record' => 'Verknüpft mit',
        'category' => 'Kategorie',
        'label' => 'Filter',
        'chip' => ':filter: :value',
        'apply' => 'Anwenden',
        'remove' => 'Filter :filter entfernen',
        'edit' => 'Filter :filter als Text bearbeiten',
        'clear_all' => 'Alle entfernen',
        'yes' => 'Ja',
        'no' => 'Nein',
        'after' => 'nach dem :date',
        'before' => 'vor dem :date',
        'on_or_before' => 'am oder vor dem :date',
        'starts_with' => 'beginnend mit :name',
        'count' => '{1}1 ausgewählt|[2,*]:count ausgewählt',
        'one_record_type' => 'Wählen Sie Einträge eines Typs: Unternehmen, Personen oder Verkaufschancen.',
        'ignored' => 'Der Filter in diesem Link wurde ignoriert. :reason',
        'fields' => [
            'mailboxes' => 'Postfächer',
            'after' => 'Am oder nach',
            'before' => 'Am oder vor',
            'records' => 'Einträge',
            'categories' => 'Kategorien',
        ],
    ],
    'categories' => [
        'scheduling' => 'Terminplanung',
        'marketing' => 'Marketing',
        'invoice' => 'Rechnung',
        'support' => 'Support',
        'sales' => 'Vertrieb',
        'personal' => 'Persönlich',
        'other' => 'Sonstiges',
    ],
    'automated_reasons' => [
        'list' => 'Mailingliste',
        'auto_submitted' => 'Automatische Antwort',
        'bulk' => 'Massen-E-Mail',
        'role_sender' => 'Von einer Funktionsadresse wie no-reply oder marketing gesendet',
        'provider_category' => 'In einer Gmail-Kategorie abgelegt',
    ],
    'views' => [
        'needs_reply' => 'Antwort nötig',
        'awaiting_reply' => 'Wartet auf Antwort',
        'all' => 'Alle',
        'unlinked' => 'Nicht verknüpft',
        'automated' => 'Automatisch',
        'done' => 'Erledigt',
        'newer' => 'Neuer',
        'older' => 'Älter',
        'no_match' => 'Keine passenden Unterhaltungen.',
        'no_match_hint' => 'Die Suche umfasst Betreffs und Inhalte, die Sie lesen dürfen, sowie alle Namen und Adressen.',
        'empty' => [
            'needs_reply' => 'Nichts wartet auf Sie.',
            'awaiting_reply' => 'Niemand schuldet Ihnen eine Antwort.',
            'all' => 'Noch keine Unterhaltungen.',
            'unlinked' => 'Jede Unterhaltung ist mit einem Eintrag verknüpft.',
            'automated' => 'Keine automatischen E-Mails.',
            'done' => 'Unterhaltungen, die Sie als erledigt markieren, erscheinen hier. Sie kehren zurück, wenn jemand erneut schreibt.',
        ],
    ],
    'conversation_row' => [
        'me' => 'Ich',
        'unread' => 'Ungelesen',
        'unlinked' => 'Nicht verknüpft',
        'more_records' => '+:count',
    ],
    'triage' => [
        'too_many' => 'Wählen Sie höchstens :max Unterhaltungen auf einmal aus.',
        'stale' => 'Die Liste hat sich geändert. Aktualisieren Sie sie und versuchen Sie es erneut.',
        'skipped' => [
            'not_available' => 'nicht verfügbar',
            'not_in_your_mailbox' => 'nicht in Ihrem Postfach',
        ],
        'done_badge' => 'Erledigt',
        'actions' => [
            'done' => 'Erledigen',
            'reopen' => 'Wieder öffnen',
            'mark_read' => 'Als gelesen markieren',
            'mark_unread' => 'Als ungelesen markieren',
        ],
        'selection' => [
            'toolbar' => 'Ausgewählte Unterhaltungen',
            'count' => ':count ausgewählt',
            'select' => ':subject auswählen',
            'select_page' => 'Alle auf dieser Seite auswählen',
            'clear' => 'Auswahl aufheben',
        ],
        'toast' => [
            'markDone' => 'Unterhaltung in Relaticle als erledigt markiert.|:count Unterhaltungen in Relaticle als erledigt markiert.',
            'reopen' => 'Unterhaltung wieder geöffnet.|:count Unterhaltungen wieder geöffnet.',
            'markRead' => 'Unterhaltung als gelesen markiert.|:count Unterhaltungen als gelesen markiert.',
            'markUnread' => 'Unterhaltung als ungelesen markiert.|:count Unterhaltungen als ungelesen markiert.',
            'unchanged' => [
                'markDone' => 'Unterhaltung bereits als erledigt markiert.|:count Unterhaltungen bereits als erledigt markiert.',
                'reopen' => 'Unterhaltung bereits geöffnet.|:count Unterhaltungen bereits geöffnet.',
                'markRead' => 'Unterhaltung bereits gelesen.|:count Unterhaltungen bereits gelesen.',
                'markUnread' => 'Unterhaltung bereits ungelesen.|:count Unterhaltungen bereits ungelesen.',
            ],
            'skipped' => ':count übersprungen: :reason.',
            'undo' => 'Rückgängig',
            'undo_hint' => 'Rückgängig machen ist 5 Sekunden lang möglich.',
            'undo_key_hint' => 'Drücken Sie Z zum Rückgängigmachen.',
            'dismiss' => 'Schließen',
        ],
    ],
    'shortcuts' => [
        'heading' => 'Tastenkürzel',
        'close' => 'Schließen',
        'single_keys_on' => 'Tastenkürzel mit einer Taste sind an.',
        'single_keys_off' => 'Tastenkürzel mit einer Taste sind aus.',
        'profile_link' => 'In Ihrem Profil ändern',
        'labels' => [
            'next' => 'Nächste Unterhaltung',
            'previous' => 'Vorherige Unterhaltung',
            'open' => 'Unterhaltung öffnen',
            'close' => 'Schließen',
            'clear_selection' => 'Auswahl aufheben',
            'reply' => 'Antworten',
            'reply_all' => 'Allen antworten',
            'forward' => 'Weiterleiten',
            'done' => 'Erledigen oder wieder öffnen',
            'mark_unread' => 'Als ungelesen markieren',
            'focus_search' => 'Suchen',
            'compose' => 'Neue E-Mail',
            'help' => 'Tastenkürzel',
            'undo' => 'Rückgängig',
            'select' => 'Unterhaltung auswählen',
            'link' => 'Eintrag verknüpfen',
            'send' => 'E-Mail senden',
            'send_later' => 'Später senden',
            'draft_with_rela' => 'Mit Rela entwerfen',
            'summarize' => 'Unterhaltung zusammenfassen',
        ],
        'scopes' => [
            'list' => 'Unterhaltungsliste',
            'reader' => 'Beim Lesen einer Unterhaltung',
            'composer' => 'Beim Schreiben einer E-Mail',
            'global' => 'Überall',
        ],
    ],
    'unlinked_senders' => [
        'conversations' => '{1} :count Unterhaltung|[2,*] :count Unterhaltungen',
        'wrote' => '{1} Sie haben einmal geschrieben|[2,*] Sie haben :count-mal geschrieben',
        'expand' => 'Unterhaltungen von :name anzeigen',
        'link' => 'Verknüpfen',
        'newer' => 'Neuer',
        'older' => 'Älter',
        'create_person' => [
            'label' => 'Person erstellen',
            'heading' => 'Person für diesen Absender erstellen',
            'submit' => 'Erstellen',
            'exists_heading' => ':name hat diese Adresse bereits',
            'exists_description' => 'Verknüpfen Sie die Unterhaltungen von :address mit :name, statt eine zweite Person anzulegen.',
            'link_to' => 'Mit :name verknüpfen',
            'kept_removed' => '{1}Eine zuvor von :name entfernte Unterhaltung bleibt entfernt.|[2,*]:count zuvor von :name entfernte Unterhaltungen bleiben entfernt.',
        ],
        'link_existing' => [
            'label' => 'Mit bestehender Person verknüpfen',
            'heading' => ':address zu einer Person hinzufügen',
            'submit' => 'Adresse hinzufügen',
        ],
        'fields' => [
            'name' => 'Name',
            'email' => 'E-Mail-Adresse',
            'person' => 'Person',
        ],
        'notifications' => [
            'created' => ':name erstellt',
            'added' => ':address zu :name hinzugefügt',
        ],
    ],
    'drawer' => [
        'reply' => 'Antworten',
        'source' => 'Sichtbar über das Postfach von :name',
        'previous' => 'Vorherige Unterhaltung',
        'next' => 'Nächste Unterhaltung',
        'resize' => 'Leseansicht anpassen',
        'resize_value' => ':width %',
        'not_available' => 'Diese E-Mail ist für Sie nicht verfügbar.',
        'gate' => [
            'metadata_only' => [
                'heading' => 'Sie sehen, wer und wann',
                'description' => ':name teilt nur, wer diese E-Mail wann geschrieben hat.',
            ],
            'subject' => [
                'heading' => 'Sie sehen den Betreff',
                'description' => ':name teilt nur den Betreff dieser E-Mail.',
            ],
            'request' => 'Zugriff anfragen',
            'requested' => 'Angefragt',
        ],
        'links' => [
            'add' => 'Eintrag verknüpfen',
            'menu' => 'Optionen für :name',
            'open' => 'Eintrag öffnen',
            'unlink' => 'Verknüpfung lösen',
            'unlink_named' => 'Verknüpfung mit :name lösen',
            'more' => '{1}+1 weiterer verknüpfter Eintrag|[2,*]+:count weitere verknüpfte Einträge',
            'not_reached' => 'Nur wer diese Unterhaltung in seinem Postfach hat oder vollen Zugriff darauf erhalten hat, kann ihre Einträge ändern.',
            'this_record' => 'diesem Eintrag',
            'types' => [
                'company' => 'Unternehmen',
                'people' => 'Person',
                'opportunity' => 'Verkaufschance',
            ],
            'picker' => [
                'heading' => 'Diese Unterhaltung mit einem Eintrag verknüpfen',
                'description' => 'Mitglieder sehen diese Unterhaltung beim Eintrag in Ihrer Freigabestufe.',
                'type' => 'Typ',
                'record' => 'Eintrag',
                'search' => 'Namen eingeben, um zu suchen',
                'submit' => 'Verknüpfen',
            ],
            'confirm' => [
                'heading' => 'Diese Unterhaltung von :name entfernen?',
                'description' => 'Sie bleibt in Ihren E-Mails und wird nicht mehr automatisch mit :name verknüpft.',
                'submit' => 'Verknüpfung lösen',
            ],
            'notifications' => [
                'linked' => 'Mit :name verknüpft',
                'unlinked' => 'Von :name entfernt',
                'unlinked_teammate_keeps' => 'Ihre Kopien wurden entfernt. Die Kopie eines Mitglieds hält sie bei :name.',
                'nothing_restored' => 'Nichts, was zu :name zurückgelegt werden kann. Es hat sich inzwischen möglicherweise geändert.',
                'undo' => 'Rückgängig',
            ],
        ],
    ],
];
