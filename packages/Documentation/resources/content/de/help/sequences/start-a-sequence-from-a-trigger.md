---
title: Eine Sequenz mit einem Auslöser starten
description: Eine Sequenz schlägt Einträge vor, wenn sie erstellt werden oder sich ein Feld ändert. Prüfen Sie jeden Treffer oder lassen Sie eindeutige selbst starten.
order: 5
updated: "2026-12-25"
related: [help/sequences/enroll-people-in-a-sequence, help/sequences/let-steps-run-without-a-person, help/custom-attributes/edit-the-options-in-a-select-field]
source: 7ba3a712979a
---

Öffnen Sie die Sequenz und klicken Sie auf der ersten Karte auf **Auslöser hinzufügen**. Jeder neue Treffer wartet dann auf Ihre Prüfung, bevor etwas startet.

:::who
{{ fact:roles.can.members.manage }} Mitglieder können den Auslöser einrichten, und ein Inhaber oder Administrator schaltet ihn ein.
:::

Zum Beispiel wechselt eine Verkaufschance in die Phase Angebot, und die Sequenz „Nachfassen zum Angebot“ schlägt sie vor.

## Einrichten

::::steps
1. Klicken Sie im Editor auf der ersten Karte auf **Auslöser hinzufügen**.
2. Wählen Sie **Art des Eintrags** und **Ereignis**: Ein Eintrag wird erstellt, oder ein Feld mit Einzelauswahl wechselt auf einen von Ihnen gewählten Wert.
3. Um die Auswahl einzugrenzen, fügen Sie unter **Nur Datensätze, die diesen Filter erfüllen** Filter hinzu, zum Beispiel einen Betrag größer als 1.000.
4. Unter **Quellen** legen Sie fest, ob Importe und die Postfach-Synchronisierung mitzählen.
5. Veröffentlichen Sie die Sequenz.
6. Öffnen Sie die Karte als Inhaber oder Administrator noch einmal und klicken Sie auf **Einschalten**.
::::

## Die Treffer prüfen

Jeder Treffer wartet unter **Empfänger**, bis jemand auf **Annehmen und starten** oder **Verwerfen** klickt. Die Person, die den Auslöser eingeschaltet hat, bekommt eine Benachrichtigung im **Posteingang**.

Wenn Sie dem Auslöser vertrauen, klicken Sie auf **Selbst starten**. Jeder eindeutige Treffer startet dann ohne Prüfung, und Sie sind für den Lauf zuständig. Ein Treffer, der eine Entscheidung braucht, wartet weiterhin, zum Beispiel eine Verkaufschance ohne Person.

## Grenzen und was nicht geht

| Grenze | Details |
|---|---|
| Vorhandene Einträge | Nur Einträge, die sich ändern, nachdem der Auslöser eingeschaltet ist. Einträge, die schon passen, werden nie vorgeschlagen |
| Felder | Nur Felder mit Einzelauswahl |
| Datum im Filter | Genaue Daten. Ein mitlaufender Zeitraum wie „diese Woche“ ist nicht möglich |
| Neue Version | Startet mit ausgeschaltetem Auslöser |
| **Neue Aufnahmen** aus | Der Auslöser wartet |
| Postfach | Ein Lauf, den ein Auslöser startet, sendet aus dem Standardpostfach der zuständigen Person |
| Schritte, die ohne Person laufen | Brauchen weiterhin ihre eigene [Aktivierung](/de/help/sequences/let-steps-run-without-a-person) |
