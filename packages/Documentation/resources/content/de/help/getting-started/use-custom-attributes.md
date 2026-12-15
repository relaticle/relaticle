---
title: Benutzerdefinierte Attribute verwenden
description: Ein benutzerdefiniertes Attribut speichert einen Wert ohne eingebauten Platz, etwa eine Lead-Quelle. Legen Sie es in den Einstellungen des Arbeitsbereichs an.
order: 5
updated: "2026-12-06"
related: [help/custom-attributes/add-and-manage-fields, help/custom-attributes/field-types-you-can-add, help/getting-started/find-anything-with-search-and-filters]
source: 37f90361282a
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

![Der Tab Custom attributes für Verkaufschancen mit Amount, Close Date und Stage als System markiert und einem Attribut Lead Source vom Typ Select](/help-assets/getting-started/use-custom-attributes-1.png)

Das Attribut erscheint sofort in den Formularen, auf den Seiten und in den Listen dieses Eintragstyps.

![Das Formular Create Opportunity mit dem neuen Attribut Lead Source direkt unter Stage](/help-assets/getting-started/use-custom-attributes-2.png)

## Grenzen und was nicht geht

| Grenze | Details |
|---|---|
| Namen | Bis zu {{ fact:attributes.max_name_length }} Zeichen, eindeutig innerhalb eines Eintragstyps. Ein bereits vergebener Name wird abgelehnt, auch in anderer Groß- und Kleinschreibung |
| Auswahltypen | Brauchen mindestens eine Option, bevor **Erstellen** sie speichert |
| Filtern | Jedes Attribut lässt sich filtern, außer Langer Text, Rich-Text-Editor und Farbwähler, ältere verschlüsselte und deaktivierte Attribute |
| Entfernen | Deaktivieren Sie ein Attribut zuerst. **Löschen** erscheint erst danach und entfernt jeden gespeicherten Wert. Siehe [Attribute anlegen, ändern, deaktivieren, löschen](/de/help/custom-attributes/add-and-manage-fields) |
| Einstellungen | Jeder Typ bietet eigene. [Steuern, wo ein Attribut erscheint](/de/help/custom-attributes/control-where-a-field-appears) listet sie auf |
| Systemattribute | Lassen sich nicht entfernen. [Attribute anlegen, ändern, deaktivieren, löschen](/de/help/custom-attributes/add-and-manage-fields#systemattribute) listet sie auf |
| Typen | [Attributtypen, die Sie hinzufügen können](/de/help/custom-attributes/field-types-you-can-add) listet alle |
