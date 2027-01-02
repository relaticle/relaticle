---
title: Arbeitsbereich umbenennen, erstellen, löschen
description: Der Inhaber benennt einen Arbeitsbereich um und löscht ihn mit Frist zum Abbrechen. Arbeitsbereich erstellen legt einen mit eigenen Einträgen an.
order: 2
updated: "2026-12-25"
related: [help/workspace/manage-members-and-roles, help/workspace/billing-and-plans, help/records/export-your-data]
source: 363f1b7bb71d
---

Der Inhaber benennt einen Arbeitsbereich unter **Einstellungen des Arbeitsbereichs**, **Allgemein** um und löscht ihn dort mit {{ fact:deletion.grace_days }} Tagen Frist zum Abbrechen, außer dem persönlichen Arbeitsbereich oder einem mit von Relaticle abgerechnetem Tarif. **Arbeitsbereich erstellen** im Menü unter seinem Namen legt einen weiteren mit eigenen Einträgen, Mitgliedern und Tarif an, bis zu {{ fact:workspaces.max_owned }} als Inhaber.

## Umbenennen

:::who
{{ fact:roles.can.workspace.manage }}
:::

::::steps
1. Klicken Sie oben in der Seitenleiste auf den Namen Ihres Arbeitsbereichs und dann auf **Einstellungen des Arbeitsbereichs**. Der Tab **Allgemein** öffnet sich.
2. Ändern Sie **Name des Arbeitsbereichs**, **Slug des Arbeitsbereichs** oder beides. Der Slug erlaubt nur Kleinbuchstaben, Zahlen und Bindestriche.
3. Klicken Sie auf **Speichern**.
::::

![Der Abschnitt mit den Feldern für Name und Slug des Arbeitsbereichs, dem URL-Präfix des Slugs und seinem Formathinweis](/help-assets/workspace/rename-or-delete-your-workspace-1.png)

Der Slug ist der Teil jeder URL des Arbeitsbereichs nach der Domain. Alte Links und Lesezeichen funktionieren nicht mehr, sobald Sie ihn ändern, teilen Sie also die neue Adresse.

Enthält Ihr Tarif Sequenzen, finden Inhaber und Administratoren auf diesem Tab auch **Postanschrift**. Sie steht unter jeder E-Mail, die eine [Sequenz](/de/help/sequences/let-steps-run-without-a-person#was-jede-e-mail-enthält) sendet.

## Einen weiteren Arbeitsbereich erstellen

::::steps
1. Klicken Sie oben in der Seitenleiste auf den Namen Ihres Arbeitsbereichs und dann auf **Arbeitsbereich erstellen**.
2. Füllen Sie die Felder **Unternehmensname** und **Kürzel des Arbeitsbereichs** aus, wobei das Kürzel zum Slug wird, und klicken Sie auf **Weiter**.
3. Erscheint ein Schritt für ein Postfach, verbinden Sie eines oder überspringen Sie ihn. Wählen Sie dann, wofür Sie Relaticle nutzen, laden Sie Ihr Team ein, wenn Sie möchten, und klicken Sie auf **Loslegen**.
::::

Einträge, benutzerdefinierte Attribute, Mitglieder und Tarife bleiben in dem Arbeitsbereich, zu dem sie gehören. Ihr eigenes Profil und Ihre Anmeldeeinstellungen sind in jedem Arbeitsbereich gleich. Das Menü unter dem Namen des Arbeitsbereichs listet jeden Arbeitsbereich, dem Sie angehören, und ein Klick wechselt dorthin.

## Löschen

:::who
{{ fact:roles.can.workspace.manage }}
:::

::::steps
1. Scrollen Sie unter **Einstellungen des Arbeitsbereichs**, **Allgemein** zum Abschnitt **Arbeitsbereich löschen** und klicken Sie auf **Arbeitsbereich löschen**.
2. Klicken Sie im Dialog erneut auf **Arbeitsbereich löschen**. Der Abschnitt zeigt dann das Löschdatum und die Schaltfläche **Löschung abbrechen**.
::::

Nach {{ fact:deletion.grace_days }} Tagen werden der Arbeitsbereich, seine Einträge und seine benutzerdefinierten Attribute endgültig entfernt. Wenn Sie Ihre Einträge behalten möchten, exportieren Sie sie vorher, wie unter [Einträge als CSV oder Excel exportieren](/de/help/records/export-your-data) beschrieben. Das Planen der Löschung widerruft außerdem alle offenen Einladungen, und bei Relaticle Cloud kündigt es das Abonnement zum Ende des bezahlten Zeitraums.

Klicken Sie auf **Löschung abbrechen** und dann auf **Bestätigen**, um den Arbeitsbereich mit allen Daten zu behalten. Bei Relaticle Cloud startet das gekündigte Abonnement dadurch nicht neu. Solange der bezahlte Zeitraum läuft, wählen Sie auf der Seite **Abrechnung** die Schaltfläche mit dem Namen Ihres Tarifs, etwa **Cloud Pro behalten**. Ist er abgelaufen, abonnieren Sie erneut.

Ihren ursprünglichen persönlichen Arbeitsbereich können Sie auf dieser Seite nicht löschen. Er wird mit Ihrem Konto gelöscht.

## Grenzen und was nicht geht

| Grenze | Details |
|---|---|
| Wer | Nur der Inhaber benennt einen Arbeitsbereich um oder löscht ihn, und nur er sieht **Arbeitsbereich löschen** |
| Persönlicher Arbeitsbereich | Der erste Arbeitsbereich, den Sie erstellt haben, lässt sich hier nicht löschen, deshalb fehlt dort der Abschnitt |
| Von Relaticle abgerechneter Tarif | Der Arbeitsbereich lässt sich erst löschen, wenn wir den Tarif beenden |
| Frist | {{ fact:deletion.grace_days }} Tage, danach lässt sich die Löschung nicht rückgängig machen |
| Arbeitsbereiche, deren Inhaber Sie sind | Bis zu {{ fact:workspaces.max_owned }}. **Arbeitsbereich erstellen** zeigt dann „Limit für Arbeitsbereiche erreicht“ |
| Name | Darf keinen Weblink enthalten. Eine einfache Domain wie `acme.com` ist erlaubt |
| Slug | Kleinbuchstaben, Zahlen und Bindestriche, nicht von einem anderen Arbeitsbereich belegt und kein reserviertes Wort |
| Einladungen | Solange eine Löschung geplant ist, lassen sich keine senden |
