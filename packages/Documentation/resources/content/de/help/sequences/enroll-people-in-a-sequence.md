---
title: Personen in eine Sequenz aufnehmen
description: Starten Sie eine veröffentlichte Sequenz für einen Eintrag oder eine ganze Liste. Vorher sehen Sie den Plan jedes Eintrags mit echten Terminen.
order: 2
updated: "2026-12-24"
related: [help/sequences/work-through-the-steps, help/sequences/start-a-sequence-from-a-trigger, help/sequences/create-a-sequence]
source: 301a252a7a47
---

Öffnen Sie die Sequenz, klicken Sie auf **Aufnehmen**, suchen Sie einen Eintrag und prüfen Sie seinen Plan. Stimmen die Termine, klicken Sie erneut auf **Aufnehmen**, und die erste Wartezeit beginnt.

:::who
{{ fact:roles.can.records.create }}
:::

## Einen oder viele starten

Sie können an vier Stellen beginnen:

- Klicken Sie in der Sequenz auf **Aufnehmen** und suchen Sie nach Einträgen.
- Haken Sie in einer Liste wie **Personen** die Zeilen an und klicken Sie auf **In Sequenz aufnehmen**.
- Klicken Sie auf der Seite eines Eintrags auf das Symbol **In Sequenz aufnehmen**.
- Bitten Sie Rela, den integrierten KI-Assistenten, zum Beispiel "Nimm Maya Brooks in das Nachfassen nach der Demo auf".

Ein Eintrag kann eine Person, ein Unternehmen oder eine Verkaufschance sein. Bei einem Unternehmen oder einer Verkaufschance wählen Sie, wer die E-Mails erhält.

## Den Plan prüfen

Das Fenster listet auf einer Seite die Einträge und auf der anderen den Plan des gewählten Eintrags. Dort können Sie Text oder Wartezeit für diesen einen Eintrag ändern. Einen Schritt, der ohne Person läuft, können Sie dort nicht ändern.

| Kennzeichen | Bedeutung |
|---|---|
| **Bereit** | Startet, wenn Sie auf **Aufnehmen** klicken |
| **Prüfung nötig** | Sie müssen noch etwas wählen, zum Beispiel die Person oder die E-Mail-Adresse |
| **Übersprungen** | Kann jetzt nicht starten. Der Grund wird angezeigt |

Hat eine Person nur eine E-Mail-Adresse, wird sie für Sie gewählt. Hat sie mehrere, wählen Sie eine aus.

Hat die Person bereits offene Schritte in einer anderen Sequenz, wartet der neue Durchlauf, bis die zuständige Person auf **Trotzdem starten** klickt.

## Grenzen und was nicht geht

| Grenze | Details |
|---|---|
| Einträge auf einmal | Bis zu {{ fact:sequences.max_records }} |
| Derselbe Eintrag zweimal | Ein offener Durchlauf pro Sequenz. Ist er beendet, startet **Neu starten** einen neuen |
| Laufende Aufnahmen | Behalten die Version, mit der sie gestartet sind. Eine Veröffentlichung ändert nur neue |
| **Neue Aufnahmen** aus | Verhindert, dass neue Einträge starten. Laufende gehen weiter |
| Rela | Ein Durchlauf, der selbst E-Mails sendet, hat eine eigene Schaltfläche zum Genehmigen, getrennt vom Rest des Plans |
