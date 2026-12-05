---
title: Steuern, wo ein Attribut erscheint
description: In der Liste sichtbar bietet ein Attribut als Spalte an, und In der Detailansicht sichtbar zeigt es im Eintrag. Ausblendbare Spalten sind zunächst verborgen.
order: 3
updated: "2026-12-05"
related: [help/custom-fields/add-and-manage-fields, help/custom-fields/field-types-you-can-add, help/getting-started/find-anything-with-search-and-filters]
source: 8f871c7894b0
---

**In der Liste sichtbar** macht ein Attribut als Spalte in der Liste seines Eintragstyps verfügbar, und **In der Detailansicht sichtbar** zeigt es auf der Seite des Eintrags. Beide sind anfangs an, und **Bearbeiten** im Zeilenmenü des Attributs unter **Einstellungen des Arbeitsbereichs**, **Benutzerdefinierte Attribute** ändert sie für den ganzen Arbeitsbereich.

:::who
{{ fact:roles.can.fields.manage }}
:::

::::steps
1. Klicken Sie oben in der Seitenleiste auf den Namen Ihres Arbeitsbereichs, dann auf **Einstellungen des Arbeitsbereichs** und den Tab **Benutzerdefinierte Attribute**.
2. Wählen Sie links den Eintragstyp.
3. Wählen Sie **Bearbeiten** im Zeilenmenü des Attributs.
4. Stellen Sie die Schalter unter **Einstellungen** um und klicken Sie auf **Absenden**.
::::

![Die Schalter unter Settings eines Text-Attributs im Formular Edit attribute: Visible in List, Visible in View, Toggleable Hidden, Encrypted und Unique Per Entity Type](/help-assets/custom-fields/control-where-a-field-appears-1.png)

Ein Attribut, bei dem beide Sichtbarkeitsschalter aus sind, erscheint trotzdem in den Formularen zum Anlegen und Bearbeiten. Nutzen Sie das für Werte, die Sie erfassen, aber selten lesen.

## Was jede Einstellung bewirkt

| Einstellung | Angeboten für | Wirkung |
|---|---|---|
| In der Liste sichtbar | Jeden Typ | Macht das Attribut als Listenspalte verfügbar. Sie erscheint, außer **Ein- und ausblendbar, standardmäßig ausgeblendet** ist an oder eine Ansicht blendet sie aus |
| In der Detailansicht sichtbar | Jeden Typ | Zeigt das Attribut auf der Seite des Eintrags und in den Details zu einem Eintrag, die Rela, der integrierte KI-Assistent, anzeigt |
| Ein- und ausblendbar, standardmäßig ausgeblendet | Attribute mit eingeschaltetem **In der Liste sichtbar** | Blendet die Spalte aus, bis jemand sie über **Ansichtseinstellungen**, **Attribut zur Ansicht hinzufügen** ergänzt |
| Eindeutig pro Eintragstyp | Text, Mehrzeiliger Text, Zahl, E-Mail, Telefonnummer, Link | Lehnt einen Wert ab, den ein anderer Eintrag dieses Typs schon hat, mit einer Meldung wie `Der Wert "DE811569869" ist bereits einem anderen Eintrag zugewiesen.` |
| Verschlüsselt | Text, Telefonnummer, Auswahl | Speichert die Werte verschlüsselt. Setzen Sie es beim Anlegen, denn nach dem Speichern ist der Schalter gesperrt |
| Mehrere Werte zulassen | E-Mail, Telefonnummer, Link, Eintrag | Erlaubt mehrere Werte pro Eintrag. Bei E-Mail, Telefonnummer und Link legt **Maximale Anzahl an Werten** fest, wie viele |
| Farboptionen aktivieren | Auswahl, Tag-Eingabe | Gibt jeder Option eine Farbe, die auf ihren Abzeichen erscheint, bei einer Auswahl auch auf den Board-Spalten |

Die Spalte **Angeboten für** nennt die Typen, die Sie hinzufügen können. Das eingebaute Attribut **Domains** bei Unternehmen hat außerdem **Mehrere Werte zulassen**, und **Eindeutig pro Eintragstyp** ist dort an und gesperrt, sodass sich keine zwei Unternehmen eine Domain teilen.

## Filtern und Sortieren

Filtern und Sortieren brauchen keine Einstellung. Eine Liste lässt sich nach jedem Attribut filtern, außer Mehrzeiliger Text, Rich-Text-Editor und Farbwähler sowie verschlüsselten und archivierten Attributen. Sortieren lässt sie sich nach denselben Attributen, außer E-Mail, Telefonnummer, Link, Mehrfachauswahl, Checkbox-Liste, Tag-Eingabe, Eintrag und **Domains**. [Mit Suche und Filtern alles finden](/de/help/getting-started/find-anything-with-search-and-filters) zeigt, wie.

## Grenzen und was nicht geht

| Grenze | Details |
|---|---|
| Geltungsbereich | Die Einstellungen gelten für alle im Arbeitsbereich. Die **Ansichtseinstellungen** einer Ansicht können eine Listenspalte trotzdem ergänzen oder ausblenden |
| **Verschlüsselt** | Lässt sich nach dem Speichern nicht ein- oder ausschalten. Verschlüsselte Attribute lassen sich weder filtern noch sortieren |
| Aus Formularen ausblenden | Nicht möglich. Jedes aktive Attribut erscheint in den Formularen zum Anlegen und Bearbeiten. Deaktivieren Sie es, um es herauszunehmen |
