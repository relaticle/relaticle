---
title: E-Mail-Datenschutz im Arbeitsbereich festlegen
description: Inhaber und Administratoren sperren Adressen und Domains für alle oder schützen Unterhaltungen unter ihnen vor anderen Mitgliedern, in jedem Postfach.
order: 6
updated: "2026-12-05"
related: [help/email-and-calendar/choose-who-sees-your-email, help/workspace/manage-members-and-roles, help/email-and-calendar/connect-your-google-account]
source: 354eb497b839
---

Inhaber und Administratoren listen Adressen und Domains unter **Einstellungen des Arbeitsbereichs**, **E-Mail und Kalender**, **E-Mail-Sichtbarkeit** auf. **Gesperrt** blendet ihre E-Mails und Meetings für alle aus, und **Geschützt** blendet nur Unterhaltungen unter geschützten Adressen aus, für Mitglieder, die nicht daran beteiligt waren.

:::who
{{ fact:roles.can.email.manage }}
:::

::::steps
1. Öffnen Sie **Einstellungen des Arbeitsbereichs**, dann **E-Mail und Kalender**, dann **E-Mail-Sichtbarkeit**.
2. Klicken Sie auf **Adressen hinzufügen**.
3. Geben Sie **E-Mail-Adressen** ein oder Domains unter **Domains**, jeweils mit der Eingabetaste.
4. Schalten Sie **Subdomains einschließen** ein, um beim Hinzufügen von `example.com` auch Adressen wie `user@mail.example.com` abzudecken.
5. Klicken Sie auf **Absenden**. Die neuen Einträge sind **Geschützt**. Um einen auf **Gesperrt** zu setzen, klicken Sie in der Zeile auf seine Stufe und wählen **Gesperrt**.
::::

![Der Tab E-Mail-Sichtbarkeit mit den Tabs Postfächer, E-Mail-Sichtbarkeit und Erstellung von Einträgen links und den zwei Systemstandard-Einträgen als geschützt](/help-assets/email-and-calendar/set-workspace-email-privacy-1.png)

## Geschützt oder Gesperrt

- **Geschützt**: für Mitglieder nur ausgeblendet, wenn jeder Teilnehmer der E-Mail oder jeder Teilnehmer des Meetings geschützt ist. Der Inhaber des Postfachs sieht sie weiterhin, ebenso jede Person, die als Teilnehmer des Meetings eingetragen ist. Eine Unterhaltung, an der auch jemand Ungeschütztes beteiligt ist, bleibt sichtbar.
- **Gesperrt**: für alle ausgeblendet, auch für den Inhaber des Postfachs, wenn diese Adresse auf der E-Mail oder dem Meeting steht.

Eine Person oder ein Unternehmen mit geschützter oder gesperrter Adresse zeigt in den Tabs **E-Mails** und **Meetings** „Hier gibt es nichts anzuzeigen“, auch für Unterhaltungen mit weiteren Beteiligten.

Die eigenen Adressen Ihrer Mitglieder und ihre geschäftlichen Domains sind von Anfang an geschützt. Diese Zeilen lauten **Systemstandard** und gelten immer. **Löschen**, das Papierkorbsymbol in einer Zeile, entfernt einen Eintrag, den Sie hinzugefügt haben.

## Festlegen, welche Einträge die Synchronisierung erstellt

Unter **Erstellung von Einträgen** legt die Auswahl unter **Automatische Erstellung von Einträgen** fest, was passiert, wenn eine synchronisierte E-Mail oder ein Meeting jemanden betrifft, der noch nicht in Ihrem CRM ist:

| Modus | Was erstellt wird |
|---|---|
| **Alle Personen** | Eine Person für jeden, der in E-Mails und Meetings von Mitgliedern vorkommt |
| **Gezielte Erstellung von Personen** | Eine Person nur für jemanden, dem ein Mitglied geschrieben hat oder der in Meetings eines Mitglieds vorkommt |
| **Keine** | Nichts. E-Mails und Meetings werden weiterhin mit Einträgen verknüpft, die Sie selbst anlegen |

**Gezielte Erstellung von Personen** ist als **Empfohlen** markiert und die Einstellung eines neuen Arbeitsbereichs. Sie hält Newsletter und unaufgeforderte Mails aus Ihrem CRM heraus.

**Unternehmenseinträge automatisch erstellen** legt ein Unternehmen aus der E-Mail-Domain einer neuen Person an. Bei **Keine** ist es nicht verfügbar. Klicken Sie auf **Speichern**, um Ihre Wahl zu übernehmen.

## Grenzen und was nicht geht

| Grenze | Details |
|---|---|
| Eingegebene Domains | Ein Wert, der keine Domain ist, wird verworfen, obwohl „E-Mail-Sichtbarkeit aktualisiert.“ erscheint. Prüfen Sie die Liste nach dem Absenden |
| Eingegebene Adressen | Jede muss eine gültige E-Mail-Adresse sein, sonst verhindert „E-Mail-Adressen muss eine gültige E-Mail-Adresse sein.“ das Speichern |
| Nie erstellte Einträge | Die eigenen E-Mail-Domains Ihrer Mitglieder, Freemail-Domains wie gmail.com bei Unternehmen und automatische Absender wie no-reply-Adressen |
| Ein Moduswechsel | Wirkt nur auf E-Mails und Meetings, die danach synchronisiert werden. Bereits erstellte Einträge bleiben |
| Nur ein Postfach | Ein Mitglied blendet Absender nur für sein Postfach mit dessen **Sperrliste nur für dieses Postfach** aus, siehe [Festlegen, wer Ihre E-Mails sieht](/de/help/email-and-calendar/choose-who-sees-your-email) |
