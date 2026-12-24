---
title: Mit einer Sequenz nachfassen
description: Eine Sequenz ist eine Liste von Schritten mit einer Wartezeit vor jedem. Nehmen Sie eine Person auf, und jeder Schritt wird an seinem Tag zur Aufgabe.
order: 4
updated: "2026-12-24"
related: [help/tasks-and-notes/let-a-sequence-work-by-itself, help/tasks-and-notes/work-with-tasks, help/ai-assistant/approve-what-the-assistant-changes]
source: e4057970f506
---

Klicken Sie in der Seitenleiste auf **Sequenzen**, dann auf **Neue Sequenz**, fügen Sie Ihre Schritte hinzu, veröffentlichen Sie sie und klicken Sie auf **Aufnehmen**, um sie für eine Person zu starten. Jeder Schritt wird an seinem Tag zur Aufgabe, und Sie halten das Ergebnis fest, bevor der nächste geplant wird.

:::who
{{ fact:roles.can.records.create }}
:::

Ein Beispiel: Eine Sequenz gibt Ihnen am Tag einer Demo die Aufgabe, eine Zusammenfassung zu mailen, zwei Tage später die Aufgabe anzurufen und danach die Aufgabe, den Vorgang abzuschließen. Wenn die Person antwortet, hören Sie dort auf.

## Erstellen und veröffentlichen

::::steps
1. Klicken Sie in der Seitenleiste auf **Sequenzen**, dann auf **Neue Sequenz**. Geben Sie einen **Namen** ein, zum Beispiel "Nachfassen nach einer Demo".
2. Klicken Sie auf **Schritt zur Sequenz hinzufügen** und wählen Sie einen Schritt.
3. Geben Sie dem Schritt einen Titel. Ein E-Mail-Schritt hat außerdem **Betreff** und **Nachricht**. Tippen Sie in der Nachricht zwei öffnende geschweifte Klammern, um eine Variable einzufügen, zum Beispiel den Vornamen der Person.
4. Legen Sie die Wartezeit vor jedem Schritt in Kalendertagen oder Arbeitstagen fest. Die Zeile über Schritt 1 sagt, wann er startet, zum Beispiel **sofort**.
5. Klicken Sie auf **Version 1 veröffentlichen**. Der Statusbereich öffnet sich.
6. Schalten Sie **Neue Aufnahmen** ein.
::::

![Eine Sequenz im Editor. Schritt 1 startet sofort und ist eine E-Mail-Erinnerung mit Betreff und Nachricht, danach folgen eine Wartezeit und eine Anruferinnerung](/help-assets/tasks-and-notes/follow-up-with-a-sequence-1.png)

**Vorschau** zeigt die Schritte ohne die Bearbeitungselemente. Spätere Änderungen bleiben im Entwurf, bis Sie erneut veröffentlichen.

## Die Schritte

| Schritt | Was an seinem Tag passiert |
|---|---|
| **E-Mail-Erinnerung** | Eine Aufgabe, die von Ihnen geschriebene E-Mail zu senden. Relaticle sendet sie nicht |
| **Anruferinnerung** | Eine Aufgabe, anzurufen |
| **Interne Aufgabe** | Eine Aufgabe für etwas anderes, zum Beispiel ein Angebot vorzubereiten |
| **Notiz** | Relaticle fügt dem Eintrag ohne eine Person eine Notiz hinzu |
| **Änderung am Eintrag** | Relaticle setzt oder leert ohne eine Person Felder am Eintrag |

Die Schritte **Notiz** und **Änderung am Eintrag** warten, bis ein Inhaber oder Administrator sie aktiviert. Siehe [Eine Sequenz selbst arbeiten lassen](/de/help/tasks-and-notes/let-a-sequence-work-by-itself).

Eine Aufgabe geht an die Person unter **Für Aufnahme zuständig**, außer der Schritt nennt ein anderes Mitglied. **Bei Überfälligkeit** legt fest, was passiert, wenn niemand rechtzeitig auf einen Schritt reagiert:

- **Nachfragen** hält den Schritt offen, bis Sie ihn beantworten oder überspringen.
- **Erforderlich** hält ihn offen, und er lässt sich nicht überspringen.
- **Beim nächsten Schritt verfallen** schließt ihn, wenn der nächste Schritt fällig ist. Beim letzten Schritt geht das nicht.

## Personen aufnehmen

Sie können an vier Stellen beginnen:

- Klicken Sie in der Sequenz auf **Aufnehmen** und suchen Sie nach Einträgen.
- Haken Sie in einer Liste wie **Personen** die Zeilen an und klicken Sie auf **In Sequenz aufnehmen**.
- Klicken Sie auf der Seite eines Eintrags auf das Symbol **In Sequenz aufnehmen**.
- Bitten Sie Rela, den integrierten KI-Assistenten.

Das Fenster zeigt den Plan für jeden Eintrag mit den echten Terminen, bevor etwas startet. Dort können Sie Text oder Wartezeit für einen einzelnen Eintrag ändern. Einem Eintrag mit **Prüfung nötig** fehlt etwas, zum Beispiel eine Person oder eine E-Mail-Adresse. Klicken Sie auf **Aufnehmen**, wenn der Plan stimmt.

Hat die Person bereits offene Schritte in einer anderen Sequenz, wartet der neue Durchlauf, bis die zuständige Person auf **Trotzdem starten** klickt.

## Die Schritte abarbeiten

Öffnen Sie die Sequenz und klicken Sie auf **Empfänger**. Wählen Sie eine Person, um den aktuellen Schritt, die kommenden Schritte und den bisherigen Verlauf zu sehen.

- Bei einer E-Mail: Senden Sie sie aus Ihrem Postfach und klicken Sie auf **Gesendete E-Mail protokollieren**.
- Bei einem Anruf: Klicken Sie auf **Keine Antwort**, um mit dem nächsten Schritt fortzufahren, oder auf **Erreicht**, um den Durchlauf zu beenden.
- Bei einer Aufgabe: Klicken Sie auf **Aufgabe erledigen**.

Geben Sie unter **Tatsächlicher Versuch** ein, wann Sie es getan haben, und klicken Sie auf **Bestätigen**. Die nächste Wartezeit zählt ab diesem Zeitpunkt. Sie können die Aufgabe auch unter **Aufgaben** als erledigt markieren. Das schließt einen Schritt **Interne Aufgabe** ab, bei einer E-Mail oder einem Anruf fragt die Sequenz aber weiter nach dem Ergebnis.

![Der Tab Empfänger einer Sequenz. Der aktuelle Schritt einer Person ist eine Anruferinnerung mit den Schaltflächen Erreicht und Keine Antwort, darunter die Liste der Schritte](/help-assets/tasks-and-notes/follow-up-with-a-sequence-2.png)

**Pausieren**, **Fortsetzen**, **Stoppen**, **Neu zuweisen** und **Schritt überspringen** wirken auf den Durchlauf einer Person. Beim Pausieren und Stoppen geben Sie einen Grund an.

## Wann eine Sequenz von selbst endet

Ein Durchlauf endet nach dem letzten Schritt oder früher, wenn es nichts mehr nachzufassen gibt. Öffnen Sie **Einstellungen** und sehen Sie unter **Beendigung** nach.

- **Empfänger antwortet** ist immer an. Das funktioniert bei einer E-Mail, die mit dem Durchlauf verknüpft ist. Öffnen Sie also den Durchlauf und nutzen Sie nach dem Senden **Gesendete E-Mail verknüpfen**.
- **Meeting gebucht** beendet den Durchlauf, wenn im Kalender der zuständigen Person ein neues Meeting mit der Person bestätigt ist.
- **Phase der Verkaufschance** beendet ihn, wenn die Verkaufschance eine von Ihnen gewählte Phase erreicht.

Antworten und Meetings brauchen ein [verbundenes Postfach](/de/help/email-and-calendar/connect-your-google-account). Ist Relaticle nicht sicher, ob eine Antwort zum Durchlauf gehört, pausiert es den Durchlauf und fragt die zuständige Person.

## Eine Sequenz mit Rela bearbeiten

Öffnen Sie eine Sequenz, klicken Sie auf **Rela fragen** und sagen Sie, was sich ändern soll, zum Beispiel "Mach die erste E-Mail kürzer" oder "Warte vor dem Anruf drei Arbeitstage". Rela weiß, welche Sequenz offen ist, und zeigt die Änderung auf einer Karte mit altem und neuem Text.

Klicken Sie auf der Karte auf **Speichern**. Die offene Seite aktualisiert sich von selbst und markiert jeden geänderten Schritt mit **Gerade geändert**. Noch nicht gespeicherter Text kommt in den Entwurf, sobald Sie die Nachricht senden. Wenn Sie tippen, während die Karte wartet, wählen Sie zwischen **Meine Änderungen verwerfen** und **Stattdessen meinen Entwurf speichern**.

## Grenzen und was nicht geht

| Grenze | Details |
|---|---|
| Schritte | Bis zu {{ fact:sequences.max_steps }} in einer Sequenz |
| Wartezeit | 0 bis {{ fact:sequences.max_wait_days }} Tage vor einem Schritt |
| Einträge auf einmal | Bis zu {{ fact:sequences.max_records }} |
| Arbeitstage | Lassen Samstag und Sonntag aus. Feiertage zählen als Arbeitstage |
| Aktive Tage und Uhrzeiten | Anfangs Montag bis Freitag, 09:00 bis 17:00 Uhr in Ihrer Zeitzone. Ändern Sie sie in **Einstellungen** unter **Zeitplan** |
| Laufende Aufnahmen | Behalten die Version, mit der sie gestartet sind. Eine Veröffentlichung ändert nur neue |
| **Neue Aufnahmen** aus | Verhindert, dass neue Einträge starten. Laufende gehen weiter |
| Löschen | Eine Sequenz lässt sich umbenennen, aber nicht löschen. Schalten Sie **Neue Aufnahmen** aus, um sie stillzulegen |
| Rollen | Betrachter können eine Sequenz lesen, aber weder ändern noch jemanden aufnehmen |
