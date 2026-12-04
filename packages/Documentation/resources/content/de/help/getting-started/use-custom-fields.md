---
title: Benutzerdefinierte Attribute verwenden
description: Ein benutzerdefiniertes Attribut speichert einen Wert ohne eingebauten Platz, etwa eine Lead-Quelle. Legen Sie es in den Einstellungen des Arbeitsbereichs an.
order: 5
updated: "2026-12-04"
related: [help/custom-fields/add-and-manage-fields, help/custom-fields/field-types-you-can-add, help/getting-started/find-anything-with-search-and-filters]
source: 4bcc6f3367c7
---

Ein benutzerdefiniertes Attribut speichert einen Wert, für den Relaticle keinen eingebauten Platz hat, etwa eine Lead-Quelle, und erscheint in den Formularen dieses Eintragstyps, sobald Sie es speichern. Öffnen Sie **Einstellungen des Arbeitsbereichs**, **Benutzerdefinierte Attribute**, wählen Sie den Eintragstyp, klicken Sie auf **Attribut hinzufügen**, wählen Sie einen **Typ**, geben Sie unter **Name** einen Namen ein und klicken Sie auf **Absenden**.

:::who
{{ fact:roles.can.fields.manage }}
:::

::::steps
1. Klicken Sie oben in der Seitenleiste auf den Namen Ihres Arbeitsbereichs, dann auf **Einstellungen des Arbeitsbereichs** und den Tab **Benutzerdefinierte Attribute**.
2. Wählen Sie links den Eintragstyp: **Verkaufschancen**, **Personen**, **Unternehmen**, **Notizen** oder **Aufgaben**.
3. Klicken Sie auf **Attribut hinzufügen**.
4. Wählen Sie einen **Typ**, etwa Text, Zahl, Währung, Datum, Auswahl oder Link, und geben Sie unter **Name** einen Namen ein.
5. Bei Auswahl und den anderen Auswahltypen klicken Sie für jede Option einmal auf **Option hinzufügen** und benennen sie.
6. Klicken Sie auf **Absenden**.
::::

![Der Tab Custom attributes für Verkaufschancen mit Amount, Close Date und Stage als System markiert und einem Attribut Lead Source vom Typ Select](/help-assets/getting-started/use-custom-fields-1.png)

Das Attribut erscheint sofort überall, wo dieser Eintragstyp angelegt oder bearbeitet wird.

![Das Formular Create Opportunity mit dem neuen Attribut Lead Source direkt unter Stage](/help-assets/getting-started/use-custom-fields-2.png)

## Einstellungen

Jedes Attribut hat Schalter für **In der Liste sichtbar**, **In der Detailansicht sichtbar**, **Ein- und ausblendbar, standardmäßig ausgeblendet** und **Verschlüsselt**. Ein Text-Attribut ergänzt **Eindeutig pro Eintragstyp**, ein Auswahl-Attribut **Farboptionen aktivieren**. [Steuern, wo ein Attribut erscheint](/de/help/custom-fields/control-where-a-field-appears) erklärt jeden Schalter.

## Systemattribute

Ein **System**-Abzeichen tragen **E-Mail-Adressen** bei Personen, **Domains** bei Unternehmen, **Betrag**, **Abschlussdatum** und **Phase** bei Verkaufschancen, **Status** und **Priorität** bei Aufgaben sowie **Inhalt** bei Notizen. Ihr Zeilenmenü bietet nur **Bearbeiten**, wo Sie ihre Einstellungen und die Optionen einer Auswahl wie **Phase** ändern können. Umbenennen, deaktivieren oder löschen können Sie sie nicht.

Jedes andere Attribut bietet zusätzlich **Deaktivieren**, und Sie können es umbenennen. Das gilt auch für Attribute, die Relaticle mitbringt, etwa **Position**, **Telefonnummer** und **LinkedIn** bei Personen und **ICP** bei Unternehmen.

## Grenzen und was nicht geht

| Grenze | Details |
|---|---|
| Namen | Bis zu {{ fact:attributes.max_name_length }} Zeichen, eindeutig innerhalb eines Eintragstyps. Ein bereits vergebener Name wird mit „Name ist bereits vergeben.“ abgelehnt |
| Auswahltypen | Brauchen mindestens eine Option, bevor **Absenden** sie speichert |
| Filtern | Jedes Attribut lässt sich filtern, außer Mehrzeiliger Text, Rich-Text-Editor und Farbwähler, verschlüsselte und deaktivierte Attribute |
| Entfernen | Deaktivieren Sie ein Attribut zuerst. **Löschen** erscheint erst danach und entfernt jeden gespeicherten Wert. Siehe [Attribute hinzufügen, bearbeiten, archivieren](/de/help/custom-fields/add-and-manage-fields) |
| Typen | [Attributtypen, die Sie hinzufügen können](/de/help/custom-fields/field-types-you-can-add) listet alle |
