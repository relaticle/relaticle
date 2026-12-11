---
title: Attribute anlegen, ändern, deaktivieren, löschen
description: Legen Sie Attribute unter Benutzerdefinierte Attribute an. Deaktivieren behält ein Attribut mit seinen Werten, danach löschen Sie es unter Inaktiv.
order: 2
updated: "2026-12-06"
related: [help/custom-attributes/field-types-you-can-add, help/custom-attributes/control-where-a-field-appears, help/getting-started/use-custom-attributes]
source: 262c88238877
---

Legen Sie ein Attribut unter **Einstellungen des Arbeitsbereichs**, **Benutzerdefinierte Attribute** mit **Attribut hinzufügen** und einem Namen von bis zu {{ fact:attributes.max_name_length }} Zeichen an, und ändern Sie es mit **Bearbeiten** im Menü seiner Zeile. Zum Entfernen wählen Sie dort zuerst **Deaktivieren**, was seine Werte behält, und dann **Löschen** in der Gruppe **Inaktiv**, was jeden Wert endgültig entfernt.

:::who
{{ fact:roles.can.fields.manage }}
:::

::::steps
1. Klicken Sie oben in der Seitenleiste auf den Namen Ihres Arbeitsbereichs, dann auf **Einstellungen des Arbeitsbereichs** und den Tab **Benutzerdefinierte Attribute**.
2. Wählen Sie links den Eintragstyp, etwa **Unternehmen** oder **Verkaufschancen**.
3. Klicken Sie auf **Attribut hinzufügen**, wählen Sie einen **Typ** und geben Sie unter **Name** einen Namen ein.
4. Bei einem Auswahltyp klicken Sie für jede Option einmal auf **Option hinzufügen** und benennen sie.
5. Schalten Sie jede Einstellung ein, die der Typ anbietet, etwa **Farboptionen aktivieren**, und klicken Sie auf **Erstellen**.
::::

![Der Tab Custom attributes für Unternehmen mit Domains als System und Unique markiert, danach LinkedIn, ICP, Customer Tier und VAT Number](/help-assets/custom-attributes/add-and-manage-fields-1.png)

Das Attribut erscheint sofort in den Formularen, auf den Seiten und in den Listen dieses Eintragstyps, für alle im Arbeitsbereich. In einer Liste oder auf einem Board können Sie auch über **Ansichtseinstellungen**, **Attribut zur Ansicht hinzufügen**, **Neues Attribut erstellen** eines mit weniger Einstellungen anlegen.

## Bearbeiten und neu ordnen

Wählen Sie **Bearbeiten** im Menü einer Zeile, um **Attribut bearbeiten** zu öffnen, und klicken Sie dann auf **Speichern**. Sie können den Namen (außer bei einem Systemattribut), die Einstellungen und die Optionen ändern, aber nicht den **Typ**. Ziehen Sie eine Zeile an ihrem Griff, um die Attribute neu zu ordnen. Formulare und Seiten von Einträgen folgen dieser Reihenfolge.

## Deaktivieren und löschen

**Deaktivieren** verschiebt ein Attribut in die Gruppe **Inaktiv** am Ende der Tabelle. Es verschwindet aus Formularen, Seiten von Einträgen, Listen, Filtern und bei Rela, dem integrierten KI-Assistenten, und jeder gespeicherte Wert bleibt erhalten. **Aktivieren** im selben Menü holt es mit seinen Werten zurück.

**Löschen** erscheint nur im Menü eines inaktiven Attributs. Der Dialog zählt die Einträge, die einen Wert dafür haben. Sobald Sie auf **Attribut löschen** klicken, sind das Attribut, seine Optionen und jeder Wert, den Einträge dafür hatten, weg, und nichts holt sie zurück.

Sie können auch Rela bitten, ein Attribut zu löschen, und jeder Schritt wartet auf Freigabe. {{ fact:roles.can.fields.manage }} Rela lehnt ein Systemattribut ab und ebenso ein aktives Attribut, für das Einträge noch Werte haben. Für ein solches schlägt Rela zuerst das Deaktivieren vor, dann das Löschen. Ein aktives Attribut, für das kein Eintrag einen Wert hat, kann Rela sofort löschen.

## Systemattribute

Ein **System**-Abzeichen tragen **E-Mail-Adressen** bei Personen, **Domains** bei Unternehmen, **Betrag**, **Abschlussdatum** und **Phase** bei Verkaufschancen, **Status** und **Priorität** bei Aufgaben sowie **Inhalt** bei Notizen. Ihr Zeilenmenü bietet nur **Bearbeiten**, wo Sie ihre Einstellungen und die Optionen einer Auswahl wie **Phase** ändern können. Umbenennen, deaktivieren oder löschen können Sie sie nicht.

Jedes andere Attribut bietet zusätzlich **Deaktivieren**, und Sie können es umbenennen. Das gilt auch für Attribute, die Relaticle mitbringt, etwa **Position**, **Telefonnummer** und **LinkedIn** bei Personen und **ICP** bei Unternehmen.

## Grenzen und was nicht geht

| Grenze | Details |
|---|---|
| Namen | Bis zu {{ fact:attributes.max_name_length }} Zeichen. Ein Name, den dieser Eintragstyp schon verwendet, wird abgelehnt, auch in anderer Groß- und Kleinschreibung |
| Typ | Nach dem Speichern fest |
| Attribute pro Eintragstyp | {{ fact:attributes.max_per_record_type }}, inaktive und Systemattribute mitgezählt |
| Löschen | Auf der Einstellungsseite nur aus der Gruppe **Inaktiv**. Immer endgültig, ohne Rückgängig |
| Systemattribute | Lassen sich nicht umbenennen, im Typ ändern, deaktivieren oder löschen |
