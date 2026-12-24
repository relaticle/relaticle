---
title: Eine Sequenz selbst arbeiten lassen
description: Eine Sequenz kann Notizen anlegen, Felder ändern, E-Mails senden oder selbst starten. Ein Inhaber oder Administrator erlaubt das und kann es widerrufen.
order: 5
updated: "2026-12-24"
related: [help/tasks-and-notes/follow-up-with-a-sequence, help/email-and-calendar/connect-your-google-account, help/workspace/manage-members-and-roles]
source: aed15cca7c55
---

Eine Sequenz erstellt Aufgaben für Personen, bis ein Inhaber oder Administrator mehr erlaubt. Öffnen Sie ihre **Einstellungen** und klicken Sie unter **Arbeit ohne Person** auf die Schaltfläche zum Aktivieren der Version, dann kann sie auch Notizen anlegen, Felder ändern und E-Mails senden.

:::who
{{ fact:roles.can.members.manage }} Mitglieder können die Schritte und den Auslöser vorbereiten, und jede Person erlaubt ihr eigenes Postfach.
:::

## Was eine Aktivierung braucht

| Schritt | Was er nach der Aktivierung tut |
|---|---|
| **Notiz** | Fügt dem aufgenommenen Eintrag eine Notiz hinzu |
| **Änderung am Eintrag** | Setzt oder leert Felder an einem Unternehmen, einer Person oder einer Verkaufschance |
| **E-Mail-Entwurf** | Bereitet die E-Mail vor und wartet, bis der Absender genau diese Nachricht genehmigt |
| **Automatische E-Mail** | Sendet die E-Mail ohne weiteren Klick |

Die Schritte **Notiz** und **Änderung am Eintrag** fügen Sie im Editor hinzu. E-Mails legt der Editor als Erinnerungen an. Um eine umzustellen, öffnen Sie die Sequenz, klicken auf **Rela fragen** und sagen "Sende Schritt 2 automatisch" oder "Bereite Schritt 2 als Entwurf vor, den ich genehmige". Rela ist der integrierte KI-Assistent und kann nichts aktivieren.

## Eine Version aktivieren

::::steps
1. Veröffentlichen Sie die Sequenz.
2. Öffnen Sie **Einstellungen** und lesen Sie **Arbeit ohne Person**. Dort stehen jeder Schritt, sein Zeitpunkt, der Text und wer aufgenommen werden kann.
3. Klicken Sie als Inhaber oder Administrator auf **Version aktivieren** mit der Nummer der Version.
4. Sendet die Sequenz E-Mails, klickt jede Person, die für Aufnahmen zuständig ist, auf derselben Seite auf **Mein Postfach erlauben**.
::::

Bis dahin werden diese Schritte angehalten, und nichts wird gesendet. Erinnerungsaufgaben laufen normal weiter. Eine neue Version braucht eine eigene Aktivierung, weil sich ihre Schritte geändert haben können.

Um die Erlaubnis zurückzunehmen, klicken Sie auf **Widerrufen**: Diese Schritte stoppen für jeden Eintrag mit dieser Version. **Nicht mehr erlauben** stoppt nur die E-Mails aus einem Postfach.

## Wie E-Mails gesendet werden

Eine E-Mail geht aus dem Postfach der Person ab, die für die Aufnahme zuständig ist, und zwar an den aktiven Tagen und Uhrzeiten aus **Einstellungen**. Sie enthält einen Abmeldelink. Bei einem Schritt **E-Mail-Entwurf** öffnet der Absender **Empfänger**, liest die Nachricht und klickt auf **Genehmigen und einreihen**.

Ein Schritt wird mit sichtbarem Grund angehalten, wenn eine Prüfung fehlschlägt. Beispiele sind ein getrenntes Postfach, ein fehlender Wert oder eine Adresse, die sich abgemeldet hat. Beheben Sie die Ursache, dann klickt die zuständige Person auf **Erneut prüfen**.

Bestätigt Ihr Mailanbieter eine E-Mail nicht, sendet Relaticle sie nie von selbst noch einmal. Sehen Sie in Ihrem Ordner **Gesendet** nach und markieren Sie sie als gesendet oder senden Sie sie erneut.

## Gesperrte Adressen

Eine Adresse wird gesperrt, wenn sich die Person abmeldet, wenn ihre E-Mail dauerhaft unzustellbar ist oder wenn Sie im Menü **Weitere Aktionen** eines Durchlaufs **Abmeldung vermerken** wählen. Keine Sequenz im Arbeitsbereich sendet dann noch an sie. Eine Erinnerung wird weiterhin zur Aufgabe, mit einem Hinweis.

Klicken Sie unter **Sequenzen** auf **Gesperrte Adressen**, um die Liste zu sehen oder eine Adresse hinzuzufügen. Ein Inhaber oder Administrator kann eine Sperre **aufheben**.

## Mit einem Auslöser starten

Ein Auslöser schlägt einen Eintrag vor, wenn er erstellt wird oder wenn ein Feld mit Einzelauswahl auf einen von Ihnen gewählten Wert wechselt. Zum Beispiel wechselt eine Verkaufschance zu Angebot, und die Sequenz "Nachfassen zum Angebot" schlägt sie vor.

::::steps
1. Klicken Sie im Editor auf der ersten Karte auf **Auslöser hinzufügen**.
2. Wählen Sie **Datensatztyp** und **Ereignis**. Unter **Quellen** legen Sie fest, ob Importe und die Postfach-Synchronisierung mitzählen.
3. Veröffentlichen Sie die Sequenz.
4. Öffnen Sie die Karte als Inhaber oder Administrator noch einmal und klicken Sie auf **Einschalten**.
::::

Jeder Treffer wartet dann unter **Empfänger**, bis jemand auf **Annehmen und starten** oder **Verwerfen** klickt. Wenn Sie dem Auslöser vertrauen, klicken Sie auf **Selbst starten**: Jeder klare Treffer startet ohne Prüfung, und Sie sind für den Durchlauf zuständig. Ein Treffer, der eine Entscheidung braucht, wartet weiterhin.

## Wenn sich ein Wert inzwischen geändert hat

Ein Schritt **Änderung am Eintrag** überschreibt nie einen Wert, den jemand nach dem Start des Durchlaufs bearbeitet hat. Er zeigt den Wert bei der Aufnahme, den Wert jetzt und den Wert, den er setzen würde. Die zuständige Person klickt auf **Änderung anwenden** oder überspringt den Schritt.

## Grenzen und was nicht geht

| Grenze | Details |
|---|---|
| E-Mail | Braucht ein verbundenes [Google](/de/help/email-and-calendar/connect-your-google-account)- oder [Microsoft](/de/help/email-and-calendar/connect-your-microsoft-account)-Postfach, das senden kann |
| E-Mail-Art im Editor | Wird dort angezeigt, aber über Rela, die API oder einen verbundenen KI-Assistenten geändert |
| Anrufe und Aufgaben | Erledigt immer eine Person |
| Auslöser | Nur Einträge, die sich ändern, nachdem der Auslöser an ist. Einträge, die schon passen, werden nie vorgeschlagen |
| Felder für Auslöser | Nur Felder mit Einzelauswahl |
| Filter für Auslöser | Legen Sie über Rela fest. Der Editor kann einen Filter nur entfernen |
| Änderung am Eintrag | Löscht und erstellt nie einen Eintrag |
| Neue Version | Startet nicht aktiviert und mit ausgeschaltetem Auslöser |
| Ein Inhaber oder Administrator geht | Was diese Person aktiviert hat, stoppt, bis ein anderer Inhaber oder Administrator es prüft |
