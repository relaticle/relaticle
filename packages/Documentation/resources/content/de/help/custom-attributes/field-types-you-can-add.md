---
title: Attributtypen, die Sie hinzufügen können
description: Sie können Attribute für Text, Zahlen, Währung, E-Mail, Telefon, Links, Datum, Auswahl, Ja oder Nein, Farbe und Verweise anlegen. Der Typ bleibt fest.
order: 1
updated: "2026-12-11"
related: [help/custom-attributes/add-and-manage-fields, help/custom-attributes/control-where-a-field-appears, help/custom-attributes/edit-the-options-in-a-select-field]
source: b40531b11df3
---

Sie können Attribute für Text, Zahlen, Währung, E-Mail, Telefon, Links, Datum, Auswahl, Ja oder Nein, Farbe und Verweise auf Einträge anlegen. Der **Typ**, den Sie wählen, bestimmt, wie Werte eingegeben, angezeigt, gefiltert und sortiert werden, und lässt sich nach dem Speichern nicht mehr ändern.

## Text und Zahlen

| Typ | Wofür |
|---|---|
| Text | Einen kurzen einzeiligen Wert, etwa eine Region oder eine USt-IdNr. |
| Langer Text | Einige Zeilen unformatierten Textes |
| Rich-Text-Editor | Formatierten Text mit Überschriften und Listen |
| Zahl | Eine einfache Zahl, etwa die Mitarbeiterzahl oder eine Bewertung |
| Währung | Einen Betrag in einer Währung. **Währungseinstellungen** legen **Währung**, die **Anzeige** als Symbol oder Code und die **Dezimalstellen** fest |

## E-Mail, Telefon und Web

| Typ | Wofür |
|---|---|
| E-Mail | E-Mail-Adressen, auf ein gültiges Format geprüft |
| Telefonnummer | Telefonnummern |
| Link | Webadressen, etwa eine Website oder ein LinkedIn-Profil |

## Datum

| Typ | Wofür |
|---|---|
| Datum | Einen Tag, etwa ein Verlängerungsdatum |
| Datum und Uhrzeit | Einen Tag mit Uhrzeit, etwa einen Demo-Termin |

## Auswahl

Jeder dieser Typen außer Tags braucht mindestens eine Option, bevor **Erstellen** ihn speichert. [Optionen eines Auswahl-Attributs bearbeiten](/de/help/custom-attributes/edit-the-options-in-a-select-field) erklärt, wie Sie sie später ändern.

| Typ | Wofür |
|---|---|
| Auswahl | Eine Option aus einer Liste, etwa eine Stufe oder eine Branche |
| Status | Eine Option aus einer Liste, etwa die Phase einer Verlängerung. Jede Option kann eine **Kategorie** haben: Nicht begonnen, Begonnen, Abgeschlossen oder Abgebrochen |
| Mehrfachauswahl | Mehrere Optionen aus einer Liste |
| Optionsfeld | Eine Option, wobei alle Optionen gleichzeitig sichtbar sind |
| Umschaltflächen | Eine Option, als Reihe von Schaltflächen angezeigt |
| Checkbox-Liste | Mehrere Häkchen aus einer festen Liste |
| Tags | Frei eingegebene Tags, wobei Ihre Optionen als Vorschläge erscheinen |

## Ja oder Nein, Farbe und Verweise auf Einträge

| Typ | Wofür |
|---|---|
| Checkbox | Ein einzelnes Häkchen |
| Schalter | Ein An-Aus-Schalter, etwa eine ICP-Markierung bei Unternehmen |
| Farbwähler | Einen Farbwert |
| Eintrag | Einen einseitigen Verweis auf einen anderen Eintrag. **Verknüpfter Datensatztyp** legt fest, auf welchen Eintragstyp er zeigt |
| Beziehung | Eine Verknüpfung, die beide Einträge zeigen können. **Wie viele Datensätze** legt fest, wie viele Einträge jede Seite enthält. Füllen Sie das Feld **Name bei** aus, etwa **Name bei Unternehmen**, um die Verknüpfung auch beim verknüpften Typ zu zeigen |

## Grenzen und was nicht geht

| Grenze | Details |
|---|---|
| Typ ändern | Nach dem Speichern nicht möglich. Legen Sie stattdessen ein neues Attribut mit dem richtigen Typ an |
| Domain | Nur das eingebaute Attribut **Domains** bei Unternehmen hat diesen Typ. Sie können keines hinzufügen |
| Mehrere Werte pro Eintrag | Nur E-Mail, Telefonnummer, Link und Eintrag bieten **Mehrere Werte zulassen** |
| Filtern | Attribute vom Typ Langer Text, Rich-Text-Editor und Farbwähler lassen sich nicht filtern, ältere verschlüsselte Attribute ebenso wenig |
| Sortieren | Attribute vom Typ E-Mail, Telefonnummer, Link, Mehrfachauswahl, Checkbox-Liste, Tags und Eintrag lassen sich nicht sortieren, ebenso wenig **Domains** und alles, was sich nicht filtern lässt |
| Datei-Uploads | Kein Typ speichert Dateien |
