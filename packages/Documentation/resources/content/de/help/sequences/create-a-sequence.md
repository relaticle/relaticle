---
title: Eine Sequenz erstellen
description: Fügen Sie Schritte hinzu, schreiben Sie E-Mails, legen Sie Wartezeiten fest und veröffentlichen Sie. Beginnen Sie leer oder mit einer fertigen Sequenz.
order: 1
updated: "2026-12-25"
related: [help/sequences/enroll-people-in-a-sequence, help/sequences/let-steps-run-without-a-person, help/sequences/share-a-sequence]
source: f05a77bf9cdd
---

Klicken Sie in der Seitenleiste auf **Sequenzen**, dann auf **Neue Sequenz**, fügen Sie Ihre Schritte hinzu und veröffentlichen Sie sie. Nichts startet, bevor Sie [einen Eintrag aufnehmen](/de/help/sequences/enroll-people-in-a-sequence).

:::who
{{ fact:roles.can.records.create }}
:::

Ein Beispiel: Eine Sequenz erinnert Sie am Tag einer Demo daran, eine Zusammenfassung per E-Mail zu senden, zwei Tage später anzurufen und danach den Vorgang abzuschließen. Wenn die Person antwortet, endet sie dort.

## Erstellen und veröffentlichen

::::steps
1. Klicken Sie in der Seitenleiste auf **Sequenzen**, dann auf **Neue Sequenz**. Geben Sie unter **Name** einen Namen ein, zum Beispiel „Nachfassen nach einer Demo“.
2. Klicken Sie auf **Schritt zur Sequenz hinzufügen** und wählen Sie einen Schritt.
3. Geben Sie dem Schritt einen Titel. Ein E-Mail-Schritt hat außerdem **Betreff** und **Nachricht**.
4. Legen Sie die Wartezeit vor jedem Schritt in Kalendertagen oder Arbeitstagen fest. Die Zeile über Schritt 1 sagt, wann er startet, zum Beispiel **sofort**.
5. Klicken Sie oben auf der Seite auf **Veröffentlichen**.
6. Klicken Sie auf **Einschalten**. Die Sequenz nimmt jetzt neue Einträge auf, und die Schaltfläche heißt nun **Aufnehmen**.
::::

![Eine Sequenz im Editor. Schritt 1 startet sofort und ist eine E-Mail-Erinnerung mit Betreff und Nachricht, danach folgen eine Wartezeit und eine Aufgabe, die Person anzurufen](/help-assets/sequences/create-a-sequence-1.png)

Solange Sie noch keine Sequenz haben, bietet die Seite auch drei fertige an: **Nach einer Demo**, **Angebot nachfassen** und **Stiller Kunde**. Klicken Sie auf eine, um sie als Entwurf zu öffnen, und ändern Sie dann, was Sie möchten.

**Vorschau** zeigt die Schritte ohne die Bearbeitungselemente.

## Eine E-Mail schreiben

Die Schaltflächen unter der Nachricht formatieren den Text und fügen Links, Listen, ein **Bild** oder eine **Datei** hinzu.

Klicken Sie auf **Variable einfügen** oder tippen Sie zwei öffnende geschweifte Klammern, um einen Wert wie den Vornamen der Person einzufügen. Relaticle füllt ihn für jede Person aus. Klicken Sie dann im Text auf die Variable und geben Sie unter **Wenn leer, verwenden** ein Wort ein, zum Beispiel „zusammen“ für einen fehlenden Vornamen. Ohne dieses Wort hält ein leerer Wert den Schritt an.

Wenn Ihr Arbeitsbereich E-Mail-Vorlagen hat, kopiert **Vorlage einfügen** eine davon in den Schritt. Wenn Sie die Vorlage später ändern, ändert sich der Schritt nicht.

Spätere E-Mails zeigen **Gleiche Unterhaltung** anstelle eines Betreffs, weil sie auf die erste antworten. Das können Sie unter [Was jede E-Mail enthält](/de/help/sequences/let-steps-run-without-a-person#was-jede-e-mail-enthält) ändern.

## KI einen Teil der E-Mail schreiben lassen

Die KI kann einen Satz oder einen Absatz schreiben, der für jede Person anders ist, zum Beispiel eine Zeile darüber, was ihr Unternehmen macht.

::::steps
1. Klicken Sie in der Nachricht auf die Stelle, an die der Text gehört, und dann unter der Nachricht auf **KI**.
2. Geben Sie unter **Was soll die KI schreiben?** eine Anweisung ein, zum Beispiel „Ein Satz darüber, was das Unternehmen macht“.
3. Wählen Sie **Ein Satz** oder **Ein Absatz** und klicken Sie auf **Einfügen**. Die Anweisung steht jetzt in der Nachricht.
::::

Um die Anweisung zu ändern, klicken Sie in der Nachricht darauf, bearbeiten Sie sie und klicken Sie auf **Aktualisieren**.

Relaticle schreibt den Text für jede Person einmal, innerhalb weniger Minuten, nachdem der Schritt fällig ist. Bis dahin zeigen **Vorschau** und das Fenster zum Aufnehmen die Anweisung.

Die KI liest die Namen und Felder der Person, ihres Unternehmens und der aufgenommenen Verkaufschance. Felder für E-Mail, Telefonnummer und Rich-Text-Editor sowie Verknüpfungen zu anderen Einträgen lässt sie aus. Notizen und E-Mails liest sie nicht. Wenn der Eintrag nicht genug enthält, wird der Schritt [angehalten](/de/help/sequences/work-through-the-steps#wenn-ein-lauf-sie-braucht).

Die KI kann Fakten falsch wiedergeben. Deshalb liest eine Person jeden Text, bevor die E-Mail hinausgeht. Sie können ihn in einer **E-Mail-Erinnerung** oder einem **Entwurf zur Prüfung** verwenden. Ein Schritt mit **Automatisch senden** lässt sich mit einem KI-Text nicht veröffentlichen.

In Relaticle Cloud verbraucht jeder Text für jede Person [1 KI-Credit](/de/help/ai-assistant/ai-credits-and-limits#was-ein-ki-text-in-einer-sequenz-kostet).

## Später ändern

Relaticle speichert jede Änderung von selbst im Entwurf. Neue Aufnahmen nutzen die veröffentlichte Version, bis Sie erneut auf **Veröffentlichen** klicken.

Ein unfertiger Schritt, zum Beispiel einer ohne Titel, hält den ganzen Entwurf zurück. Oben auf der Seite steht dann **Nicht gespeichert** und der Grund. Stellen Sie den Schritt fertig, dann wird alles gespeichert.

Um nicht veröffentlichte Änderungen zu verwerfen, klicken Sie auf den Status neben **Vorschau** und dann auf **Änderungen verwerfen**. Der Entwurf kehrt zur veröffentlichten Version zurück. Das lässt sich nicht rückgängig machen.

## Die Schritte

| Schritt | Was an seinem Tag passiert |
|---|---|
| **E-Mail-Erinnerung** | Eine Aufgabe, die von Ihnen geschriebene E-Mail zu senden. Relaticle sendet sie nicht |
| **Aufgabe** | Eine Aufgabe für eine Person, zum Beispiel ein Anruf, eine LinkedIn-Nachricht oder ein Angebot |
| **Notiz** | Relaticle fügt dem Eintrag eine Notiz hinzu |
| **Änderung am Eintrag** | Relaticle setzt oder leert Felder am Eintrag |

Ein E-Mail-Schritt kann mehr, als Sie zu erinnern. Wählen Sie unter **Bei Fälligkeit** die Option **Entwurf zur Prüfung** oder **Automatisch senden**. Beide Optionen sowie die Schritte **Notiz** und **Änderung am Eintrag** warten, bis ein Inhaber oder Administrator sie aktiviert. Siehe [Schritte ohne Person laufen lassen](/de/help/sequences/let-steps-run-without-a-person).

Eine Aufgabe geht an die Person unter **Für Aufnahme zuständig**, außer der Schritt nennt ein anderes Mitglied. **Bei Überfälligkeit** legt fest, was passiert, wenn niemand rechtzeitig auf einen Schritt reagiert:

- **Beim nächsten Schritt schließen** ist die Voreinstellung. Der Schritt schließt sich, wenn der nächste fällig ist. Der letzte Schritt schließt sich {{ fact:sequences.listen_days }} Tage nach seinem Termin. Vor einer **Notiz**, einer **Änderung am Eintrag** oder einer E-Mail mit **Automatisch senden** heißt die Auswahl **Warten, bis er erledigt ist**, und der Schritt bleibt offen, bis Sie ihn beantworten.
- **Nachfragen** hält den Schritt offen, bis Sie ihn beantworten oder überspringen.
- **Erforderlich** hält ihn offen, und er lässt sich nicht überspringen.

## Eine Sequenz mit Rela bearbeiten

Öffnen Sie eine Sequenz, klicken Sie auf **Rela fragen** und sagen Sie, was sich ändern soll, zum Beispiel „Mach die erste E-Mail kürzer“ oder „Warte vor dem Anruf drei Arbeitstage“. Rela, der integrierte KI-Assistent, weiß, welche Sequenz offen ist, und zeigt die Änderung auf einer Karte mit altem und neuem Text.

Klicken Sie auf der Karte auf **Speichern**. Die offene Seite aktualisiert sich von selbst und markiert jeden geänderten Schritt mit **Gerade geändert**.

Relaticle speichert, was Sie getippt haben, bevor Ihre Nachricht gesendet wird. Wenn Sie die Sequenz ändern, während die Karte wartet, ist die Karte veraltet und lässt sich nicht speichern. Fragen Sie Rela dann erneut.

## Eine Sequenz finden, kopieren oder stilllegen

Unter **Sequenzen** finden Sie eine Sequenz über **Sortieren**, **Gruppieren** und die Filter. Klicken Sie auf ihren Stern, um sie in der Seitenleiste zu behalten. Das Menü an jeder Sequenz enthält den Rest:

- **Name und Beschreibung** ändert beides.
- **Duplizieren** erstellt einen Entwurf mit denselben Schritten und Einstellungen. Die Kopie ist ausgeschaltet und enthält keine Personen, keine Aktivierung und keine erlaubten Postfächer.
- **Archivieren** schaltet die Sequenz aus und nimmt sie aus der Liste. Sind noch Personen darin, wählen Sie, ob sie stoppen oder weiterlaufen. Um sie zurückzuholen, stellen Sie **Status** auf **Archiviert** und klicken Sie auf **Wiederherstellen**. Sie bleibt aus, bis Sie auf **Einschalten** klicken.
- **Löschen** erscheint nur bei einer Sequenz, die nie veröffentlicht wurde. Das lässt sich nicht rückgängig machen.

Um neue Personen zu stoppen, ohne zu archivieren, klicken Sie auf den Status neben **Vorschau** und schalten Sie **Neue Aufnahmen** aus.

## Grenzen und was nicht geht

| Grenze | Details |
|---|---|
| Schritte | Bis zu {{ fact:sequences.max_steps }} in einer Sequenz |
| Wartezeit | 0 bis {{ fact:sequences.max_wait_days }} Tage vor einem Schritt |
| Arbeitstage | Ohne Samstag und Sonntag. Feiertage zählen als Arbeitstage |
| Aktive Tage und Uhrzeiten | Anfangs Montag bis Freitag, 09:00 bis 17:00 Uhr in Ihrer Zeitzone. Ändern Sie sie in **Einstellungen** unter **Zeitplan** |
| Dateien | Bis zu {{ fact:sequences.max_files }} in einer E-Mail, jede bis zu {{ fact:email.max_attachment_size }} und alle zusammen bis zu {{ fact:email.max_attachments_total }}. Ein Microsoft-Postfach [erlaubt weniger](/de/help/email-and-calendar/connect-your-microsoft-account#grenzen-und-was-nicht-geht) |
| KI-Texte | Bis zu {{ fact:sequences.max_prompts }} in einer E-Mail, nie im Betreff. Eine selbst gehostete Installation braucht einen [Schlüssel für Claude oder GPT oder ein Modell in Ollama](/de/developers/self-hosting#umgebungsvariablen) |
| Bilder | JPG, PNG, GIF oder WebP |
| Rela | Schreibt den Text einer E-Mail und kann keine Dateien oder Bilder hinzufügen |
| Tarif | In Relaticle Cloud ein bezahlter Tarif. Die [Testphase](/de/help/workspace/billing-and-plans) enthält keine Sequenzen |
| Wenn der Tarif endet | Nichts Neues startet, und nichts wird gesendet. Sie können Ihre Sequenzen weiterhin lesen und die Personen darin stoppen |
| Rollen | Betrachter können eine Sequenz lesen, aber weder ändern noch jemanden aufnehmen |
