---
title: Die Schritte abarbeiten
description: Sehen Sie, wer bei welchem Schritt ist, protokollieren Sie Anrufe und E-Mails, pausieren oder stoppen Sie Durchläufe und sehen Sie, warum einer endete.
order: 3
updated: "2026-12-24"
related: [help/sequences/enroll-people-in-a-sequence, help/sequences/let-steps-run-without-a-person, help/tasks-and-notes/work-with-tasks]
source: ba7490804718
---

Öffnen Sie die Sequenz, klicken Sie auf **Empfänger** und wählen Sie eine Person. Sie sehen den aktuellen Schritt, die kommenden Schritte und den bisherigen Verlauf.

:::who
{{ fact:roles.can.records.create }}
:::

![Der Tab Empfänger einer Sequenz. Der aktuelle Schritt einer Person ist eine Anruferinnerung mit den Schaltflächen Erreicht und Keine Antwort, darunter die Liste der Schritte](/help-assets/sequences/work-through-the-steps-1.png)

## Das Ergebnis festhalten

- Bei einer E-Mail: Senden Sie sie aus Ihrem Postfach und klicken Sie auf **Gesendete E-Mail protokollieren**.
- Bei einem Anruf: Klicken Sie auf **Keine Antwort**, um mit dem nächsten Schritt fortzufahren, oder auf **Erreicht**, um den Durchlauf zu beenden.
- Bei einer Aufgabe: Klicken Sie auf **Aufgabe erledigen**.

Geben Sie unter **Tatsächlicher Versuch** ein, wann Sie es getan haben, und klicken Sie auf **Bestätigen**. Die nächste Wartezeit zählt ab diesem Zeitpunkt.

Sie können die Aufgabe auch unter **Aufgaben** als erledigt markieren. Das schließt einen Schritt **Interne Aufgabe** ab. Bei einer E-Mail oder einem Anruf fragt die Sequenz weiter nach dem Ergebnis.

## Einen Durchlauf ändern

**Pausieren**, **Fortsetzen**, **Stoppen**, **Neu zuweisen** und **Schritt überspringen** wirken auf den Durchlauf einer Person. Beim Pausieren und Stoppen geben Sie einen Grund an.

## Wenn ein Durchlauf Sie braucht

Ein Durchlauf wartet auf die zuständige Person, wenn eine E-Mail genehmigt werden muss, ein Schritt fehlgeschlagen ist oder eine Nachricht eine Antwort sein könnte. Die zuständige Person bekommt eine Benachrichtigung im **Posteingang**, und **Prüfen** öffnet den Durchlauf. Der Filter **Entscheidung nötig** unter **Empfänger** listet jeden wartenden Durchlauf.

## Wann ein Durchlauf von selbst endet

Ein Durchlauf endet nach dem letzten Schritt oder früher, wenn es nichts mehr nachzufassen gibt. Öffnen Sie **Einstellungen** und sehen Sie unter **Beendigung** nach.

- **Empfänger antwortet** ist immer an. Eine Antwort des Empfängers beendet den Durchlauf. Eine Antwort von jemand anderem im Gespräch beendet ihn nicht.
- **Meeting gebucht** beendet den Durchlauf, wenn im Kalender der zuständigen Person ein neues Meeting mit der Person bestätigt ist.
- **Phase der Verkaufschance** beendet ihn, wenn die Verkaufschance eine von Ihnen gewählte Phase erreicht. Eine Phase, die die Sequenz selbst gesetzt hat, beendet ihren eigenen Durchlauf nicht.

Relaticle kennt die E-Mails, die es für Sie gesendet hat. Wenn Sie eine aus Ihrem eigenen Postfach senden, öffnen Sie den Durchlauf und nutzen Sie **Gesendete E-Mail verknüpfen**, damit eine Antwort darauf zählt.

Antworten und Meetings brauchen ein verbundenes [Google](/de/help/email-and-calendar/connect-your-google-account)- oder [Microsoft](/de/help/email-and-calendar/connect-your-microsoft-account)-Postfach. Ist Relaticle nicht sicher, ob eine Antwort zum Durchlauf gehört, zum Beispiel bei einer Abwesenheitsnotiz, pausiert es den Durchlauf und fragt die zuständige Person.
