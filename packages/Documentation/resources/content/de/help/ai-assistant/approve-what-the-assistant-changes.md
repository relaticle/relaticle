---
title: Von Rela vorgeschlagene Änderungen genehmigen
description: Rela entwirft jede Änderung als Karte, und nichts wird gespeichert, bevor Sie genehmigen. Werte lassen sich vorher ändern oder weglassen.
order: 2
updated: "2026-12-25"
related: [help/ai-assistant/ask-questions-about-your-data, help/getting-started/use-custom-attributes, help/email-and-calendar/use-your-email-with-an-ai-assistant]
source: b34da8bb0a4d
---

Rela, der integrierte KI-Assistent, schreibt nie von sich aus in Ihr CRM: Jedes Erstellen, Aktualisieren oder Löschen, das Rela entwirft, wartet auf einer Karte anstelle des Nachrichtenfelds. Nichts wird gespeichert, bevor Sie auf **Genehmigen** klicken, und vorher können Sie einen Wert ändern oder weglassen.

:::who
{{ fact:roles.can.records.update }} Die Genehmigung führt die Änderung in Ihrem Namen aus, mit den Berechtigungen Ihrer Rolle.
:::

::::steps
1. Bitten Sie Rela um eine Änderung, etwa „erstelle eine Folgeaufgabe für Acme“ oder „verschiebe diese Verkaufschance nach Negotiation“.
2. Lesen Sie die Karte. Sie listet jeden Eintrag mit jedem Wert, den sie setzt, und eine Aktualisierung zeigt den alten Wert durchgestrichen neben dem neuen.
3. Um einen Wert zu korrigieren, klicken Sie auf den Stift daneben, ändern ihn und klicken auf **Speichern**.
4. Um etwas wegzulassen, fahren Sie über ein Feld, eine Zeile oder einen Eintrag und klicken auf **×**. Es bleibt durchgestrichen auf der Karte, und **Behalten** holt es zurück.
5. Klicken Sie auf **Genehmigen** oder drücken Sie `⌘↵`. Mit **Verwerfen** wird nichts geschrieben.
::::

![Eine Vorschlagskarte zum Erstellen der Aufgabe Send updated proposal to Figma mit Titel, verknüpftem Unternehmen und verknüpfter Verkaufschance, zuständiger Person, Status, Fälligkeitsdatum und Priorität sowie den Schaltflächen Verwerfen und Genehmigen](/help-assets/ai-assistant/approve-what-the-assistant-changes-1.png)

Die Schaltfläche zählt, was sie schreibt, etwa **3 Änderungen genehmigen**, und ein Löschen heißt in Rot etwa **2 Aufgaben löschen**. Rela kann jedes Feld setzen, das Sie im Formular des Eintrags setzen könnten, auch die benutzerdefinierten Attribute Ihres Arbeitsbereichs, und jedes davon erscheint auf der Karte.

## Stapel und Pläne

„Füge diese fünf Personen aus meinen Meeting-Notizen hinzu“ kommt als eine Karte mit allen fünf. Lassen Sie die weg, die Sie nicht wollen, und genehmigen Sie den Rest. Löschen funktioniert genauso.

Eine Anfrage, die mehrere verknüpfte Änderungen braucht, etwa ein neues Unternehmen mit einer Person und einer Aufgabe, kommt als ein Plan, den Sie einmal genehmigen. Ein Eintrag, den der Plan erstellt und auf den ein anderer Schritt verweist, ist mit **neu** markiert. Lassen Sie diesen Eintrag weg, fallen die Schritte, die darauf verweisen, mit weg: Die Karte nennt sie, und **Behalten** holt sie zurück.

## Wenn jemand den Eintrag inzwischen geändert hat

Ändert jemand ein Feld, nachdem Rela eine Änderung daran vorgeschlagen hat, nennt die Karte, wer es geändert hat, auf welchen Wert und wann. Genehmigen geht dann nur per Klick, nie per Tastatur, und bei einer einzelnen Aktualisierung heißt die Schaltfläche **Überschreiben**. Lassen Sie dieses Feld weg, um den anderen Wert zu behalten (in einem Stapel oder Plan lassen Sie den Eintrag weg), oder verwerfen Sie den Vorschlag. Eine Änderung an einem Feld, das der Vorschlag nicht berührt, ändert nichts.

Kommt die Änderung, während die Karte offen ist, zeigt Ihr erster Klick die Änderung, statt zu genehmigen. Klicken Sie erneut, sobald Sie sie gelesen haben.

## E-Mails und Einladungen

Eine E-Mail wird einzeln genehmigt. Ihre Karte zeigt alle Empfänger und die ganze Nachricht, und ihre Schaltfläche heißt **E-Mail senden**. Ein Plan führt sie als „Dann E-Mail senden“ und sendet sie nie mit den anderen Schritten: Nachdem Sie den Plan genehmigt haben, bekommt die E-Mail die Karte für sich. Siehe [E-Mails mit einem KI-Assistenten nutzen](/de/help/email-and-calendar/use-your-email-with-an-ai-assistant).

Eine Einladung in Ihren Arbeitsbereich verschickt ebenfalls eine E-Mail, daher hat sie ihre eigene Schaltfläche **Einladung senden**.

Auch das Aufnehmen von Personen in eine [Sequenz](/de/help/sequences/enroll-people-in-a-sequence), die selbst E-Mails sendet, genehmigen Sie getrennt.

## Nach Ihrer Entscheidung

Die Karte verschwindet, und die Unterhaltung behält einen Beleg, etwa **3 Änderungen angewendet**, mit einer Zeile pro Eintrag, die darauf verlinkt. Was Sie weggelassen haben, erscheint durchgestrichen. Ein verworfener Vorschlag hinterlässt eine graue Zeile, und der jüngste bietet **Erneut vorschlagen**.

## Grenzen und was nicht geht

| Grenze | Details |
|---|---|
| Einträge auf einer Karte | {{ fact:chat.max_batch_size }} |
| Verknüpfte Schritte in einem Plan | {{ fact:chat.max_plan_steps }} |
| Wie lange eine Karte wartet | {{ fact:chat.proposal_expiry_hours }} Stunden, im Einrichtungschat des Arbeitsbereichs {{ fact:chat.setup_proposal_expiry_days }} Tage. Danach steht in ihrer Zeile **abgelaufen**, und **Erneut vorschlagen** erzeugt eine neue Karte |
| Genehmigen per Tastatur | Nicht bei Löschungen, E-Mails, Einladungen oder Überschreibungen, die einen Klick brauchen |
| Chatten, während eine Karte wartet | Die Karte nimmt den Platz des Nachrichtenfelds ein, also genehmigen oder verwerfen Sie sie zuerst. Eine Antwort mit offener Karte lässt sich nicht neu generieren |
| Verknüpfte Einträge | Das Löschen eines Eintrags löscht nie die mit ihm verknüpften Einträge |
| Definitionen benutzerdefinierter Attribute | Erstellen und Bearbeiten im Chat folgt der Seite **Benutzerdefinierte Attribute**. {{ fact:roles.can.fields.manage }} |
