---
title: Attribute anlegen, ändern, archivieren, löschen
description: Legen Sie Attribute unter Benutzerdefinierte Attribute an. Deaktivieren archiviert ein Attribut mit seinen Werten, danach löschen Sie es unter Archiviert.
order: 2
updated: "2026-12-05"
related: [help/custom-fields/field-types-you-can-add, help/custom-fields/control-where-a-field-appears, help/getting-started/use-custom-fields]
source: 96bf6c84f697
---

Legen Sie ein Attribut unter **Einstellungen des Arbeitsbereichs**, **Benutzerdefinierte Attribute** mit **Attribut hinzufügen** und einem Namen von bis zu {{ fact:attributes.max_name_length }} Zeichen an, und ändern Sie es mit **Bearbeiten** im Menü seiner Zeile. Zum Entfernen wählen Sie dort zuerst **Deaktivieren**, was seine Werte behält, und dann **Löschen** in der Gruppe **Archiviert**, was jeden Wert endgültig entfernt.

:::who
{{ fact:roles.can.fields.manage }}
:::

::::steps
1. Klicken Sie oben in der Seitenleiste auf den Namen Ihres Arbeitsbereichs, dann auf **Einstellungen des Arbeitsbereichs** und den Tab **Benutzerdefinierte Attribute**.
2. Wählen Sie links den Eintragstyp: **Verkaufschancen**, **Personen**, **Unternehmen**, **Notizen** oder **Aufgaben**.
3. Klicken Sie auf **Attribut hinzufügen**, wählen Sie einen **Typ** und geben Sie unter **Name** einen Namen ein.
4. Bei einem Auswahltyp klicken Sie für jede Option einmal auf **Option hinzufügen** und benennen sie.
5. Stellen Sie die Schalter unter **Einstellungen** ein und klicken Sie auf **Absenden**.
::::

![Der Tab Custom attributes für Unternehmen mit Domains als System und Unique markiert, danach LinkedIn, ICP, Customer Tier und VAT Number](/help-assets/custom-fields/add-and-manage-fields-1.png)

Das Attribut erscheint sofort in den Formularen dieses Eintragstyps, für alle im Arbeitsbereich. In einer Liste oder auf einem Board können Sie auch über **Ansichtseinstellungen**, **Attribut zur Ansicht hinzufügen**, **Neues Attribut erstellen** eines mit weniger Einstellungen anlegen.

## Bearbeiten und neu ordnen

Wählen Sie **Bearbeiten** im Menü einer Zeile, um **Attribut bearbeiten** zu öffnen. Sie können den Namen (außer bei einem Systemattribut), die Einstellungen und die Optionen ändern, aber nicht den **Typ** und nach dem Speichern nicht **Verschlüsselt**. Ziehen Sie eine Zeile an ihrem Griff, um die Attribute neu zu ordnen. Formulare und Seiten von Einträgen folgen dieser Reihenfolge.

## Archivieren und löschen

**Deaktivieren** verschiebt ein Attribut in die Gruppe **Archiviert** am Ende der Tabelle. Es verschwindet aus Formularen, Seiten von Einträgen, Listen und Filtern, und jeder gespeicherte Wert bleibt erhalten. **Aktivieren** im selben Menü holt es mit seinen Werten zurück.

**Löschen** erscheint nur im Menü eines archivierten Attributs. Sobald Sie **Attribut löschen** bestätigen, sind das Attribut, seine Optionen und jeder Wert, den Einträge dafür hatten, weg, und nichts holt sie zurück.

Sie können auch Rela, den integrierten KI-Assistenten, bitten, ein Attribut zu löschen, und jeder Schritt wartet auf Freigabe. {{ fact:roles.can.fields.manage }} Rela lehnt ein Systemattribut ab und ebenso ein aktives Attribut, für das Einträge noch Werte haben. Für ein solches schlägt Rela zuerst das Deaktivieren vor, dann das Löschen. Ein aktives Attribut, für das kein Eintrag einen Wert hat, kann Rela sofort löschen.

## Systemattribute

Ein **System**-Abzeichen tragen **E-Mail-Adressen** bei Personen, **Domains** bei Unternehmen, **Betrag**, **Abschlussdatum** und **Phase** bei Verkaufschancen, **Status** und **Priorität** bei Aufgaben sowie **Inhalt** bei Notizen. Ihr Zeilenmenü bietet nur **Bearbeiten**, wo Sie ihre Einstellungen und die Optionen einer Auswahl wie **Phase** ändern können.

## Grenzen und was nicht geht

| Grenze | Details |
|---|---|
| Namen | Bis zu {{ fact:attributes.max_name_length }} Zeichen. Ein Name, den dieser Eintragstyp schon verwendet, wird mit „Name ist bereits vergeben.“ abgelehnt |
| Typ und **Verschlüsselt** | Nach dem Speichern fest |
| Attribute pro Eintragstyp | **Neues Attribut erstellen** und Rela stoppen bei {{ fact:attributes.max_per_record_type }}, archivierte und Systemattribute mitgezählt. **Attribut hinzufügen** in den Einstellungen hat keine Obergrenze |
| Löschen | Auf der Einstellungsseite nur aus der Gruppe **Archiviert**. Immer endgültig, ohne Rückgängig |
| Systemattribute | Lassen sich nicht umbenennen, im Typ ändern, deaktivieren oder löschen |
