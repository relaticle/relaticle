---
title: Steuern, wo ein Attribut erscheint
description: Jedes aktive Attribut erscheint in Formularen, auf Seiten von Einträgen, in Listen, Exporten und bei Rela. Die Ansichtseinstellungen wählen die Spalten.
order: 3
updated: "2026-12-05"
related: [help/custom-fields/add-and-manage-fields, help/getting-started/find-anything-with-search-and-filters]
---

Ein aktives Attribut erscheint überall, wo sein Eintragstyp erscheint. Das sind
die Formulare zum Erstellen und Bearbeiten, die Seite des Eintrags, die Liste,
Exporte und Rela. Keine Einstellung am Attribut blendet es an einer dieser
Stellen aus. Um ein Attribut überall zu entfernen, deaktivieren Sie es auf der
Seite **Benutzerdefinierte Attribute**. Seine Werte bleiben erhalten.

## Die Spalten einer Liste wählen

Jede Liste wählt ihre eigenen Spalten. Solange Sie nichts ändern, zeigt eine
Liste eine Spalte für jedes aktive Attribut.

1. Öffnen Sie die Liste, zum Beispiel **Unternehmen**.
2. Klicken Sie in der Symbolleiste auf **Ansichtseinstellungen**.
3. Ziehen Sie eine Spalte an eine andere Stelle, oder öffnen Sie ihr Menü und
   wählen Sie **In der Ansicht ausblenden**.
4. Wählen Sie **Attribut zur Ansicht hinzufügen**, um ein ausgeblendetes
   Attribut wieder als Spalte zu zeigen.

Ihre Spaltenauswahl gilt nur für Sie, und eine geöffnete gespeicherte Ansicht
behält sie. Eine ausgeblendete Spalte ändert nur die Liste. Das Formular und die
Seite des Eintrags zeigen das Attribut weiterhin. Mehr zu gespeicherten
Ansichten finden Sie unter
[Alles finden mit Suche und Filtern](/de/help/getting-started/find-anything-with-search-and-filters).

## Filter und Sortierung

- **Filter** brauchen keine Einstellung. Sie können eine Liste in der
  Filterzeile darüber nach den meisten Attributen filtern. Attribute vom Typ
  Mehrzeiliger Text, Rich-Text-Editor und Farbwähler haben keinen Filter, ein
  älteres verschlüsseltes Attribut ebenso wenig. Siehe
  [Alles finden mit Suche und Filtern](/de/help/getting-started/find-anything-with-search-and-filters).
- **Suche** braucht keine Einstellung. Rela und der MCP-Server gleichen die
  Werte von Attributen der Typen Text, Mehrzeiliger Text, E-Mail,
  Telefonnummer, Link, Domain und Farbwähler ab. Sie überspringen Attribute
  der Typen Auswahl, Eintrag, Rich-Text-Editor, Zahl, Datum und Währung. Die
  Suche in der Seitenleiste gleicht Namen und Titel ab.
- **Sortieren** funktioniert bei Text-, Zahlen-, Währungs- und Datumsspalten.
  Spalten mit mehreren Werten und Kontakttyp-Spalten (E-Mail-Adressen,
  Telefonnummern, Links) lassen sich nicht sortieren.

## Einstellungen nach Typ

Das Formular eines Attributs zeigt nur die Einstellungen, die sein Typ
unterstützt.

| Einstellung | Typen | Was sie bewirkt |
|-------------|-------|-----------------|
| Farboptionen aktivieren | Auswahl, Mehrfachauswahl, Tag-Eingabe | Gibt jeder Option eine Farbe, die als Abzeichen in Listen und auf dem Board erscheint |
| Mehrere Werte zulassen | E-Mail, Telefonnummer, Link, Domain, Eintrag | Lässt einen Eintrag mehrere Werte halten |
| Maximale Anzahl an Werten | E-Mail, Telefonnummer, Link, Domain | Begrenzt die Werte pro Eintrag, auf höchstens 20. Erscheint, sobald **Mehrere Werte zulassen** eingeschaltet ist |
| Eindeutig pro Eintragstyp | Text, Mehrzeiliger Text, Zahl, E-Mail, Telefonnummer, Link | Keine zwei Einträge dieses Typs können einen Wert teilen. So verhindern Domains und E-Mail-Adressen Duplikate |

Bei Systemattributen können Sie **Eindeutig pro Eintragstyp** nicht ändern.
Kein Attribut lässt sich als Pflichtfeld festlegen. Ein Eintrag lässt sich
also immer speichern, auch wenn seine Attribute leer sind.

Neue Attribute werden nie verschlüsselt. Ein Attribut, das schon verschlüsselt
war, bleibt verschlüsselt und lässt sich weder filtern noch sortieren.
