---
title: Ihr Microsoft-Postfach verbinden
description: Klicken Sie in den Einstellungen des Arbeitsbereichs unter E-Mail und Kalender auf Mit Microsoft verbinden. Outlook-Mails und Kalender erscheinen an Einträgen.
order: 2
updated: "2026-12-25"
related: [help/email-and-calendar/connect-your-google-account, help/email-and-calendar/choose-who-sees-your-email, help/email-and-calendar/read-and-reply-to-email, help/email-and-calendar/see-meetings-and-link-them-to-records]
source: 6789dd7b101e
---

Öffnen Sie **Einstellungen des Arbeitsbereichs**, dann **E-Mail und Kalender**, und klicken Sie auf **Mit Microsoft verbinden**. Melden Sie sich bei Microsoft an und akzeptieren Sie den aufgelisteten Zugriff, und Relaticle importiert das Outlook- oder Microsoft-365-Postfach und seinen Kalender im Hintergrund.

::::steps
1. Klicken Sie oben in der Seitenleiste auf den Namen des Arbeitsbereichs und wählen Sie **Einstellungen des Arbeitsbereichs**.
2. Öffnen Sie den Tab **E-Mail und Kalender**. Er öffnet sich auf **Postfächer**.
3. Klicken Sie auf **Mit Microsoft verbinden**. Die Seite **E-Mails**, der Tab **E-Mails** eines Eintrags und der Bereich **Meetings** auf **Start** zeigen dieselbe Schaltfläche, bis ein Postfach verbunden ist.
4. Melden Sie sich bei Microsoft an und akzeptieren Sie den aufgelisteten Zugriff.
5. Microsoft leitet Sie zurück zu Relaticle. Das Postfach erscheint mit **Synchronisierung läuft** und einem Prozentwert, dann mit **Synchron**, sobald der Import auf dem aktuellen Stand ist.
::::

![Der Tab Postfächer unter E-Mail und Kalender mit einem verbundenen Microsoft-Postfach, markiert als Standard und synchron, über den Schaltflächen zum Verbinden von Google und Microsoft](/help-assets/email-and-calendar/connect-your-microsoft-account-1.png)

Bei einer selbst gehosteten Installation erscheint die Schaltfläche, sobald der Microsoft-Client konfiguriert ist. Der Bereich [Self-Hosting](/de/developers/self-hosting) listet die Einstellungen auf.

## Was Relaticle bei Microsoft anfragt

- **Read your mail**, damit Nachrichten an Ihren Einträgen erscheinen.
- **Send mail as you**, damit E-Mails, die Sie in Relaticle schreiben, von Ihrer Adresse gesendet werden.
- **Read and update your calendar**, damit Meetings erscheinen und Ihre Antwort auf eine Einladung Ihren Kalender erreicht.
- **Read your profile**, damit Relaticle weiß, welche Adresse verbunden wurde.
- **Keep this access**, damit die Synchronisierung weiterläuft, während Sie bei Microsoft abgemeldet sind.

## Welche Ordner synchronisiert werden

Jeder Mail-Ordner wird synchronisiert, auch Ordner in Ihrem Posteingang und Ordner, in die eine Regel Mails verschiebt. Relaticle lässt die Ordner Drafts, Junk Email, Deleted Items, Outbox, Clutter, Conversation History und Sync Issues aus, samt allen Ordnern darin.

Was Ihr Arbeitsbereich von jeder E-Mail sieht, folgt der Freigabestufe des Postfachs, die in einem neuen Arbeitsbereich mit **Nur Teilnehmer** beginnt. Um weniger zu teilen, ändern Sie die Stufe, sobald das Postfach verbunden ist, wie [Festlegen, wer Ihre E-Mails sieht](/de/help/email-and-calendar/choose-who-sees-your-email) beschreibt. Die Änderung gilt auch für bereits synchronisierte E-Mails.

Ein Microsoft-Postfach hat dieselben Einstellungen und dasselbe Menü **Verwalten** wie ein Google-Postfach. Siehe [Ein verbundenes Postfach verwalten](/de/help/email-and-calendar/connect-your-google-account#ein-verbundenes-postfach-verwalten).

## Wenn Microsoft eine Administratorfreigabe verlangt

Manche Organisationen lassen nur Administratoren eine neue App freigeben. Bitten Sie Ihre Microsoft-365-Administration, Relaticle freizugeben, und verbinden Sie dann erneut. Zeigt die Zeile später **Neu verbinden erforderlich**, klicken Sie im Menü **Verwalten** auf **Neu verbinden** und akzeptieren Sie den Zugriff erneut.

## Grenzen und was nicht geht

| Grenze | Details |
|---|---|
| Postfächer pro Arbeitsbereich | Ihr Tarif kann sie begrenzen. An der Grenze weichen die Schaltflächen dem Hinweis „Postfachlimit erreicht“ und der Schaltfläche **Upgraden** |
| Gesendete Anhänge | Jede Datei unter {{ fact:email.microsoft_max_attachment_size }}, und die Summe wird kleiner, je länger die Nachricht ist. Eine größere E-Mail wird beim Senden abgelehnt |
| Senden | **Sendelimit pro Stunde** und **Sendelimit pro Tag** je Postfach. Leer gelassen gelten {{ fact:email.default_hourly_limit }} pro Stunde und {{ fact:email.default_daily_limit }} pro Tag |
| Senden aus Sequenzen | Eine [Sequenz](/de/help/sequences/let-steps-run-without-a-person#wann-e-mails-hinausgehen) zum Nachfassen nutzt höchstens drei Viertel eines Limits, das Sie eingeben. So bleibt Platz für E-Mails, die Sie selbst schreiben |
| Ihr Postfach | Relaticle ändert, verschiebt oder löscht nie Nachrichten bei Microsoft. In Ihrem Kalender ändert es nur Ihre eigene Antwort auf eine Einladung |
| Ein Arbeitsbereich | Das Postfach gehört zu dem Arbeitsbereich, in dem Sie es verbunden haben. Um es in einem anderen Arbeitsbereich zu nutzen, verbinden Sie es auch dort |
| **Postfach trennen** | Beendet die Synchronisierung und löscht den gespeicherten Zugriff. Microsoft führt Relaticle weiter unter den freigegebenen Apps, also entfernen Sie es in den Einstellungen Ihres Microsoft-Kontos, um die Freigabe zu beenden |
