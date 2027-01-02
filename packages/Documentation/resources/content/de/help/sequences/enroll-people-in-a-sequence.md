---
title: Personen in eine Sequenz aufnehmen
description: Starten Sie eine veröffentlichte Sequenz für eine oder bis zu tausend Personen. Wählen Sie Postfach und Starttag und prüfen Sie vorher die Termine.
order: 2
updated: "2026-12-25"
related: [help/sequences/work-through-the-steps, help/sequences/start-a-sequence-from-a-trigger, help/sequences/let-steps-run-without-a-person]
source: 794cb523f9ce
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
- Bitten Sie Rela, den integrierten KI-Assistenten, zum Beispiel „Nimm Maya Brooks in das Nachfassen nach der Demo auf“.

Ein Eintrag kann eine Person, ein Unternehmen oder eine Verkaufschance sein. Bei einem Unternehmen oder einer Verkaufschance wählen Sie, wer die E-Mails erhält.

![Das Fenster zum Aufnehmen mit zwei Personen, die bereit sind. Oben stehen Senden von und Beginnen am, und der Plan einer Person zeigt den Termin jedes Schritts](/help-assets/sequences/enroll-people-in-a-sequence-1.png)

## Postfach und Tag wählen

**Senden von** erscheint, wenn die Sequenz E-Mails sendet. Die Auswahl zeigt Ihre eigenen Postfächer und die von Teammitgliedern, die diese Sequenz erlaubt haben.

Wählen Sie das Postfach eines Teammitglieds, ist dieses Teammitglied für die aufgenommenen Personen zuständig. Deren Antworten sowie die Entwürfe und Aufgaben gehen dann an dieses Teammitglied.

Fehlt das Postfach, das Sie brauchen, fragen Sie danach: Die Schaltfläche trägt den Namen des Teammitglieds, zum Beispiel **Sofia fragen**. Das Teammitglied findet Ihre Frage im **Posteingang** unter **Anfragen** und klickt auf **Erlauben** oder **Ablehnen**. Danach können alle, die Personen in diese Sequenz aufnehmen dürfen, aus diesem Postfach senden, bis das Teammitglied [das beendet](/de/help/sequences/let-steps-run-without-a-person#ein-postfach-erlauben).

**Beginnen am** legt den Tag fest, an dem die Sequenz startet. Das ist heute, solange Sie keinen späteren Tag wählen.

## Den Plan prüfen

Das Fenster listet auf einer Seite die Einträge und auf der anderen den Plan des gewählten Eintrags. Dort können Sie Text oder Wartezeit für diesen einen Eintrag ändern. Einen Schritt, der ohne Person läuft, können Sie dort nicht ändern.

| Kennzeichen | Bedeutung |
|---|---|
| **Bereit** | Startet, wenn Sie auf **Aufnehmen** klicken |
| **Prüfung nötig** | Sie müssen noch etwas wählen, zum Beispiel die Person oder die E-Mail-Adresse |
| **Übersprungen** | Kann jetzt nicht starten. Der Grund wird angezeigt |

Hat eine Person nur eine E-Mail-Adresse, wird sie für Sie gewählt. Hat sie mehrere, klicken Sie auf **Adresse auswählen** und wählen Sie eine. Bei **Keine Adresse** werden E-Mail-Schritte angehalten, die Relaticle senden würde.

Hat die Person bereits offene Schritte in einer anderen Sequenz, wartet der neue Lauf, bis die zuständige Person auf **Trotzdem starten** klickt.

## Eine lange Liste starten

Zeigen Sie in einer Liste bis zu 100 Zeilen pro Seite an und haken Sie das Kästchen ganz oben an, um alle auszuwählen. Gehen Sie zur nächsten Seite und haken Sie es dort ebenfalls an. Ihre Auswahl bleibt beim Blättern erhalten.

Wählen Sie mehr als {{ fact:sequences.max_records }} Einträge, fragt das Fenster nur nach der Sequenz, dem Postfach und dem Tag. Es zeigt auch, an welchem Tag die erste E-Mail an die letzte Person hinausgeht, denn zwischen den E-Mails liegen jeweils einige Minuten.

Klicken Sie auf **Aufnehmen**. Personen, die bereit sind, starten im Hintergrund, und Sie können das Fenster schließen. Am Ende sehen Sie, wie viele gestartet sind, wie viele eine Entscheidung brauchen und wie viele übersprungen wurden.

Klicken Sie auf **Prüfen**, um die offenen Entscheidungen zu treffen, jeweils {{ fact:sequences.max_records }} auf einmal. Haben Sie das Fenster geschlossen, finden Sie sie in der Sequenz unter **Empfänger**. Nur Sie sehen sie dort, {{ fact:sequences.review_days }} Tage lang.

## Grenzen und was nicht geht

| Grenze | Details |
|---|---|
| Einträge auf einmal | Aus einer Liste bis zu {{ fact:sequences.max_selection }}. In der Sequenz selbst bis zu {{ fact:sequences.max_records }} |
| Unternehmen | Ein Unternehmen braucht eine verknüpfte Person, bevor es starten kann |
| Derselbe Eintrag zweimal | Ein offener Lauf pro Sequenz. Ist er beendet, startet **Neu starten** einen neuen |
| Laufende Aufnahmen | Behalten die Version, mit der sie gestartet sind. Eine Veröffentlichung ändert nur neue |
| **Neue Aufnahmen** aus | Verhindert, dass neue Einträge starten. Laufende gehen weiter, außer Sie stoppen sie ebenfalls |
| Rela | Nimmt bis zu {{ fact:sequences.max_records }} Einträge auf einmal auf, und nur aus Ihrem eigenen Postfach. Ein Lauf, der selbst E-Mails sendet, hat eine eigene Schaltfläche zum Genehmigen, getrennt vom Rest des Plans |
