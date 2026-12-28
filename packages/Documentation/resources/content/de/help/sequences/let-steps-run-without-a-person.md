---
title: Schritte ohne Person laufen lassen
description: Eine Sequenz kann selbst E-Mails senden, Notizen anlegen oder Felder ändern. Ein Inhaber oder Administrator erlaubt jede Version und kann das widerrufen.
order: 4
updated: "2026-12-25"
related: [help/sequences/create-a-sequence, help/sequences/enroll-people-in-a-sequence, help/email-and-calendar/connect-your-google-account]
source: 783e2df572ad
---

Veröffentlichen Sie die Sequenz, schalten Sie sie ein, öffnen Sie dann ihre **Einstellungen** und klicken Sie unter **Arbeit ohne Person** auf **Version 1 aktivieren**. Bis dahin werden diese Schritte angehalten, und nichts wird gesendet.

:::who
{{ fact:roles.can.members.manage }} Mitglieder können die Schritte vorbereiten, und jede Person erlaubt ihr eigenes Postfach.
:::

## Was aktiviert werden muss

| Schritt | Was er nach der Aktivierung tut |
|---|---|
| **Notiz** | Fügt dem aufgenommenen Eintrag eine Notiz hinzu |
| **Änderung am Eintrag** | Setzt oder leert Felder an einem Unternehmen, einer Person oder einer Verkaufschance |
| E-Mail mit **Entwurf zur Prüfung** | Bereitet die E-Mail vor und wartet, bis der Absender genau diese Nachricht genehmigt |
| E-Mail mit **Automatisch senden** | Sendet die E-Mail ohne weiteren Klick. Diese E-Mail kann keinen [KI-Text](/de/help/sequences/create-a-sequence#ki-einen-teil-der-e-mail-schreiben-lassen) enthalten |

Das wählen Sie für jeden E-Mail-Schritt im Editor unter **Bei Fälligkeit**. Jede E-Mail startet mit **Person erinnern**.

## Eine Version aktivieren

::::steps
1. Klicken Sie auf **Veröffentlichen**, dann auf **Einschalten**.
2. Öffnen Sie **Einstellungen** und lesen Sie **Arbeit ohne Person**. Dort stehen jeder Schritt, sein Zeitpunkt, der Text und wer aufgenommen werden kann.
3. Klicken Sie als Inhaber oder Administrator auf **Version 1 aktivieren**. Die Zahl ist die Version, die Sie veröffentlicht haben.
4. Sendet die Sequenz E-Mails, klickt jede Person, deren Postfach sie nutzt, unter **Sendende Postfächer** auf **Mein Postfach erlauben**.
::::

Schalten Sie die Sequenz ein, bevor Sie sie aktivieren. Eine Aktivierung gilt nur für das, was geprüft wurde. War die Sequenz dabei ausgeschaltet, brauchen Sie nach dem Einschalten eine zweite Aktivierung. Dasselbe gilt, wenn später jemand ein Postfach mit dem Arbeitsbereich verbindet.

Erinnerungsaufgaben laufen in der Zwischenzeit normal weiter. Eine neue Version braucht eine eigene Aktivierung, weil sich ihre Schritte geändert haben können.

Um die Aktivierung zurückzunehmen, klicken Sie auf **Widerrufen**: Diese Schritte stoppen für jeden Eintrag mit dieser Version.

## Ein Postfach erlauben

Eine E-Mail geht aus dem Postfach hinaus, das bei der Aufnahme der Person unter **Senden von** gewählt wurde. Die Person, der dieses Postfach gehört, erlaubt es, und zwar nur für diese Sequenz.

Ein Teammitglied kann um Ihr Postfach bitten. Die Frage wartet in Ihrem **Posteingang** unter **Anfragen**. Klicken Sie auf **Erlauben**, sind Sie für die Personen zuständig, die aus Ihrem Postfach aufgenommen werden, mit ihren Antworten, Entwürfen und Aufgaben.

Um das zurückzunehmen, klicken Sie in den **Einstellungen** auf **Nicht mehr erlauben**. Können Sie die Sequenz nicht bearbeiten, finden Sie **Nicht mehr erlauben** auf der Seite **Sequenzen**. Auch ein Inhaber oder Administrator kann es beenden.

## Was jede E-Mail enthält

Öffnen Sie **Einstellungen** und sehen Sie unter **E-Mails** nach. Klicken Sie nach einer Änderung auf **Veröffentlichen**.

| Einstellung | Was sie bewirkt |
|---|---|
| **Eine Unterhaltung** | Anfangs an. Jede spätere E-Mail antwortet auf die vorige, mit „Re:“ und dem ersten Betreff. Schalten Sie sie aus, um jeder E-Mail einen eigenen Betreff zu geben |
| **Signatur** | Anfangs an. Fügt die Standard-[Signatur](/de/help/email-and-calendar/read-and-reply-to-email#eine-signatur-hinzufügen) des Postfachs hinzu, das sendet |
| **Abmeldelink** | Vier Texte zur Auswahl, zum Beispiel „Abbestellen“ oder „Nicht die richtige Person? Hier abmelden“. Der Link selbst bleibt immer |

Das US-Recht verlangt in Werbe-E-Mails eine Postanschrift. Um Ihre anzugeben, öffnet ein Inhaber oder Administrator **Einstellungen des Arbeitsbereichs**, **Allgemein**, gibt unter **Sequenzen** die **Postanschrift** ein und klickt auf **Speichern**. Sie steht dann unter dem Abmeldelink jeder E-Mail, die eine Sequenz sendet.

Signatur, Link und Anschrift stehen nur in E-Mails, die Relaticle sendet. Erinnert ein Schritt Sie daran, die E-Mail selbst zu senden, fügen Sie Ihre eigene Signatur hinzu.

## Wann E-Mails hinausgehen

E-Mails gehen an den aktiven Tagen und Uhrzeiten aus den **Einstellungen** hinaus, und je Postfach liegen mindestens {{ fact:sequences.gap_minutes }} Minuten zwischen zwei E-Mails. Folge-E-Mails gehen vor ersten E-Mails hinaus. Eine lange Liste kann deshalb Tage dauern, und das [Fenster zum Aufnehmen](/de/help/sequences/enroll-people-in-a-sequence#eine-lange-liste-starten) zeigt den Tag, an dem die erste E-Mail an die letzte Person hinausgeht.

Ein Postfach sendet bis zu {{ fact:sequences.daily_limit }} Sequenz-E-Mails am Tag. Haben Sie für das Postfach ein eigenes [Sendelimit](/de/help/email-and-calendar/connect-your-google-account#ein-verbundenes-postfach-verwalten) eingegeben, nutzen Sequenzen höchstens drei Viertel davon. So können Sie weiterhin selbst schreiben.

Bei einem Schritt mit **Entwurf zur Prüfung** öffnet der Absender **Empfänger**, liest die Nachricht und wählt eine von drei Schaltflächen:

- **Genehmigen und einreihen** sendet sie zum nächsten freien Zeitpunkt.
- **Bearbeiten** ändert Betreff und Text nur für diese eine Person. Die Sequenz und alle anderen behalten ihren Text. Signatur und Abmeldelink bleiben, und eine E-Mail, die auf eine frühere antwortet, behält ihren Betreff.
- **Schritt überspringen** sendet nichts und geht zum nächsten Schritt weiter. Ein Schritt mit **Erforderlich** lässt sich nicht überspringen.

Ein Schritt wird mit sichtbarem Grund angehalten, wenn eine Prüfung fehlschlägt. Beispiele sind ein getrenntes Postfach, ein fehlender Wert oder eine Adresse, die sich abgemeldet hat. Beheben Sie die Ursache, dann klickt die zuständige Person auf **Erneut prüfen**. Die E-Mail wechselt nie in ein anderes Postfach.

Bestätigt Ihr Mailanbieter eine E-Mail nicht, sendet Relaticle sie nie von selbst noch einmal. Sehen Sie in Ihrem Ordner **Gesendet** nach und markieren Sie sie als gesendet oder senden Sie sie erneut.

## Ausschlussliste

Keine Sequenz im Arbeitsbereich sendet an eine Adresse auf dieser Liste. Eine Erinnerung dafür wird weiterhin zur Aufgabe, mit einem Hinweis.

| Warum die Adresse darauf steht | Lässt sie sich entfernen? |
|---|---|
| Die Person hat auf den Abmeldelink geklickt | Nein |
| Sie haben im Menü **Weitere Aktionen** eines Laufs **Abmeldung vermerken** gewählt | Ja, durch einen Inhaber oder Administrator |
| Eine E-Mail an die Person war dauerhaft unzustellbar | Ja, durch einen Inhaber oder Administrator |

Klicken Sie unter **Sequenzen** auf **Ausschlussliste**, um sie zu sehen, eine Adresse hinzuzufügen oder eine mit **Entfernen** herauszunehmen.

## Wenn sich ein Wert inzwischen geändert hat

Ein Schritt **Änderung am Eintrag** überschreibt nie einen Wert, den jemand nach dem Start des Laufs bearbeitet hat. Er zeigt den Wert bei der Aufnahme, den Wert jetzt und den Wert, den er setzen würde. Die zuständige Person klickt auf **Änderung anwenden** oder überspringt den Schritt.

## Grenzen und was nicht geht

| Grenze | Details |
|---|---|
| E-Mail | Braucht ein verbundenes [Google](/de/help/email-and-calendar/connect-your-google-account)- oder [Microsoft](/de/help/email-and-calendar/connect-your-microsoft-account)-Postfach, das senden kann |
| Ein Sendelimit von 1 | Lässt keine E-Mail für Sequenzen übrig. Stellen Sie das Limit pro Stunde und pro Tag für das Postfach auf 2 oder mehr |
| Microsoft-Postfach | Eine spätere E-Mail kann bis zu einem Tag warten, bis Outlook die frühere zugeordnet hat. Danach geht sie als neue E-Mail hinaus |
| Aufgaben | Erledigt immer eine Person |
| Änderung am Eintrag | Löscht und erstellt nie einen Eintrag |
| Rela und verbundene KI-Assistenten | Können diese Schritte vorbereiten, aber nicht aktivieren |
| Ein Inhaber oder Administrator verlässt den Arbeitsbereich | Was diese Person aktiviert hat, stoppt, bis ein anderer Inhaber oder Administrator es prüft |
