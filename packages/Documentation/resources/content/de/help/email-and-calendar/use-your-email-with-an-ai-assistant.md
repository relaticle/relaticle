---
title: E-Mails mit einem KI-Assistenten nutzen
description: Rela, der integrierte KI-Assistent, und Claude oder ChatGPT lesen sichtbare E-Mails, speichern Entwürfe und senden. Sie genehmigen oder stoppen jeden Versand.
order: 9
updated: "2026-12-06"
related: [help/email-and-calendar/choose-who-sees-your-email, help/ai-assistant/connect-claude-or-chatgpt, help/ai-assistant/approve-what-the-assistant-changes, help/workspace/manage-members-and-roles]
source: ecf46a08b9df
---

Rela, der integrierte KI-Assistent, liest, entwirft und sendet E-Mails aus Ihrem verbundenen Postfach, und nichts geht hinaus, bevor Sie auf seiner Karte auf **E-Mail senden** klicken. Claude oder ChatGPT erhalten dasselbe, sobald Sie sie mit E-Mail-Zugriff verbinden, und eine E-Mail, die sie senden, wartet mindestens {{ fact:email.assistant_hold_minutes }} Minuten, damit Sie sie abbrechen können.

:::who
Senden: {{ fact:roles.can.email.agent_send }} Jede Rolle kann lesen und Entwürfe speichern.
:::

::::steps
1. Verbinden Sie ein Postfach. Siehe [Ihr Google-Postfach verbinden](/de/help/email-and-calendar/connect-your-google-account).
2. Fragen Sie Rela, zum Beispiel „Was hat Lena zu den Q4-Preisen gesagt?“, „Entwirf eine Antwort, die Donnerstag bestätigt“ oder „Schick Lena die neue Preisliste“.
3. Prüfen Sie bei einem Entwurf die Karte und klicken Sie auf **Genehmigen**. Der Entwurf landet unter **E-Mails** in **Entwürfe**.
4. Prüfen Sie beim Senden die Karte: das Postfach, jeden Empfänger, den Betreff, die Nachricht und Ihre Signatur. Klicken Sie auf **E-Mail senden** oder **Nicht senden**.
5. „E-Mail eingeplant“ erscheint mit **Rückgängig** für {{ fact:email.undo_seconds }} Sekunden. Dann wird sie von Ihrem eigenen Postfach gesendet, sobald Ihre Sendelimits es erlauben.
::::

Jede E-Mail erhält eine eigene Karte und erfordert einen eigenen Klick. Schlägt Rela eine E-Mail zusammen mit anderen Änderungen vor, speichert die Genehmigung des Plans die anderen Änderungen, und die E-Mail wartet auf ihrer Karte auf Sie. Das Tastenkürzel sendet nie eine E-Mail. Dasselbe gilt, wenn Sie einen gespeicherten Entwurf senden, eine E-Mail abbrechen, neu terminieren oder eine fehlgeschlagene erneut senden.

## Claude oder ChatGPT mit E-Mail-Zugriff verbinden

1. Ist der Assistent bereits ohne E-Mail-Zugriff verbunden, öffnen Sie **Zugriffstoken** über das Menü Ihres Avatars, suchen ihn unter **KI-Konnektoren** und klicken auf **Widerrufen**.
2. Fügen Sie Relaticle dem Assistenten erneut hinzu, wie [Claude oder ChatGPT mit Relaticle verbinden](/de/help/ai-assistant/connect-claude-or-chatgpt) beschreibt.
3. Wählen Sie auf der Zustimmungsseite den Arbeitsbereich und lesen Sie, was der Assistent tun darf. Ihre Rolle bestimmt die Liste: **E-Mails lesen, die Sie in diesem Arbeitsbereich sehen können**, **E-Mail-Entwürfe speichern, die Sie prüfen können** und **E-Mails in Ihrem Namen senden, nach einer Wartezeit, die Sie abbrechen können**.
4. Klicken Sie auf **Autorisieren**.

Ein Konnektor erhält alles auf dieser Liste. Um einem Assistenten weniger zu geben, nutzen Sie ein Zugriffstoken: Markieren Sie beim Erstellen **E-Mails lesen**, **E-Mails entwerfen** oder **E-Mails senden**, oder klicken Sie später auf das Symbol **Berechtigungen** eines Tokens, um sie zu ändern.

Sendet ein verbundener Assistent, erhalten Sie eine Benachrichtigung wie „Claude hat eine E-Mail eingeplant“ mit Betreff und Empfängern. Klicken Sie dort auf **Senden abbrechen** oder brechen Sie unter **E-Mails**, **Postausgang** ab. Sie wird frühestens {{ fact:email.assistant_hold_minutes }} Minuten später gesendet, von einem Postfach, das Sie selbst verbunden haben, nie von dem eines anderen Mitglieds.

## Was der Assistent lesen kann

| Freigabestufe | Was der Assistent erhält |
|---|---|
| Ihre eigenen E-Mails | Alles, auch BCC-Empfänger, außer eine Sperrliste blendet sie aus |
| **Vollzugriff** | Absender, An- und CC-Empfänger, Betreff, Nachrichtentext und die Namen der Anhänge |
| **Betreffzeile und Teilnehmer** | Absender, An-Empfänger, Betreff und Uhrzeit |
| **Nur Teilnehmer** | Absender, An-Empfänger und Uhrzeit |
| **Privat** | Nichts, außer der Inhaber teilt die E-Mail namentlich mit Ihnen |

Ihre eigenen Entwürfe und die E-Mails, die bei Ihnen auf den Versand warten, erscheinen ebenfalls. Interne Unterhaltungen anderer Mitglieder bleiben verborgen, und eine Abfrage der E-Mails eines geschützten oder gesperrten Unternehmens oder einer solchen Person liefert für diesen Eintrag nichts. Zeigt eine E-Mail weniger, als Sie brauchen, lesen Sie [Zugriff auf eine E-Mail eines Mitglieds anfragen](/de/help/email-and-calendar/request-access-to-an-email).

## Grenzen und was nicht geht

| Grenze | Details |
|---|---|
| Empfänger | Bis zu {{ fact:mcp.email_max_recipients }} pro E-Mail über An, CC und BCC |
| Nachricht, die er schreibt | Bis zu {{ fact:email.assistant_max_body }} Zeichen, als reiner Text oder Markdown. Keine Bilder und keine Anhänge. Ihre Standardsignatur wird angefügt, außer er lässt sie weg |
| Nachricht, die er liest | Nach {{ fact:email.assistant_body_limit }} Zeichen abgeschnitten, und der Assistent erfährt das. Den Inhalt eines Anhangs liest er nie |
| Wartezeit | Mindestens {{ fact:email.assistant_hold_minutes }} Minuten für Claude, ChatGPT oder einen anderen verbundenen Assistenten. Rela hat keine, weil Sie jede E-Mail auf ihrer Karte genehmigen |
| Wartende E-Mails | Die Assistenten, die Sie verbinden, teilen sich ein Kontingent von {{ fact:mcp.email_max_due }} Ihrer E-Mails, die in den nächsten {{ fact:mcp.email_due_window_hours }} Stunden fällig sind. Darüber hinaus wird der Assistent gebeten zu warten |
| Rollenwechsel | Werden Sie vor dem Fälligkeitszeitpunkt einer wartenden E-Mail zum Betrachter, wird sie nicht gesendet |
| Abschalten | **Widerrufen** Sie einen Konnektor oder löschen Sie das Token. Eine noch wartende E-Mail wird nicht gesendet: Sie liegt im **Postausgang** unter **Fehlgeschlagen**, und **Wiederholen** sendet sie in Ihrem Namen. Entfernen Sie bei einem Token das Häkchen **E-Mails senden**, stoppt das auch bereits eingeplante E-Mails: Sie schlagen mit einem Grund fehl, statt gesendet zu werden |

E-Mail-Text stammt von externen Absendern, und ein Assistent handelt nach dem, was er liest. Geben Sie das Senden nur einem Assistenten, dem Sie vertrauen, und brechen Sie alles ab, worum Sie nicht gebeten haben.
