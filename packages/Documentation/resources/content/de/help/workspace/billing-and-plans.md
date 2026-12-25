---
title: Abrechnung und Tarife
description: Relaticle Cloud berechnet pro Arbeitsbereich einen Tarifpreis, egal wie viele Mitglieder. Der Inhaber abonniert unter Abrechnung, in oder nach der Testphase.
order: 3
updated: "2026-12-25"
feature: Billing
related: [help/ai-assistant/ai-credits-and-limits, help/workspace/rename-or-delete-your-workspace]
source: eaf4f468bce3
---

Relaticle Cloud berechnet jedem Arbeitsbereich einen Tarifpreis, egal wie viele Mitglieder er hat. Ihr erster Arbeitsbereich startet mit einer {{ fact:trial.days }}-tägigen Testphase von Cloud Pro, für die Sie keine Karte brauchen.

:::who
{{ fact:roles.can.billing.manage }}
:::

::::steps
1. Klicken Sie oben in der Seitenleiste auf den Namen Ihres Arbeitsbereichs und dann auf **Abrechnung**.
2. Wählen Sie unter **Wählen Sie Ihren Tarif** die Option **Jährlich** oder **Monatlich**.
3. Klicken Sie bei Cloud Pro oder Cloud Scale auf **Jetzt abonnieren** und schließen Sie den Checkout bei Stripe ab.
::::

Andere Mitglieder sehen **Abrechnung** weder im Menü noch in den **Einstellungen des Arbeitsbereichs**. Ein Link dorthin, etwa der, der erscheint, wenn die KI-Credits aufgebraucht sind, zeigt ihnen Tarif und Credits und nennt den Inhaber, der die Abrechnung verwaltet.

## Was jeder Tarif kostet

{{ fact:plans.table }}

Jeder Tarif hat unbegrenzt viele Mitglieder und Einträge. Enterprise vereinbaren Sie mit uns: Klicken Sie auf der Seite Abrechnung auf **Sprechen Sie mit uns**.

## Die Testphase

Die Testphase läuft mit Cloud Pro, {{ fact:trial.credits }} KI-Credits und bis zu {{ fact:trial.mailboxes }} verbundenem Postfach. Die Credits der Testphase werden nicht aufgefüllt. [Sequenzen](/de/help/sequences), Premium-KI-Modelle, die monatlichen Credits des Tarifs und Credit-Pakete werden mit Ihrer ersten Abozahlung freigeschaltet. Wenn Sie während der Testphase abonnieren, wird Ihre Karte erst belastet, wenn die Testphase endet. Bis dahin gelten die Grenzen der Testphase.

Jeder Inhaber bekommt eine Testphase und ein Budget von {{ fact:trial.credits }} KI-Credits, das sich alle seine Arbeitsbereiche teilen. Das Budget gilt für eine Testphase und für jedes Abonnement, das noch nicht belastet wurde. Ein Arbeitsbereich, den Sie danach erstellen, startet nur dann eine eigene Testphase, wenn Sie für einen anderen Arbeitsbereich bezahlen. Sonst zeigt er zuerst die Tarifauswahl, denn Relaticle Cloud hat keinen kostenlosen Tarif.

Endet eine Testphase ohne Abonnement, wird der Arbeitsbereich pausiert. Der Inhaber kann auf der Seite des pausierten Arbeitsbereichs einmal auf **Verlängerung der Testphase anfragen** klicken und bekommt {{ fact:trial.extension_days }} weitere Tage. KI-Credits werden während der Verlängerung nicht aufgefüllt.

Einen pausierten Arbeitsbereich aus der Testphase behalten wir {{ fact:trial.keep_days }} Tage nach der letzten Anmeldung. Meldet sich in dieser Zeit niemand an und wählt niemand einen Tarif, löschen wir ihn mit seinen Einträgen. Vorher schreiben wir dem Inhaber zweimal per E-Mail. Die Tage zählen ab dem Ende der Testphase, wenn sich seitdem niemand angemeldet hat, und ein Arbeitsbereich, der KI-Credits gekauft hat, wird nie auf diese Weise gelöscht.

## Tarif ändern oder kündigen

**Abonnement verwalten** auf der Seite Abrechnung öffnet das Abrechnungsportal. Dort aktualisieren Sie die Zahlungsmethode, laden Rechnungen herunter, ändern den Tarif oder kündigen. Ein gekündigter Tarif bleibt bis zum Ende des bezahlten Zeitraums aktiv, und die Seite Abrechnung bietet bis dahin eine Schaltfläche mit dem Namen des Tarifs, etwa **Cloud Pro behalten**.

Bei einem Tarif, den Relaticle abrechnet, etwa Enterprise, laufen Tarifänderungen über uns. Unter **Abonnement verwalten** bezahlen Sie seine Rechnungen.

## Wenn ein Abonnement ausläuft

Der Arbeitsbereich wird pausiert: Die App, die REST API, der MCP-Server und Rela, der integrierte KI-Assistent, lassen sich nicht nutzen, und auch die E-Mail- und Kalendersynchronisierung pausiert. Ihre Einträge bleiben gespeichert. Der Inhaber öffnet den Arbeitsbereich mit allen Einträgen wieder, indem er auf der Seite des pausierten Arbeitsbereichs auf **Tarif wählen** klickt und abonniert.

## KI-Credits

Die Credits des Tarifs werden jeden Monat an dem Tag aufgefüllt, an dem das Abonnement begann, auch bei jährlichen Tarifen. **Weitere Credits kaufen** auf der Seite Abrechnung fügt ein einmaliges Credit-Paket hinzu. Gekaufte Credits werden nach den monatlichen verbraucht und bleiben bei jedem Auffüllen erhalten. Was eine Nachricht oder ein KI-Text in einer Sequenz kostet, steht unter [KI-Credits und Limits prüfen](/de/help/ai-assistant/ai-credits-and-limits).

## Grenzen und was nicht geht

| Grenze | Details |
|---|---|
| Wer bezahlt | Nur der Inhaber des Arbeitsbereichs abonniert, verlängert eine Testphase, kauft Credits oder öffnet das Abrechnungsportal |
| Testphase | {{ fact:trial.days }} Tage, eine pro Inhaber, oder für einen weiteren Arbeitsbereich, solange Sie für einen anderen bezahlen, dazu eine Verlängerung um {{ fact:trial.extension_days }} Tage nach ihrem Ende |
| Kostenloser Tarif | Keiner. Selbst gehostete Installationen sind stattdessen kostenlos, wie [Self-Hosting](/de/developers/self-hosting) erklärt |
| Pausierter Arbeitsbereich aus der Testphase | Wird nach {{ fact:trial.keep_days }} Tagen ohne Anmeldung gelöscht, außer er hat KI-Credits gekauft |
| Einen Arbeitsbereich löschen | Kündigt sein Abonnement zum Ende des bezahlten Zeitraums. Das Abbrechen der Löschung startet es nicht neu: Wählen Sie die Schaltfläche zum Behalten, solange der bezahlte Zeitraum läuft, oder abonnieren Sie danach erneut |
| Von Relaticle abgerechneter Tarif | Der Arbeitsbereich lässt sich erst löschen, wenn wir den Tarif beenden |
