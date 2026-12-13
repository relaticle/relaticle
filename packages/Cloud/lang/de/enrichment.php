<?php

declare(strict_types=1);

return [
    'action' => 'Anreichern',
    'find' => 'LinkedIn-Profil suchen',
    'simulation' => 'Nur eine Simulation. Keine Daten verlassen Relaticle. Diese Suche zählt zu den :limit monatlichen Testsuchen von HQ.',
    'email' => 'Descovo über Treg: :email',
    'fallback' => 'Falls die E-Mail-Suche keinen Treffer ergibt, nutzt HarvestAPI über Treg: :inputs',
    'review' => 'Wähle ein Profil aus, um nur die LinkedIn-URL zu speichern. Diese simulierten Vorschläge verfallen in 10 Minuten.',
    'profile' => 'LinkedIn-Profil',
    'open' => 'Profil öffnen',
    'save' => 'LinkedIn-URL speichern',
    'dismiss' => 'Verwerfen',
    'saved' => 'LinkedIn-URL gespeichert.',
    'choose' => 'Wähle vor dem Speichern ein Profil aus.',
    'restricted' => 'Suche eingeschränkt. Diese Person braucht eine separat freigegebene E-Mail-Adresse. Es dürfen keine aktiven Einschränkungen vorliegen.',
    'busy' => 'Eine Suche läuft bereits. Versuche es danach erneut.',
    'limit' => 'HQ hat alle Testsuchen für diesen Monat verbraucht. Das Kontingent wird am ersten Tag des Monats um 00:00 UTC zurückgesetzt.',
    'expired' => 'Die Prüfung ist abgelaufen oder beendet. Starte eine neue Suche.',
    'failed' => 'Die Suche ist fehlgeschlagen. Versuche es erneut.',
    'changed' => 'Die Daten dieser Person oder ihre Freigabe haben sich geändert. Prüfe den Eintrag vor dem nächsten Versuch.',
    'empty' => 'Kein passendes LinkedIn-Profil gefunden.',
    'edit_conflict' => 'Jemand hat die LinkedIn-URL geändert. Prüfe den aktuellen Wert, bevor du deine Änderungen speicherst.',
    'evidence' => [
        'email' => 'Über die E-Mail-Adresse gefunden.',
        'name_match' => 'Der Name stimmt überein.',
        'name_missing' => 'Kein vollständiger Name zum Vergleich verfügbar.',
        'name_conflict' => 'Der Name stimmt nicht überein.',
        'company_current' => 'Der aktuelle Arbeitgeber stimmt überein.',
        'company_former' => 'Hat früher bei :company gearbeitet.',
        'company_former_unnamed' => 'Ein früherer Arbeitgeber stimmt überein.',
        'company_none' => 'Kein passender Arbeitgeber gefunden.',
    ],
];
