---
title: Mit Suche und Filtern alles finden
description: Drücken Sie ⌘K, um jeden Eintrag nach Name oder Titel zu suchen, oder grenzen Sie eine Liste mit Filter nach einem Attribut ein. Eine Ansicht speichert Filter.
order: 7
updated: "2026-12-04"
related: [help/getting-started/use-custom-fields, help/records/export-your-data, help/getting-started/import-your-existing-data]
source: 2417025dced0
---

Drücken Sie **⌘K** (**Strg K** unter Windows und Linux) oder klicken Sie in der Seitenleiste auf **Suchen**, um einen Eintrag über seinen Namen oder Titel zu finden. Um stattdessen eine Liste einzugrenzen, klicken Sie darüber auf **Filter** und wählen ein Attribut und eine Bedingung.

::::steps
1. Drücken Sie **⌘K** oder klicken Sie in der Seitenleiste auf **Suchen**.
2. Geben Sie einen beliebigen Teil eines Namens ein. Die Ergebnisse erscheinen nach Eintragstyp gruppiert, etwa **Unternehmen**, **Personen** und **Verkaufschancen**.
3. Klicken Sie auf ein Ergebnis, um es zu öffnen.
::::

![Die Suche in der Seitenleiste mit der Eingabe Lin und Ergebnissen unter Companies (Linear, Duolingo), Opportunities (Linear Enterprise Rollout, Stripe Billing Migration) und People (Ingrid Lindqvist)](/help-assets/getting-started/find-anything-with-search-and-filters-1.png)

## Eine Liste filtern

::::steps
1. Öffnen Sie eine Liste, etwa **Verkaufschancen**, und klicken Sie in der Zeile darüber auf **Filter**. Sobald ein Filter gesetzt ist, zeigt die Schaltfläche **+**.
2. Wählen Sie ein Attribut. Tippen Sie, um die Liste der Attribute einzugrenzen.
3. Wählen Sie eine Bedingung, etwa **ist eines von**, **in den nächsten** oder **größer als**.
4. Geben Sie einen Wert ein oder wählen Sie ihn aus. Die Liste aktualisiert sich, sobald der Filter vollständig ist.
::::

![Die Filterzeile über der Liste Opportunities mit drei Chips: Stage is any of Qualification, Proposal/Price Quote, Close Date in the next 60 days und Amount greater than $16,000.00](/help-assets/getting-started/find-anything-with-search-and-filters-2.png)

Jeder Filter erscheint als Chip. Klicken Sie auf sein Attribut, seine Bedingung oder seinen Wert, um ihn zu ändern, oder klicken Sie auf **⋮** am Chip und dann auf **Filter entfernen**. Ein Eintrag muss jeden Chip erfüllen, um in der Liste zu bleiben. Wenn die Filter alle Einträge ausblenden, klicken Sie auf **Filter zurücksetzen**.

Die Listen **Unternehmen**, **Personen**, **Verkaufschancen** und **Aufgaben** sowie die Ansicht **Alle Notizen** haben kein Suchfeld. Um dort einen Eintrag über seinen Namen zu finden, filtern Sie **Name** (bei Aufgaben und Notizen **Titel**) mit **enthält**. Die Ansicht **Karten** bei Notizen und die Tabs **Personen**, **Aufgaben** und **Notizen** eines Eintrags haben dagegen ein Feld **Suche**.

## Datumswerte, die relativ bleiben

Wählen Sie **in den letzten**, **in den nächsten** oder **liegt**, um nach einem Zeitraum zu filtern, etwa den nächsten 60 Tagen oder diesem Monat, in Tagen, Wochen, Monaten, Quartalen oder Jahren. Eine gespeicherte Ansicht behält den Zeitraum relativ, sodass er mit dem Kalender mitläuft. **Heute** funktioniert genauso.

Ein Attribut, das Mitglieder enthält, listet Sie zuerst auf, als Ihren Namen gefolgt von **(ich)**.

## Gelöschte Einträge

**Gelöschte Einträge** steht ganz unten in der Liste der Attribute. Sein Chip zeigt gelöschte Einträge zusammen mit den übrigen (**eingeschlossen**) oder allein (**nur**). Klicken Sie auf den zweiten Teil des Chips, um umzuschalten. Sie sehen ihn nur, wenn Sie gelöschte Einträge sehen dürfen.

## Sortieren und gruppieren

Klicken Sie auf **Sortieren** und wählen Sie die Spalte, nach der die Liste sortiert wird. **Sortierung hinzufügen** entscheidet Gleichstände mit einer weiteren Spalte, und Sie ziehen eine Zeile an ihrem Griff, um die Reihenfolge der Sortierungen zu ändern. Jede Zeile schaltet zwischen aufsteigend und absteigend um, und ihr X entfernt sie.

Unter **Aufgaben** gruppiert **Gruppieren** die Liste nach Status oder Priorität.

## Gespeicherte Ansichten

Eine Ansicht speichert sich selbst. Ändern Sie einen Filter, eine Sortierung, eine Gruppierung, eine Spalte oder einen Spaltennamen, während eine Ansicht offen ist, und die Ansicht behält die Änderung. Um aus dem Angezeigten eine weitere Ansicht zu beginnen, öffnen Sie die Ansichtsauswahl, etwa **Alle Verkaufschancen**, und wählen **Neue Ansicht erstellen**.

Die Auswahl listet Ihre Ansichten, darunter die mitgelieferten: **Alle Unternehmen** und ähnliche, dazu **Pipeline** unter Verkaufschancen, **Board** unter Aufgaben und **Karten** unter Notizen. Ziehen Sie eine Zeile, um die Liste neu zu ordnen, oder nutzen Sie **Nach oben** und **Nach unten** in ihrem Menü. Die oberste Ansicht ist die, mit der eine Seite öffnet, wenn Sie aus der Seitenleiste kommen.

## Grenzen und was nicht geht

| Grenze | Details |
|---|---|
| Was die Suche liest | Nur Namen und Titel. Eine E-Mail-Adresse, eine Domain oder der Text einer Notiz findet nichts. Filtern Sie stattdessen die Liste nach diesem Attribut |
| Attribute ohne Filter | Attribute vom Typ Mehrzeiliger Text, Rich-Text-Editor und Farbwähler, verschlüsselte und deaktivierte Attribute. Ein Attribut braucht **In der Liste sichtbar** nicht, um gefiltert zu werden |
| Filter kombinieren | Chips werden mit UND verknüpft. Für ODER und NICHT nutzen Sie das `filter`-Objekt, das die REST-API, der MCP-Server und Rela, der integrierte KI-Assistent, annehmen. [MCP-Tools aufrufen und Einträge filtern](/de/developers/mcp/reference) beschreibt die Syntax |
| Ansichten | Eine Ansicht gehört nur Ihnen. Ihr Team behält seine eigenen |
