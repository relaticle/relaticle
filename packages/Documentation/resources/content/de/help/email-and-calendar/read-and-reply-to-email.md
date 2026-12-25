---
title: E-Mails an einem Eintrag lesen und beantworten
description: Lesen Sie im Tab E-Mails eines Unternehmens, einer Person oder Verkaufschance die sichtbaren E-Mails. Antworten Sie, leiten Sie weiter oder schreiben Sie neu.
order: 3
updated: "2026-12-25"
related: [help/email-and-calendar/connect-your-google-account, help/email-and-calendar/send-email-to-many-people, help/email-and-calendar/choose-who-sees-your-email, help/email-and-calendar/request-access-to-an-email]
source: 8f213fc99d1e
---

Öffnen Sie ein Unternehmen, eine Person oder eine Verkaufschance und klicken Sie auf den Tab **E-Mails**, um die synchronisierten Unterhaltungen zu lesen, soweit die Freigabestufe jedes Postfachs es erlaubt. Öffnen Sie eine E-Mail und klicken Sie auf **Antworten**, **Allen antworten** oder **Weiterleiten**, oder schreiben Sie mit **E-Mail verfassen** oben im Eintrag eine neue.

::::steps
1. Öffnen Sie den Eintrag und klicken Sie auf den Tab **E-Mails**. **E-Mails suchen…** grenzt die Liste ein.
2. Klicken Sie auf eine Zeile, um die E-Mail zu öffnen. Die Ansicht zeigt Absender und Empfänger, dazu Nachricht und Anhänge, wenn Ihr Zugriff es erlaubt.
3. Klicken Sie auf **Antworten**, **Allen antworten** oder **Weiterleiten**.
4. Schreiben Sie Ihre Nachricht und klicken Sie auf **E-Mail senden**. „E-Mail eingeplant“ erscheint mit **Rückgängig** für {{ fact:email.undo_seconds }} Sekunden, dann wird sie von Ihrem Postfach gesendet, sobald Ihre Sendelimits es erlauben.
::::

![Der Tab E-Mails einer Person mit vier Unterhaltungen, zwei vollständig sichtbar und zwei aus dem Postfach eines Mitglieds mit einer Schaltfläche zum Anfragen von Zugriff](/help-assets/email-and-calendar/read-and-reply-to-email-1.png)

## Was eine Zeile zeigt

Jede Zeile zeigt den Betreff, die Teilnehmer, die erste Zeile und das Postfach, über das sie kam, als **über** und einen Namen. Relaticle ordnet eine E-Mail einer Person zu, deren E-Mail-Adresse darauf steht, und einem Unternehmen, dessen Domain darauf steht.

Eine Zeile aus dem Postfach eines anderen Mitglieds zeigt nur, was dieses Mitglied teilt. Ein ausgeblendeter Betreff lautet **(Betreff ausgeblendet)**, und **Zugriff bei [Name] anfragen** bittet das Mitglied um mehr. Siehe [Zugriff auf eine E-Mail eines Mitglieds anfragen](/de/help/email-and-calendar/request-access-to-an-email).

Bei Ihren eigenen E-Mails bietet die Ansicht außerdem **Freigabe**, womit Sie festlegen, wer diese eine E-Mail sieht, und **Unterhaltung zusammenfassen**, das eine KI-Zusammenfassung schreibt, wenn Sie die Nachricht sehen können.

## Eine neue E-Mail schreiben

Klicken Sie im Tab **E-Mails** auf **Verfassen** oder oben im Eintrag auf **E-Mail verfassen**. **An** beginnt mit der E-Mail-Adresse der Person. Bei einem Unternehmen ist es eine Person dieses Unternehmens, bei einer Verkaufschance ihr **Ansprechpartner**. Gibt es keine, bleibt das Feld leer.

- **Von** wählt das verbundene Postfach, von dem gesendet wird. **CC** und **BCC** blenden ihre Felder ein.
- **Variable einfügen** fügt einen Platzhalter ein: **Full name**, **Company**, **Phone number**, **Job title**, **LinkedIn** oder **Today's date**.
- **Dateien anhängen**, **Signatur** und **Vorlage verwenden** stehen unter der Nachricht.

Schließen Sie den Editor vor dem Senden, wird die Nachricht als Entwurf gespeichert. Ohne verbundenes Postfach öffnet **E-Mail verfassen** den Tab **E-Mail und Kalender**, damit Sie eines verbinden.

## Eine Signatur hinzufügen

Klicken Sie im Editor auf **Signatur**, dann auf **Neue Signatur**. Füllen Sie **Name der Signatur** und **Signatur** aus, und schalten Sie **Als meine Standardsignatur verwenden** ein, um sie jeder E-Mail von diesem Postfach hinzuzufügen. Der Tab **Signaturen** des Postfachs unter **Einstellungen des Arbeitsbereichs** listet und bearbeitet sie ebenfalls.

## Verfolgen, was Sie gesendet haben

**E-Mails** in der Seitenleiste hat drei Tabs für Ihre eigenen ausgehenden E-Mails:

- **Entwürfe**: Nachrichten, die Sie vor dem Senden geschlossen haben. **Weiterschreiben** öffnet eine wieder.
- **Postausgang**: E-Mails, die auf den Versand warten, unter **Eingeplant**, **Terminiert**, **Wird gesendet**, **Fehlgeschlagen** und **In den letzten 24 Stunden gesendet**. **Abbrechen** stoppt eine eingeplante E-Mail, **Neu terminieren** ändert ihre Zeit unter **Senden um**, und **Wiederholen** sendet eine fehlgeschlagene erneut. E-Mails, die eine [Sequenz](/de/help/sequences/let-steps-run-without-a-person) aus Ihrem Postfach sendet, warten ebenfalls hier. Brechen Sie eine davon ab, pausiert die Sequenz für diese Person.
- **Vorlagen**: gespeicherte Nachrichten zum Wiederverwenden.

Zeigt der Editor „Relaticle kann von diesem Postfach noch nicht senden.“, wurde das Postfach ohne Sendezugriff verbunden. Klicken Sie auf **Berechtigung erteilen** und erlauben Sie es bei Google oder Microsoft.

## Grenzen und was nicht geht

| Grenze | Details |
|---|---|
| Betreff | Pflichtfeld, bis zu {{ fact:email.subject_max_length }} Zeichen |
| Nachricht | Pflichtfeld. Wer eine leere sendet, sieht „Schreiben Sie vor dem Senden eine Nachricht.“ |
| Anhänge | Jede Datei bis zu {{ fact:email.max_attachment_size }}, alle zusammen bis zu {{ fact:email.max_attachments_total }}. Ein Microsoft-Postfach erlaubt weniger, siehe [Ihr Microsoft-Postfach verbinden](/de/help/email-and-calendar/connect-your-microsoft-account#grenzen-und-was-nicht-geht) |
| Rückgängig | {{ fact:email.undo_seconds }} Sekunden nach **E-Mail senden**. Danach stoppt **Abbrechen** im **Postausgang** die E-Mail, solange sie noch wartet |
| Postausgang | Bis zu {{ fact:email.max_queued }} Ihrer E-Mails können gleichzeitig auf den Versand warten, terminierte eingeschlossen. Darüber hinaus zeigt das Senden „Die E-Mail konnte nicht eingeplant werden“ |
| **Name der Signatur** | Bis zu {{ fact:email.signature_name_max_length }} Zeichen |
| E-Mails anderer Mitglieder | Nur in der Stufe, die sie teilen. Von einem Postfach, das nicht Ihnen gehört, können Sie nicht antworten |
