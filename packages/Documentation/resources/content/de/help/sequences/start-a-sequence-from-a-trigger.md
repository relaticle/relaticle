---
title: Eine Sequenz mit einem Auslöser starten
description: Schlagen Sie einen Eintrag für eine Sequenz vor, wenn er erstellt wird oder ein Feld wechselt. Prüfen Sie jeden Treffer oder lassen Sie klare selbst starten.
order: 5
updated: "2026-12-24"
related: [help/sequences/enroll-people-in-a-sequence, help/sequences/let-steps-run-without-a-person, help/custom-attributes/edit-the-options-in-a-select-field]
source: c446f9c87697
---

Öffnen Sie die Sequenz und klicken Sie auf der ersten Karte auf **Auslöser hinzufügen**. Jeder neue Treffer wartet dann auf Ihre Prüfung, bevor etwas startet.

:::who
{{ fact:roles.can.members.manage }} Mitglieder können den Auslöser einrichten, und ein Inhaber oder Administrator schaltet ihn ein.
:::

Zum Beispiel wechselt eine Verkaufschance zu Angebot, und die Sequenz "Nachfassen zum Angebot" schlägt sie vor.

## Einrichten

::::steps
1. Klicken Sie im Editor auf der ersten Karte auf **Auslöser hinzufügen**.
2. Wählen Sie **Datensatztyp** und **Ereignis**: Ein Eintrag wird erstellt, oder ein Feld mit Einzelauswahl wechselt auf einen von Ihnen gewählten Wert.
3. Um die Auswahl einzugrenzen, fügen Sie unter **Nur Datensätze, die diesen Filter erfüllen** Filter hinzu, zum Beispiel einen Betrag größer als 1.000.
4. Unter **Quellen** legen Sie fest, ob Importe und die Postfach-Synchronisierung mitzählen.
5. Veröffentlichen Sie die Sequenz.
6. Öffnen Sie die Karte als Inhaber oder Administrator noch einmal und klicken Sie auf **Einschalten**.
::::

## Die Treffer prüfen

Jeder Treffer wartet unter **Empfänger**, bis jemand auf **Annehmen und starten** oder **Verwerfen** klickt. Die Person, die den Auslöser eingeschaltet hat, bekommt eine Benachrichtigung im **Posteingang**.

Wenn Sie dem Auslöser vertrauen, klicken Sie auf **Selbst starten**. Jeder klare Treffer startet dann ohne Prüfung, und Sie sind für den Durchlauf zuständig. Ein Treffer, der eine Entscheidung braucht, wartet weiterhin, zum Beispiel eine Verkaufschance ohne Person.

## Grenzen und was nicht geht

| Grenze | Details |
|---|---|
| Vorhandene Einträge | Nur Einträge, die sich ändern, nachdem der Auslöser an ist. Einträge, die schon passen, werden nie vorgeschlagen |
| Felder | Nur Felder mit Einzelauswahl |
| Datum im Filter | Genaue Daten. Ein mitlaufender Zeitraum wie "diese Woche" ist nicht möglich |
| Neue Version | Startet mit ausgeschaltetem Auslöser |
| **Neue Aufnahmen** aus | Der Auslöser wartet |
| Schritte, die ohne Person laufen | Brauchen weiterhin ihre eigene [Aktivierung](/de/help/sequences/let-steps-run-without-a-person) |
