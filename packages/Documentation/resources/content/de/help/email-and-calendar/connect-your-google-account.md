---
title: Ihr Google-Postfach verbinden
description: Klicken Sie in den Einstellungen des Arbeitsbereichs unter E-Mail und Kalender auf Mit Google verbinden, und Gmail und Kalender erscheinen an Ihren Einträgen.
order: 1
updated: "2026-12-25"
related: [help/email-and-calendar/connect-your-microsoft-account, help/email-and-calendar/choose-who-sees-your-email, help/email-and-calendar/read-and-reply-to-email, help/email-and-calendar/see-meetings-and-link-them-to-records]
source: 7e76453318db
---

Öffnen Sie **Einstellungen des Arbeitsbereichs**, dann **E-Mail und Kalender**, und klicken Sie auf **Mit Google verbinden**. Erlauben Sie den Zugriff, den Google auflistet, und Relaticle importiert das Postfach und seinen Kalender im Hintergrund, während Sie weiterarbeiten.

::::steps
1. Klicken Sie oben in der Seitenleiste auf den Namen des Arbeitsbereichs und wählen Sie **Einstellungen des Arbeitsbereichs**.
2. Öffnen Sie den Tab **E-Mail und Kalender**. Er öffnet sich auf **Postfächer**.
3. Klicken Sie auf **Mit Google verbinden**. Die Seite **E-Mails**, der Tab **E-Mails** eines Eintrags und der Bereich **Meetings** auf **Start** zeigen dieselbe Schaltfläche, bis ein Postfach verbunden ist.
4. Wählen Sie bei Google das Konto aus und erlauben Sie den aufgelisteten Zugriff.
5. Google leitet Sie zurück zu Relaticle. Das Postfach erscheint mit **Synchronisierung läuft** und einem Prozentwert, dann mit **Synchron**, sobald der Import auf dem aktuellen Stand ist.
::::

![Der Tab Postfächer unter E-Mail und Kalender mit einem verbundenen Google-Postfach, markiert als Standard und synchron, über den Schaltflächen zum Verbinden von Google und Microsoft](/help-assets/email-and-calendar/connect-your-google-account-1.png)

## Was Relaticle bei Google anfragt

- **Read your email**, damit Nachrichten an Ihren Einträgen erscheinen.
- **Send email**, damit E-Mails, die Sie in Relaticle schreiben, von Ihrer Adresse gesendet werden.
- **See and change your calendar events**, damit Meetings erscheinen und Ihre Antwort auf eine Einladung Ihren Kalender erreicht.

Der erste Import umfasst das ganze Postfach. Er überspringt Ihre Entwürfe und die Gmail-Kategorien Promotions, Social, Forums und Updates. Nachrichten aus Kontaktformularen, die in den letzten 90 Tagen unter Updates eingegangen sind, werden trotzdem importiert. Danach kommen neue E-Mails und Meetings laufend hinzu.

Was Ihr Arbeitsbereich von jeder E-Mail sieht, folgt der Freigabestufe des Postfachs. Ein neuer Arbeitsbereich beginnt mit **Nur Teilnehmer**. Um weniger zu teilen, ändern Sie die Stufe, sobald das Postfach verbunden ist, wie [Festlegen, wer Ihre E-Mails sieht](/de/help/email-and-calendar/choose-who-sees-your-email) beschreibt. Die Änderung gilt auch für bereits synchronisierte E-Mails.

## Ein verbundenes Postfach verwalten

Klicken Sie auf die Zeile des Postfachs, um seine Einstellungen zu öffnen. Sie haben drei Tabs:

- **Allgemein** enthält **E-Mail-Freigabe**, **Posteingang synchronisieren**, **Gesendete synchronisieren**, **Sendelimit pro Stunde** und **Sendelimit pro Tag**.
- **Sperrliste nur für dieses Postfach** blendet E-Mails von Adressen und Domains nur in diesem Postfach aus.
- **Signaturen** enthält die Signaturen für E-Mails, die Sie von diesem Postfach senden.

Das Menü **Verwalten** am Ende der Zeile bietet **Als Standard festlegen**, **Neu verbinden** und **Postfach trennen**. **Als Standard festlegen** bestimmt, von welchem Postfach der Editor sendet, wenn Sie mehrere haben.

Zeigt die Zeile **Neu verbinden erforderlich**, akzeptiert Google den gespeicherten Zugriff nicht mehr. Klicken Sie im Menü **Verwalten** auf **Neu verbinden** und erlauben Sie den Zugriff erneut.

## Grenzen und was nicht geht

| Grenze | Details |
|---|---|
| Postfächer pro Arbeitsbereich | Ihr Tarif kann sie begrenzen. An der Grenze weichen die Schaltflächen dem Hinweis „Postfachlimit erreicht“ und der Schaltfläche **Upgraden** |
| Senden | **Sendelimit pro Stunde** und **Sendelimit pro Tag** je Postfach. Leer gelassen gelten {{ fact:email.default_hourly_limit }} pro Stunde und {{ fact:email.default_daily_limit }} pro Tag |
| Senden aus Sequenzen | Eine [Sequenz](/de/help/sequences/let-steps-run-without-a-person#wann-e-mails-hinausgehen) zum Nachfassen nutzt höchstens drei Viertel eines Limits, das Sie eingeben. So bleibt Platz für E-Mails, die Sie selbst schreiben |
| Ihr Postfach | Relaticle ändert, beschriftet oder löscht nie Nachrichten bei Google. In Ihrem Kalender ändert es nur Ihre eigene Antwort auf eine Einladung |
| Ein Arbeitsbereich | Das Postfach gehört zu dem Arbeitsbereich, in dem Sie es verbunden haben. Um es in einem anderen Arbeitsbereich zu nutzen, verbinden Sie es auch dort |
| **Postfach trennen** | Beendet die Synchronisierung, löscht den gespeicherten Zugriff und entfernt die Signaturen und die Sperrliste des Postfachs. Relaticle bittet Google außerdem, die Freigabe zu widerrufen, außer das Google-Konto ist noch in einem anderen Arbeitsbereich verbunden |
