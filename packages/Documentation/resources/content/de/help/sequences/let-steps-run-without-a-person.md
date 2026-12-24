---
title: Schritte ohne Person laufen lassen
description: Eine Sequenz kann selbst E-Mails senden, Notizen anlegen oder Felder ändern. Ein Inhaber oder Administrator erlaubt jede Version und kann das widerrufen.
order: 4
updated: "2026-12-24"
related: [help/sequences/work-through-the-steps, help/email-and-calendar/connect-your-google-account, help/workspace/manage-members-and-roles]
source: 58caed9b6e94
---

Veröffentlichen Sie die Sequenz, öffnen Sie ihre **Einstellungen** und klicken Sie unter **Arbeit ohne Person** auf **Version 1 aktivieren**. Bis dahin werden diese Schritte angehalten, und nichts wird gesendet.

:::who
{{ fact:roles.can.members.manage }} Mitglieder können die Schritte vorbereiten, und jede Person erlaubt ihr eigenes Postfach.
:::

## Was eine Aktivierung braucht

| Schritt | Was er nach der Aktivierung tut |
|---|---|
| **Notiz** | Fügt dem aufgenommenen Eintrag eine Notiz hinzu |
| **Änderung am Eintrag** | Setzt oder leert Felder an einem Unternehmen, einer Person oder einer Verkaufschance |
| E-Mail mit **Entwurf zur Prüfung** | Bereitet die E-Mail vor und wartet, bis der Absender genau diese Nachricht genehmigt |
| E-Mail mit **Automatisch senden** | Sendet die E-Mail ohne weiteren Klick |

Das wählen Sie für jeden E-Mail-Schritt im Editor unter **Bei Fälligkeit**. Jede E-Mail startet mit **Person erinnern**.

## Eine Version aktivieren

::::steps
1. Veröffentlichen Sie die Sequenz.
2. Öffnen Sie **Einstellungen** und lesen Sie **Arbeit ohne Person**. Dort stehen jeder Schritt, sein Zeitpunkt, der Text und wer aufgenommen werden kann.
3. Klicken Sie als Inhaber oder Administrator auf **Version 1 aktivieren**. Die Zahl ist die Version, die Sie veröffentlicht haben.
4. Sendet die Sequenz E-Mails, klickt jede Person, die für Aufnahmen zuständig ist, auf derselben Seite auf **Mein Postfach erlauben**.
::::

Erinnerungsaufgaben laufen in der Zwischenzeit normal weiter. Eine neue Version braucht eine eigene Aktivierung, weil sich ihre Schritte geändert haben können.

Um die Erlaubnis zurückzunehmen, klicken Sie auf **Widerrufen**: Diese Schritte stoppen für jeden Eintrag mit dieser Version. **Nicht mehr erlauben** stoppt nur die E-Mails aus einem Postfach.

## Wie E-Mails gesendet werden

Eine E-Mail geht aus dem Postfach der Person ab, die für die Aufnahme zuständig ist, und zwar an den aktiven Tagen und Uhrzeiten aus **Einstellungen**. Sie enthält einen Abmeldelink, und Mail-Apps, die das unterstützen, zeigen ihre eigene Schaltfläche zum Abmelden.

Bei einem Schritt mit **Entwurf zur Prüfung** öffnet der Absender **Empfänger**, liest die Nachricht und klickt auf **Genehmigen und einreihen**.

Ein Schritt wird mit sichtbarem Grund angehalten, wenn eine Prüfung fehlschlägt. Beispiele sind ein getrenntes Postfach, ein fehlender Wert oder eine Adresse, die sich abgemeldet hat. Beheben Sie die Ursache, dann klickt die zuständige Person auf **Erneut prüfen**.

Bestätigt Ihr Mailanbieter eine E-Mail nicht, sendet Relaticle sie nie von selbst noch einmal. Sehen Sie in Ihrem Ordner **Gesendet** nach und markieren Sie sie als gesendet oder senden Sie sie erneut.

## Gesperrte Adressen

Keine Sequenz im Arbeitsbereich sendet an eine gesperrte Adresse. Eine Erinnerung dafür wird weiterhin zur Aufgabe, mit einem Hinweis.

| Grund | Lässt sich die Sperre aufheben? |
|---|---|
| Die Person hat auf den Abmeldelink geklickt | Nein |
| Sie haben im Menü **Weitere Aktionen** eines Durchlaufs **Abmeldung vermerken** gewählt | Ja, durch einen Inhaber oder Administrator |
| Eine E-Mail an die Person war dauerhaft unzustellbar | Ja, durch einen Inhaber oder Administrator |

Klicken Sie unter **Sequenzen** auf **Gesperrte Adressen**, um die Liste zu sehen, eine Adresse hinzuzufügen oder eine mit **Aufheben** freizugeben.

## Wenn sich ein Wert inzwischen geändert hat

Ein Schritt **Änderung am Eintrag** überschreibt nie einen Wert, den jemand nach dem Start des Durchlaufs bearbeitet hat. Er zeigt den Wert bei der Aufnahme, den Wert jetzt und den Wert, den er setzen würde. Die zuständige Person klickt auf **Änderung anwenden** oder überspringt den Schritt.

## Grenzen und was nicht geht

| Grenze | Details |
|---|---|
| E-Mail | Braucht ein verbundenes [Google](/de/help/email-and-calendar/connect-your-google-account)- oder [Microsoft](/de/help/email-and-calendar/connect-your-microsoft-account)-Postfach, das senden kann |
| Anrufe und Aufgaben | Erledigt immer eine Person |
| Änderung am Eintrag | Löscht und erstellt nie einen Eintrag |
| Rela und verbundene KI-Assistenten | Können diese Schritte vorbereiten, aber nicht aktivieren |
| Ein Inhaber oder Administrator geht | Was diese Person aktiviert hat, stoppt, bis ein anderer Inhaber oder Administrator es prüft |
