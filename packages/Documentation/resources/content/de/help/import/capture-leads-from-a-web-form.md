---
title: Leads aus einem Webformular erfassen
description: Relaticle hat keinen Formular-Builder. Maxforms verbindet sich mit Relaticle Cloud und legt pro Einsendung die verknüpften Einträge an, die Sie wählen.
order: 5
updated: "2026-12-04"
related: [help/import/update-existing-records, docs/rest-api/overview, help/ai-assistant/connect-claude-or-chatgpt]
source: 3dcf8b068089
---

Maxforms, ein Formular-Builder, verbindet sich mit Relaticle Cloud und macht aus jeder Formulareinsendung verknüpfte Einträge, die Sie pro Formular einschalten: ein Unternehmen, eine Person, eine Verkaufschance, eine Notiz und eine Aufgabe. Verbinden Sie es im Reiter **Integrate** des Formulars in Maxforms und bestätigen Sie es einmal in Relaticle mit **Autorisieren**.

:::who
{{ fact:roles.can.records.create }} Maxforms schreibt als die Person, die es verbunden hat.
:::

::::steps
1. Öffnen Sie in Maxforms den Reiter **Integrate** des Formulars, suchen Sie die Karte **Relaticle** und klicken Sie auf **Connect**.
2. Klicken Sie auf **Connect New Account** und melden Sie sich bei Relaticle an, falls gefragt.
3. Wählen Sie auf der Relaticle-Seite unter **Welcher Arbeitsbereich?** den Arbeitsbereich, wenn Sie zu mehreren gehören, und klicken Sie auf **Autorisieren**.
4. Schalten Sie zurück in Maxforms unter **What each submission creates** die gewünschten Einträge ein, etwa **Create Company**, und ordnen Sie jedes Relaticle-Attribut einer Formularantwort zu. Ihre benutzerdefinierten Attribute stehen neben den eingebauten.
5. Speichern Sie, senden Sie eine Testeinsendung und öffnen Sie die neuen Einträge in Relaticle.
::::

Maxforms zeigt seine Bezeichnungen auf Englisch.

## Was eine Einsendung anlegt

| Eintrag | Was er meist enthält |
|---|---|
| Unternehmen | Die Organisation der einsendenden Person |
| Person | Die einsendende Person, verknüpft mit dem Unternehmen |
| Verkaufschance | Was das Formular eröffnet, verknüpft mit dem Unternehmen und der Person |
| Notiz | Die Antworten, angehängt an die Einträge oben |
| Aufgabe | Eine Nachfassaufgabe, genauso angehängt |

Ein Formular, das nur eine Person und eine Notiz braucht, legt nur diese beiden an.

## Doppelte Personen und Unternehmen vermeiden

Maxforms kann eine Person oder ein Unternehmen finden, das Sie schon haben, statt ein zweites anzulegen. Personen werden über **E-Mail-Adressen** abgeglichen und Unternehmen über **Domains**, weil keine zwei Einträge eine E-Mail-Adresse oder Domain teilen.

Ordnen Sie in den Relaticle-Einstellungen des Formulars in Maxforms die E-Mail-Antwort **E-Mail-Adressen** zu und wählen Sie **E-Mail-Adressen** unter **Match existing people by**. Machen Sie es mit **Domains** für Unternehmen genauso. Bei einer erneuten Einsendung werden dann die Person und das Unternehmen aktualisiert. Verkaufschance, Notiz und Aufgabe kommen jedes Mal neu hinzu.

## Die Verbindung ansehen oder widerrufen

Öffnen Sie **Zugriffstoken** über das Menü Ihres Avatars. Maxforms steht unter **KI-Konnektoren** mit dem Arbeitsbereich, in den es schreibt. **Widerrufen** beendet seinen Zugriff sofort für jedes verbundene Formular, und neue Einsendungen kommen nicht mehr an, bis Sie es wieder verbinden.

## Grenzen und was nicht geht

| Grenze | Details |
|---|---|
| Formular-Builder | Relaticle hat keinen eigenen Formular-Builder. Das Formular liegt in [Maxforms](https://maxforms.com/integrations/relaticle) |
| Nur Relaticle Cloud | Maxforms kann sich nicht mit einer selbst gehosteten Installation verbinden. Eine selbst gehostete Installation kann Formulardaten über die [REST API](/de/developers/rest-api#eine-person-oder-ein-unternehmen-per-upsert-schreiben) annehmen, deren Upsert-Endpunkte eine Person oder ein Unternehmen über ein eindeutiges Attribut aktualisieren |
| Berechtigungen | Maxforms fragt, ob es Ihre Einträge lesen sowie erstellen und aktualisieren darf. Es kann nichts löschen |
| Ein Arbeitsbereich | Jede Verbindung schreibt in den einen Arbeitsbereich, der bei **Autorisieren** gewählt wurde |
| Pausierte Arbeitsbereiche | Ein pausierter Arbeitsbereich lässt sich nicht wählen. Einsendungen an einen Arbeitsbereich, der später pausiert, schlagen fehl, bis er wieder abonniert ist |
| Aktualisierungen | Nur Personen und Unternehmen werden aktualisiert. Verkaufschancen, Notizen und Aufgaben kommen bei jeder Einsendung neu hinzu |
