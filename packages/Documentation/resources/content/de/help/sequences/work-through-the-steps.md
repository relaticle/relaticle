---
title: Die Schritte abarbeiten
description: Sehen Sie, wer wo steht, halten Sie Ergebnisse fest, klären Sie Fragen zu Antworten und pausieren, übergeben oder stoppen Sie eine oder viele Personen.
order: 3
updated: "2026-12-27"
related: [help/sequences/enroll-people-in-a-sequence, help/sequences/see-the-results-of-a-sequence, help/tasks-and-notes/work-with-tasks]
source: 324f371e6407
---

Öffnen Sie die Sequenz, klicken Sie auf **Empfänger** und wählen Sie eine Person. Sie sehen den aktuellen Schritt, die kommenden Schritte und den bisherigen Verlauf.

:::who
{{ fact:roles.can.records.create }}
:::

![Der Tab Empfänger einer Sequenz. Der aktuelle Schritt einer Person ist eine Aufgabe, sie anzurufen, mit den Schaltflächen Erledigt und Kontakt hergestellt, darunter die Liste der Schritte](/help-assets/sequences/work-through-the-steps-1.png)

## Das Ergebnis festhalten

- Bei einer E-Mail: Senden Sie sie aus Ihrem verbundenen Postfach. Relaticle findet sie und schließt den Schritt für Sie.
- Bei einer Aufgabe, zum Beispiel einem Anruf oder einem Angebot: Klicken Sie auf **Erledigt**.
- Wenn Sie die Person auf irgendeinem Weg erreicht haben, klicken Sie auf **Kontakt hergestellt**. Das beendet den Lauf, egal, bei welchem Schritt er gerade steht.

Haben Sie die E-Mail aus einem Postfach gesendet, das nicht verbunden ist, klicken Sie auf **Gesendete E-Mail protokollieren**.

Wenn Sie auf eine dieser Schaltflächen klicken, geben Sie unter **Tatsächlicher Zeitpunkt** ein, wann Sie es getan haben, und bestätigen Sie. Die nächste Wartezeit zählt ab diesem Zeitpunkt.

Sie können die Aufgabe auch unter **Aufgaben** als erledigt markieren. Das protokolliert den Schritt für Sie. Endet ein Schritt, ohne dass er erledigt wurde, verschwindet seine Aufgabe aus Ihrer Aufgabenliste und bleibt im Verlauf des Laufs.

## Den Lauf einer Person ändern

**Pausieren** und **Fortsetzen** stehen neben dem aktuellen Schritt. Eine Schaltfläche, die nicht in die Zeile passt, steht unter **Weitere Aktionen**. **Schritt überspringen**, **Neu zuweisen**, **Abmeldung vermerken** und **Stoppen** finden Sie unter **Weitere Aktionen**. Solange eine E-Mail auf die Genehmigung wartet oder ein Schritt angehalten ist, hat auch **Schritt überspringen** eine eigene Schaltfläche. Beim Pausieren und Stoppen geben Sie einen Grund an.

## Viele auf einmal ändern

Klicken Sie über der Liste auf das Symbol **Personen auswählen** und haken Sie die Personen an, oder haken Sie alle in der Liste an. Setzen Sie vorher einen Filter, um eine Gruppe zu ändern, zum Beispiel alle Personen, für die ein bestimmtes Mitglied zuständig ist. Klicken Sie dann auf **Pausieren**, **Fortsetzen** oder **Stoppen**.

**Fortsetzen** kann bis zu einem Tag warten, den Sie unter **Fortsetzen am** wählen.

## Eine Frage zu einer Antwort klären

Eine Antwort in derselben Unterhaltung beendet den Lauf von selbst. Ist Relaticle nicht sicher, pausiert es den Lauf und fragt die zuständige Person. Zum Beispiel schreibt Maya eine neue E-Mail, statt zu antworten, und Relaticle fragt „Geht es dabei um die Sequenz?“

- **Ja. Lauf beenden** zählt sie als Antwort. Nur die für den Lauf zuständige Person kann Ja sagen.
- **Nein. Weiter** macht mit dem Schritt weiter, bei dem der Lauf stand.

Antwortet innerhalb von {{ fact:sequences.listen_days }} Tagen niemand auf die Frage, endet der Lauf.

Eine automatische Antwort wie „I'm out of office until 12 January“ pausiert den Lauf bis zum Tag nach diesem Datum. Relaticle liest das Datum nur aus englischen Antworten. Bei anderen Sprachen fragt es Sie.

## Wenn ein Lauf Sie braucht

Ein Lauf wartet auch dann auf die zuständige Person, wenn eine E-Mail genehmigt werden muss oder ein Schritt fehlgeschlagen ist. Die zuständige Person bekommt eine Benachrichtigung im **Posteingang**, und **Prüfen** öffnet den Lauf. Die Benachrichtigung verschwindet, sobald nichts mehr auf eine Entscheidung wartet. Der Filter **Entscheidung nötig** unter **Empfänger** listet jeden wartenden Lauf.

Wenn die KI [ihren Teil einer E-Mail](/de/help/sequences/create-a-sequence#ki-einen-teil-der-e-mail-schreiben-lassen) nicht schreiben konnte, wird der Schritt angehalten und nichts gesendet. Ergänzen Sie im Eintrag, was fehlt, oder warten Sie auf neue KI-Credits, wenn sie aufgebraucht sind. Ist der KI-Dienst selbst gestört, versucht Relaticle es innerhalb weniger Minuten dreimal, bevor es den Schritt anhält. Danach klickt die zuständige Person auf **Erneut prüfen**. **Schritt überspringen** macht ohne die E-Mail weiter, außer der Schritt ist **Erforderlich**.

## Wann ein Lauf von selbst endet

Ein Lauf endet nach dem letzten Schritt oder früher, wenn es nichts mehr nachzufassen gibt. Öffnen Sie **Einstellungen** und sehen Sie unter **Beendigung** nach.

- **Empfänger antwortet** ist immer an. Eine Antwort des Empfängers beendet den Lauf. Eine Antwort von jemand anderem in der Unterhaltung beendet ihn nicht.
- **Meeting gebucht** beendet den Lauf, wenn im Kalender der zuständigen Person ein neues Meeting mit der Person bestätigt ist.
- **Phase der Verkaufschance** beendet ihn, wenn die Verkaufschance eine von Ihnen gewählte Phase erreicht. Eine Phase, die die Sequenz selbst gesetzt hat, beendet ihren eigenen Lauf nicht.

Eine Antwort, die bis zu {{ fact:sequences.listen_days }} Tage nach dem letzten Schritt kommt, zählt noch. Die zuständige Person bekommt bei jeder Antwort einen Hinweis im **Posteingang**.

## Grenzen und was nicht geht

| Grenze | Details |
|---|---|
| Antworten, Meetings und gesendete E-Mails | Brauchen ein verbundenes [Google](/de/help/email-and-calendar/connect-your-google-account)- oder [Microsoft](/de/help/email-and-calendar/connect-your-microsoft-account)-Postfach. Nur E-Mails, die neuer sind als die Verbindung, zählen |
| Gesendete E-Mail | Schließt den fälligen Schritt, wenn sie an die Adresse des Laufs geht, und zwar aus dem Postfach der für den Lauf zuständigen Person oder der Person, die die Aufgabe hat. Relaticle prüft den Text nicht. Jede E-Mail an diese Adresse zählt also |
| Zwei Sequenzen für eine Adresse | Relaticle verknüpft die gesendete E-Mail mit beiden und schließt keinen Schritt. Klicken Sie in der richtigen Sequenz auf **Gesendete E-Mail protokollieren** |
