---
title: Den Assistenten zu Ihren Daten fragen
description: Chatten Sie in einfacher Sprache mit Ihrem CRM. Suchen Sie Einträge, fassen Sie Ihre Pipeline zusammen und holen Sie schnelle Antworten.
order: 1
updated: "2026-10-05"
related: [help/ai-assistant/approve-what-the-assistant-changes, help/ai-assistant/ai-credits-and-limits, help/getting-started/find-anything-with-search-and-filters]
source: 888ac20ed301
---

Der Assistent liest die Unternehmen, Personen, Verkaufschancen, Aufgaben und
Notizen Ihres Arbeitsbereichs. So können Sie Fragen stellen, statt sich durch
Listen zu klicken: „Welche Verkaufschancen schließen diesen Monat?“, „Fassen Sie
alles zusammen, was wir über Acme wissen“, „Wie hoch ist der gesamte
Pipeline-Wert pro Phase?“.

Es gibt drei Wege, einen Chat zu starten:

- Die Seite **Start** ist ein Chat. Tippen Sie in **Fragen Sie, was Sie
  möchten…** und senden Sie ab.
- Klicken Sie in der oberen Leiste auf **Rela fragen**, um das Chat-Panel über
  der aktuellen Seite zu öffnen.
- Wählen Sie eine frühere Unterhaltung unter **Chats** in der Seitenleiste
  oder drücken Sie `n` für eine neue.

![Eine Chat-Unterhaltung, die „which deals are closing this month“ mit einer Liste von Verkaufschancen und einer Tabelle des Pipeline-Werts pro Phase beantwortet](/help-assets/ai-assistant/ask-questions-about-your-data-1.png)

## Auf bestimmte Einträge verweisen

Tippen Sie **@** im Nachrichtenfeld, um einen Eintrag zu erwähnen. Personen,
Unternehmen, Verkaufschancen, Aufgaben und Notizen erscheinen schon beim
Tippen. Ein erwähnter Eintrag geht direkt an den Assistenten, sodass „Wie ist
der Stand von @Q1 Enterprise Deal?“ keine weitere Erklärung braucht.

Öffnen Sie das Chat-Panel von der Seite eines Eintrags aus, weiß der
Assistent bereits, welchen Eintrag Sie ansehen. Ein kleiner Kontext-Chip über
dem Nachrichtenfeld zeigt ihn an, und Sie können den Chip schließen, wenn Sie
diesen Kontext nicht möchten.

## Was er beantworten kann

- **Dinge finden:** Er durchsucht Einträge so wie Sie und verlinkt jeden
  Eintrag, den er erwähnt.
- **Zusammenfassungen:** Eine Übersicht über ein Unternehmen und alles, was
  daran hängt, oder ein Überblick über den ganzen Arbeitsbereich.
- **Pipeline-Rechnungen:** Anzahlen und Summen, gruppiert nach Phase oder
  Unternehmen, direkt aus Ihren Daten zu Verkaufschancen.
- **Ihr Team:** Wer im Arbeitsbereich ist, um Arbeit zuzuweisen.

Sie können einer Nachricht eine CSV-, TXT- oder MD-Datei von bis zu {{ fact:chat.max_attachment_size }}
anhängen. Rela schlägt die darin enthaltenen Einträge vor, bis zu 25 auf
einmal. Bei einer größeren CSV mit Personen oder Unternehmen verlinkt Rela
den Import-Assistenten mit bereits zugeordneten Spalten.

Wenn er etwas im Chat nicht kann, etwa Einträge in eine Datei exportieren,
verlinkt er die passende Seite, statt zu raten.

## Ihre Unterhaltungen verwalten

Jeder Chat wird gespeichert. In der Gruppe **Chats** der Seitenleiste können
Sie eine Unterhaltung in ihrer Zeile umbenennen oder löschen. **Alle Chats**
öffnet eine durchsuchbare Liste aller Unterhaltungen. Titel werden
automatisch aus dem ersten Austausch erzeugt.

Unter jeder Antwort finden Sie Steuerelemente: kopieren, neu generieren oder
mit Daumen hoch oder runter bewerten, damit das Team sieht, wie sich der
Assistent schlägt. Sie können auch eine bereits gesendete Nachricht
bearbeiten, und die Unterhaltung wird ab dieser Stelle neu abgespielt.

## Ratenlimits

Das Nachrichtenlimit pro Minute teilt sich der ganze Arbeitsbereich. Sendet
Ihr Team schneller, zeigt der Chat **Zu schnelles Senden** mit einem
Countdown und sendet Ihre Nachricht automatisch, sobald das Fenster wieder
offen ist. So geht nichts verloren. Eine einzelne Nachricht darf bis zu 5.000
Zeichen lang sein.
