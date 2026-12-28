---
title: Rela zu Ihren CRM-Daten fragen
description: Fragen Sie Rela in einfachen Worten zu Unternehmen, Personen, Verkaufschancen, Aufgaben und Notizen. Jede Antwort verlinkt die genannten Einträge.
order: 1
updated: "2026-12-04"
related: [help/ai-assistant/approve-what-the-assistant-changes, help/ai-assistant/ai-credits-and-limits, help/getting-started/find-anything-with-search-and-filters]
source: 55d70edaf943
---

Rela, der integrierte KI-Assistent, beantwortet Fragen in einfacher Sprache zu Ihren Unternehmen, Personen, Verkaufschancen, Aufgaben und Notizen und verlinkt jeden Eintrag, den Rela nennt. Schreiben Sie auf der Startseite in **Fragen Sie, was Sie möchten…** oder klicken Sie oben auf **Rela fragen**, mit bis zu 5.000 Zeichen und einer Datei bis {{ fact:chat.max_attachment_size }} pro Nachricht.

::::steps
1. Klicken Sie auf **Start** und schreiben Sie in **Fragen Sie, was Sie möchten…**, oder klicken Sie oben auf **Rela fragen**, um den Chat über der aktuellen Seite zu öffnen.
2. Fragen Sie in einfachen Worten, zum Beispiel welche Verkaufschancen diesen Monat abschließen.
3. Um eine Datei zu teilen, klicken Sie auf **CSV-, TXT- oder MD-Datei anhängen**.
4. Senden Sie die Nachricht. Rela antwortet im Chat und verlinkt jeden erwähnten Eintrag.
::::

![Das Nachrichtenfeld auf der Startseite mit einer Frage zu den Verkaufschancen, die diesen Monat abschließen, bereit zum Senden, darunter die Schaltfläche zum Anhängen, die Modellauswahl auf Auto und die Senden-Schaltfläche](/help-assets/ai-assistant/ask-questions-about-your-data-1.png)

Tippen Sie **@**, um einen Eintrag zu erwähnen. Unternehmen, Personen, Verkaufschancen, Aufgaben und Notizen erscheinen beim Tippen, und Rela liest den gewählten Eintrag.

## Was Rela beantworten kann

- **Einträge finden.** Rela sucht so wie Sie und verlinkt jeden erwähnten Eintrag.
- **Zusammenfassungen.** Eine Übersicht zu einem Unternehmen und allem, was daran hängt, oder zum ganzen Arbeitsbereich.
- **Pipeline-Zahlen.** Anzahl und Summen nach Phase oder Unternehmen, direkt aus Ihren Verkaufschancen.
- **Mitglieder.** Wer im Arbeitsbereich ist, damit Sie Arbeit zuweisen können.
- **Dateien.** Aus den Zeilen einer CSV-Datei werden vorgeschlagene Einträge, {{ fact:chat.attachment_rows }} pro Antwort. Für den Rest einer Datei mit Personen oder Unternehmen verlinkt Rela den Import-Assistenten.

Wenn Sie den Chat auf der Seite eines Eintrags öffnen, nennt ein Chip über dem Nachrichtenfeld diesen Eintrag, und Rela nutzt ihn als Kontext. Schließen Sie den Chip, um den Eintrag wegzulassen.

## Unterhaltungen verwalten

Jeder Chat wird gespeichert und erhält einen Titel aus dem ersten Austausch. In der Gruppe **Chats** der Seitenleiste bietet das Menü einer Zeile **Chat umbenennen** und **Chat löschen**, und **Alle Chats** öffnet eine durchsuchbare Liste. Klicken Sie auf **Neuer Chat** oder drücken Sie `n`, um einen weiteren zu beginnen.

Unter jeder Antwort können Sie sie kopieren, neu generieren oder mit Daumen hoch oder runter bewerten. Fahren Sie über eine gesendete Nachricht und klicken Sie auf **Nachricht bearbeiten**, um sie zu ändern: Die Unterhaltung geht ab dort weiter.

## Grenzen und was nicht geht

| Grenze | Details |
|---|---|
| Nachrichtenlänge | 5.000 Zeichen |
| Dateien | Eine CSV-, TXT- oder MD-Datei pro Nachricht, bis {{ fact:chat.max_attachment_size }} |
| Text in einer TXT- oder MD-Datei | Rela liest die ersten {{ fact:chat.text_file_limit }} jeder Datei. Ein Chat fasst bis zu {{ fact:chat.conversation_text_limit }} an angehängtem Text, danach starten Sie einen neuen Chat für weitere Dateien |
| Vorgeschlagene Zeilen aus einer CSV-Datei | {{ fact:chat.attachment_rows }} pro Antwort, mit einem Link zum Import-Assistenten für den Rest einer Datei mit Personen oder Unternehmen |
| Antwortzeit | Eine Antwort endet nach {{ fact:chat.reply_timeout }} Sekunden und weist darauf hin. Bitten Sie um eine kürzere Antwort oder um eine in Teilen. Bereits vorgeschlagene Änderungen bleiben auf ihrer Karte |
| Sendetempo | Der Arbeitsbereich teilt sich ein Limit pro Minute. Darüber zeigt der Chat **Zu schnelles Senden** mit einem Countdown und sendet Ihre Nachricht dann selbst |
| Änderungen | Jedes Erstellen, Aktualisieren oder Löschen wartet auf Ihre Genehmigung, wie [Von Rela vorgeschlagene Änderungen genehmigen](/de/help/ai-assistant/approve-what-the-assistant-changes) erklärt |
| Exporte | Rela kann keine Einträge in eine Datei exportieren. Rela verlinkt die Seite, die das kann |
