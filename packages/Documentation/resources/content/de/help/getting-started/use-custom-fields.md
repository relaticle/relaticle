---
title: Benutzerdefinierte Attribute verwenden
description: Ein benutzerdefiniertes Attribut speichert einen Wert ohne eingebauten Platz, etwa eine Lead-Quelle. Legen Sie es in den Einstellungen des Arbeitsbereichs an.
order: 5
updated: "2026-12-06"
related: [help/custom-fields/add-and-manage-fields, help/custom-fields/field-types-you-can-add, help/getting-started/find-anything-with-search-and-filters]
source: ecc896cf2b74
---

Ein benutzerdefiniertes Attribut speichert einen Wert, für den Relaticle keinen eingebauten Platz hat, etwa eine Lead-Quelle, und erscheint in den Formularen dieses Eintragstyps, sobald Sie es speichern. Öffnen Sie **Einstellungen des Arbeitsbereichs**, **Benutzerdefinierte Attribute**, wählen Sie den Eintragstyp, klicken Sie auf **Attribut hinzufügen**, wählen Sie einen **Typ**, geben Sie unter **Name** einen Namen ein und klicken Sie auf **Erstellen**.

:::who
{{ fact:roles.can.fields.manage }}
:::

::::steps
1. Klicken Sie oben in der Seitenleiste auf den Namen Ihres Arbeitsbereichs, dann auf **Einstellungen des Arbeitsbereichs** und den Tab **Benutzerdefinierte Attribute**.
2. Wählen Sie links den Eintragstyp: **Unternehmen**, **Personen**, **Verkaufschancen**, **Aufgaben** oder **Notizen**.
3. Klicken Sie auf **Attribut hinzufügen**.
4. Wählen Sie einen **Typ**, etwa Text, Zahl, Währung, Datum, Auswahl oder Link, und geben Sie unter **Name** einen Namen ein.
5. Bei Auswahl und den anderen Auswahltypen klicken Sie für jede Option einmal auf **Option hinzufügen** und benennen sie.
6. Klicken Sie auf **Erstellen**.
::::

![Der Tab Custom attributes für Verkaufschancen mit Amount, Close Date und Stage als System markiert und einem Attribut Lead Source vom Typ Select](/help-assets/getting-started/use-custom-fields-1.png)

Das Attribut erscheint sofort in den Formularen, auf den Seiten und in den Listen dieses Eintragstyps.

![Das Formular Create Opportunity mit dem neuen Attribut Lead Source direkt unter Stage](/help-assets/getting-started/use-custom-fields-2.png)

## Einstellungen

Ein Attribut bietet nur die Einstellungen, die sein Typ unterstützt: **Farboptionen aktivieren** bei Auswahl, Mehrfachauswahl und Tags, **Mehrere Werte zulassen** bei E-Mail, Telefonnummer, Link und Eintrag und **Eindeutig pro Eintragstyp** bei den meisten Text-, Zahl- und Kontakttypen. Keine Einstellung blendet ein Attribut aus. Die **Ansichtseinstellungen** jeder Liste wählen ihre Spalten. [Steuern, wo ein Attribut erscheint](/de/help/custom-fields/control-where-a-field-appears) erklärt beides.

## Systemattribute

Ein **System**-Abzeichen tragen **E-Mail-Adressen** bei Personen, **Domains** bei Unternehmen, **Betrag**, **Abschlussdatum** und **Phase** bei Verkaufschancen, **Status** und **Priorität** bei Aufgaben sowie **Inhalt** bei Notizen. Ihr Zeilenmenü bietet nur **Bearbeiten**, wo Sie ihre Einstellungen und die Optionen einer Auswahl wie **Phase** ändern können. Umbenennen, deaktivieren oder löschen können Sie sie nicht.

Jedes andere Attribut bietet zusätzlich **Deaktivieren**, und Sie können es umbenennen. Das gilt auch für Attribute, die Relaticle mitbringt, etwa **Position**, **Telefonnummer** und **LinkedIn** bei Personen und **ICP** bei Unternehmen.

## Grenzen und was nicht geht

| Grenze | Details |
|---|---|
| Namen | Bis zu {{ fact:attributes.max_name_length }} Zeichen, eindeutig innerhalb eines Eintragstyps. Ein bereits vergebener Name wird abgelehnt, auch in anderer Groß- und Kleinschreibung |
| Auswahltypen | Brauchen mindestens eine Option, bevor **Erstellen** sie speichert |
| Filtern | Jedes Attribut lässt sich filtern, außer Langer Text, Rich-Text-Editor und Farbwähler, ältere verschlüsselte und deaktivierte Attribute |
| Entfernen | Deaktivieren Sie ein Attribut zuerst. **Löschen** erscheint erst danach und entfernt jeden gespeicherten Wert. Siehe [Attribute anlegen, ändern, deaktivieren, löschen](/de/help/custom-fields/add-and-manage-fields) |
| Typen | [Attributtypen, die Sie hinzufügen können](/de/help/custom-fields/field-types-you-can-add) listet alle |
