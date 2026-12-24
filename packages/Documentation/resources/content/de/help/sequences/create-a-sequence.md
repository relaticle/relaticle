---
title: Eine Sequenz erstellen
description: Fügen Sie Schritte hinzu, legen Sie die Wartezeit vor jedem fest und veröffentlichen Sie. Rela kann eine offene Sequenz für Sie ändern.
order: 1
updated: "2026-12-24"
related: [help/sequences/enroll-people-in-a-sequence, help/sequences/let-steps-run-without-a-person, help/ai-assistant/approve-what-the-assistant-changes]
source: ac9dd07cda07
---

Klicken Sie in der Seitenleiste auf **Sequenzen**, dann auf **Neue Sequenz**, fügen Sie Ihre Schritte hinzu und veröffentlichen Sie sie. Nichts startet, bevor Sie [einen Eintrag aufnehmen](/de/help/sequences/enroll-people-in-a-sequence).

:::who
{{ fact:roles.can.records.create }}
:::

Ein Beispiel: Eine Sequenz erinnert Sie am Tag einer Demo daran, eine Zusammenfassung zu mailen, zwei Tage später anzurufen und danach den Vorgang abzuschließen. Wenn die Person antwortet, endet sie dort.

## Erstellen und veröffentlichen

::::steps
1. Klicken Sie in der Seitenleiste auf **Sequenzen**, dann auf **Neue Sequenz**. Geben Sie einen **Namen** ein, zum Beispiel "Nachfassen nach einer Demo".
2. Klicken Sie auf **Schritt zur Sequenz hinzufügen** und wählen Sie einen Schritt.
3. Geben Sie dem Schritt einen Titel. Ein E-Mail-Schritt hat außerdem **Betreff** und **Nachricht**.
4. Legen Sie die Wartezeit vor jedem Schritt in Kalendertagen oder Arbeitstagen fest. Die Zeile über Schritt 1 sagt, wann er startet, zum Beispiel **sofort**.
5. Klicken Sie auf **Version 1 veröffentlichen**. Der Statusbereich öffnet sich.
6. Schalten Sie **Neue Aufnahmen** ein.
::::

![Eine Sequenz im Editor. Schritt 1 startet sofort und ist eine E-Mail-Erinnerung mit Betreff und Nachricht, danach folgen eine Wartezeit und eine Anruferinnerung](/help-assets/sequences/create-a-sequence-1.png)

Tippen Sie in einer Nachricht zwei öffnende geschweifte Klammern, um eine Variable einzufügen, zum Beispiel den Vornamen der Person. Relaticle füllt sie für jeden Eintrag aus.

**Vorschau** zeigt die Schritte ohne die Bearbeitungselemente. Spätere Änderungen bleiben im Entwurf, bis Sie erneut veröffentlichen.

## Die Schritte

| Schritt | Was an seinem Tag passiert |
|---|---|
| **E-Mail-Erinnerung** | Eine Aufgabe, die von Ihnen geschriebene E-Mail zu senden. Relaticle sendet sie nicht |
| **Anruferinnerung** | Eine Aufgabe, anzurufen |
| **Interne Aufgabe** | Eine Aufgabe für etwas anderes, zum Beispiel ein Angebot vorzubereiten |
| **Notiz** | Relaticle fügt dem Eintrag eine Notiz hinzu |
| **Änderung am Eintrag** | Relaticle setzt oder leert Felder am Eintrag |

Ein E-Mail-Schritt kann mehr, als Sie zu erinnern. Wählen Sie unter **Bei Fälligkeit** die Option **Entwurf zur Prüfung** oder **Automatisch senden**. Beide Optionen sowie die Schritte **Notiz** und **Änderung am Eintrag** warten, bis ein Inhaber oder Administrator sie aktiviert. Siehe [Schritte ohne Person laufen lassen](/de/help/sequences/let-steps-run-without-a-person).

Eine Aufgabe geht an die Person unter **Für Aufnahme zuständig**, außer der Schritt nennt ein anderes Mitglied. **Bei Überfälligkeit** legt fest, was passiert, wenn niemand rechtzeitig auf einen Schritt reagiert:

- **Nachfragen** hält den Schritt offen, bis Sie ihn beantworten oder überspringen.
- **Erforderlich** hält ihn offen, und er lässt sich nicht überspringen.
- **Beim nächsten Schritt verfallen** schließt ihn, wenn der nächste Schritt fällig ist. Beim letzten Schritt geht das nicht.

## Eine Sequenz mit Rela bearbeiten

Öffnen Sie eine Sequenz, klicken Sie auf **Rela fragen** und sagen Sie, was sich ändern soll, zum Beispiel "Mach die erste E-Mail kürzer" oder "Warte vor dem Anruf drei Arbeitstage". Rela, der integrierte KI-Assistent, weiß, welche Sequenz offen ist, und zeigt die Änderung auf einer Karte mit altem und neuem Text.

Klicken Sie auf der Karte auf **Speichern**. Die offene Seite aktualisiert sich von selbst und markiert jeden geänderten Schritt mit **Gerade geändert**.

Noch nicht gespeicherter Text kommt in den Entwurf, sobald Sie die Nachricht senden. Wenn Sie tippen, während die Karte wartet, wählen Sie zwischen **Meine Änderungen verwerfen** und **Stattdessen meinen Entwurf speichern**.

## Grenzen und was nicht geht

| Grenze | Details |
|---|---|
| Schritte | Bis zu {{ fact:sequences.max_steps }} in einer Sequenz |
| Wartezeit | 0 bis {{ fact:sequences.max_wait_days }} Tage vor einem Schritt |
| Arbeitstage | Lassen Samstag und Sonntag aus. Feiertage zählen als Arbeitstage |
| Aktive Tage und Uhrzeiten | Anfangs Montag bis Freitag, 09:00 bis 17:00 Uhr in Ihrer Zeitzone. Ändern Sie sie in **Einstellungen** unter **Zeitplan** |
| Löschen | Eine Sequenz lässt sich umbenennen, aber nicht löschen. Schalten Sie **Neue Aufnahmen** aus, um sie stillzulegen |
| Tarif | In Relaticle Cloud ein bezahlter Tarif. Die [Testphase](/de/help/workspace/billing-and-plans) enthält keine Sequenzen |
| Rollen | Betrachter können eine Sequenz lesen, aber weder ändern noch jemanden aufnehmen |
