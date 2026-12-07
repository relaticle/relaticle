---
title: Eine E-Mail an viele Personen senden
description: Wählen Sie Personen oder Unternehmen, klicken Sie auf E-Mail senden und schreiben Sie eine Nachricht. Jede Person erhält eine eigene Kopie mit ihren Daten.
order: 4
updated: "2026-12-06"
related: [help/email-and-calendar/read-and-reply-to-email, help/email-and-calendar/connect-your-google-account, help/records/people-records]
source: 8987434b1d26
---

Markieren Sie Personen oder Unternehmen in ihrer Liste und klicken Sie auf **E-Mail senden**, um eine Nachricht zu schreiben, die an jede Person einzeln geht. Bis zu {{ fact:email.max_queued }} Ihrer E-Mails können gleichzeitig warten und gehen mit höchstens {{ fact:email.default_hourly_limit }} pro Stunde und {{ fact:email.default_daily_limit }} pro Tag hinaus, sofern Sie die Limits nicht geändert haben.

::::steps
1. Öffnen Sie **Personen** oder **Unternehmen**.
2. Markieren Sie die Einträge, die Sie erreichen möchten.
3. Klicken Sie in der erscheinenden Leiste auf **E-Mail senden**. Wählen Sie Unternehmen, geht die E-Mail an die Personen dieser Unternehmen.
4. Der Editor öffnet sich als **Neue Massen-E-Mail** mit den aufgelisteten Empfängern. **Empfänger hinzufügen** fügt weitere hinzu.
5. Schreiben Sie den **Betreff** und die Nachricht. **Variable einfügen** fügt einen Platzhalter wie **Full name** oder **Company** ein, der für jede Person ausgefüllt wird.
6. Klicken Sie auf **E-Mails senden**. Die Schaltfläche zeigt, wie viele hinausgehen, und „Massen-E-Mail eingeplant“ bestätigt es.
::::

Niemand sieht die anderen Empfänger. **E-Mail senden** erscheint in der Leiste, sobald Sie ein verbundenes Postfach haben, das senden darf.

Sie können auch mit einer neuen E-Mail beginnen: Schalten Sie im Editor **Massenversand** ein und fügen Sie dort Empfänger hinzu.

## Eine Nachricht als Vorlage wiederverwenden

Schreiben Sie die Nachricht und klicken Sie im Editor auf **Vorlage verwenden** und **Als Vorlage speichern**. Füllen Sie **Vorlagenname** aus und schalten Sie **Mit Arbeitsbereich teilen** ein, damit alle sie nutzen können. **Vorlagen** unter **E-Mails** listet sie auf, und **Neue Vorlage** schreibt eine von Grund auf.

## Den Versand verfolgen

Eine Massen-E-Mail wartet in Ihrem Postausgang und geht hinaus, wie die Sendelimits es erlauben. Ein großer Massenversand kann deshalb Stunden dauern. Öffnen Sie **E-Mails**, dann **Postausgang**, um sie zu verfolgen. Markieren Sie E-Mails und klicken Sie auf **Ausgewählte abbrechen**, um zu stoppen, was noch nicht hinausging. Um die Limits zu ändern, klicken Sie unter **Einstellungen des Arbeitsbereichs**, **E-Mail und Kalender** auf das Postfach und setzen Sie sie unter **Allgemein**. Ein leeres Limit nutzt den Standardwert.

## Grenzen und was nicht geht

| Grenze | Details |
|---|---|
| Wer sie erhält | Die erste E-Mail-Adresse jeder Person, einmal pro Adresse. Personen ohne Adresse werden übersprungen, und „Einige Empfänger übersprungen“ nennt die Anzahl |
| Niemand zum Senden | „Keine gültigen Empfänger“ erscheint, wenn keine der ausgewählten Personen eine E-Mail-Adresse hat |
| Senderate | {{ fact:email.default_hourly_limit }} pro Stunde und {{ fact:email.default_daily_limit }} pro Tag je Postfach, sofern Sie keine eigenen setzen |
| Größe eines Versands | Bis zu {{ fact:email.max_queued }} Ihrer E-Mails können gleichzeitig im Postausgang warten. Eine Massen-E-Mail, die darüber hinausginge, wird gar nicht eingeplant, und „Die E-Mail konnte nicht eingeplant werden“ nennt den Grund |
| Anhänge | Für jede Kopie gleich. Jede Datei bis zu {{ fact:email.max_attachment_size }}, alle zusammen bis zu {{ fact:email.max_attachments_total }}. Ein Microsoft-Postfach erlaubt weniger, siehe [Ihr Microsoft-Postfach verbinden](/de/help/email-and-calendar/connect-your-microsoft-account#grenzen-und-was-nicht-geht) |
| Betreff | Pflichtfeld, bis zu {{ fact:email.subject_max_length }} Zeichen |
| **Vorlagenname** | Bis zu {{ fact:email.template_name_max_length }} Zeichen |
| Rückgängig | Eine Massen-E-Mail lässt sich nicht rückgängig machen. Brechen Sie im **Postausgang** ab, was noch eingeplant ist |
