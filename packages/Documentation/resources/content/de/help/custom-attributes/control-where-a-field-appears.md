---
title: Steuern, wo ein Attribut erscheint
description: Jedes aktive Attribut erscheint in Formularen, Einträgen, Listen, Exporten und bei Rela. Die Ansichtseinstellungen einer Liste wählen ihre Spalten.
order: 3
updated: "2026-12-06"
related: [help/custom-attributes/add-and-manage-fields, help/custom-attributes/field-types-you-can-add, help/getting-started/find-anything-with-search-and-filters]
source: 87474a958c4c
---

Ein aktives Attribut erscheint überall, wo sein Eintragstyp erscheint: in den Formularen zum Anlegen und Bearbeiten, auf der Seite des Eintrags, in der Liste, in Exporten und bei Rela, dem integrierten KI-Assistenten. Keine Einstellung am Attribut blendet es an einer dieser Stellen aus.

Um eine Spalte auszublenden, nutzen Sie die **Ansichtseinstellungen** der Liste. Um ein Attribut überall herauszunehmen, wählen Sie unter **Einstellungen des Arbeitsbereichs**, **Benutzerdefinierte Attribute** **Deaktivieren**. Seine Werte bleiben erhalten.

## Die Spalten einer Liste wählen

::::steps
1. Öffnen Sie die Liste, etwa **Unternehmen**.
2. Klicken Sie über der Liste auf **Ansichtseinstellungen**.
3. Ziehen Sie eine Spalte, um sie zu verschieben, oder öffnen Sie ihr Menü und wählen Sie **In der Ansicht ausblenden**.
4. Wählen Sie **Attribut zur Ansicht hinzufügen**, um ein ausgeblendetes Attribut wieder als Spalte zu zeigen.
::::

Solange Sie nichts ändern, zeigt eine Liste für jedes aktive Attribut eine Spalte. Ihre Spaltenauswahl gilt nur für Sie, und eine geöffnete gespeicherte Ansicht behält sie. Das Ausblenden einer Spalte ändert nur die Liste. Das Formular und die Seite des Eintrags zeigen das Attribut weiterhin.

## Einstellungen nach Typ

:::who
{{ fact:roles.can.fields.manage }}
:::

Das Formular eines Attributs unter **Benutzerdefinierte Attribute** zeigt nur die Einstellungen, die sein Typ unterstützt.

| Einstellung | Angeboten für | Wirkung |
|---|---|---|
| Farboptionen aktivieren | Auswahl, Mehrfachauswahl, Tags | Gibt jeder Option eine Farbe, die auf ihren Abzeichen erscheint, bei einer Auswahl auch auf den Board-Spalten |
| Mehrere Werte zulassen | E-Mail, Telefonnummer, Link, Eintrag | Erlaubt mehrere Werte pro Eintrag |
| Maximale Anzahl an Werten | E-Mail, Telefonnummer, Link | Begrenzt die Werte pro Eintrag auf höchstens 20. Erscheint, sobald **Mehrere Werte zulassen** an ist |
| Eindeutig pro Eintragstyp | Text, Langer Text, Zahl, E-Mail, Telefonnummer, Link | Lehnt einen Wert ab, den ein anderer Eintrag dieses Typs schon hat, mit einer Meldung wie `Der Wert "DE811569869" ist bereits einem anderen Eintrag zugewiesen.` |

Die Spalte **Angeboten für** nennt die Typen, die Sie hinzufügen können. Das eingebaute Attribut **Domains** bei Unternehmen lässt ebenfalls mehrere Werte zu, und **Eindeutig pro Eintragstyp** ist dort an und gesperrt, sodass sich keine zwei Unternehmen eine Domain teilen.

## Filtern und Sortieren

Filtern und Sortieren brauchen keine Einstellung. Eine Liste lässt sich nach jedem Attribut filtern, außer Langer Text, Rich-Text-Editor und Farbwähler sowie älteren verschlüsselten und deaktivierten Attributen. Sortieren lässt sie sich nach denselben Attributen, außer E-Mail, Telefonnummer, Link, Mehrfachauswahl, Checkbox-Liste, Tags, Eintrag und **Domains**. [Mit Suche und Filtern alles finden](/de/help/getting-started/find-anything-with-search-and-filters) zeigt, wie.

## Grenzen und was nicht geht

| Grenze | Details |
|---|---|
| Geltungsbereich | Die Spaltenauswahl in den **Ansichtseinstellungen** gilt nur für Sie. Das Attribut selbst erscheint für alle im Arbeitsbereich |
| An einer Stelle ausblenden | Nicht möglich. Deaktivieren Sie das Attribut, um es aus Formularen, Seiten von Einträgen, Listen, Exporten und Rela zu nehmen |
| Pflichtattribute | Kein Attribut lässt sich zur Pflicht machen, ein Eintrag speichert also immer auch mit leeren Attributen |
| Verschlüsselung | Neue Attribute werden nie verschlüsselt. Ein früher verschlüsseltes bleibt verschlüsselt und lässt sich weder filtern noch sortieren |
