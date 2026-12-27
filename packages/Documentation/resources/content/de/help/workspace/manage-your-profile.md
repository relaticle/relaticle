---
title: Ihr Profil verwalten
description: Unter Einstellungen hinter Ihrem Avatar ändern Sie Name, E-Mail, Foto, Sprache, Passwort und Anmeldemethoden, und das für jeden Arbeitsbereich.
order: 4
updated: "2026-12-24"
related: [help/workspace/manage-members-and-roles, help/tasks-and-notes/work-with-tasks]
source: '927e40852378'
---

Öffnen Sie **Einstellungen** im Menü hinter Ihrem Avatar, um Name, E-Mail-Adresse, Foto, Zeitzone, Sprache, Passwort und Anmeldemethoden zu ändern. Diese Einstellungen gehören Ihnen und nicht einem Arbeitsbereich, deshalb gelten sie in jedem Arbeitsbereich, dem Sie beitreten.

::::steps
1. Klicken Sie oben rechts auf Ihren Avatar und dann auf **Einstellungen**. Der Tab **Profil** öffnet sich.
2. Ändern Sie **Foto**, **Name**, **E-Mail**, **Zeitzone** oder **Sprache**.
3. Klicken Sie auf **Speichern**.
::::

## Profilinformationen

Schneiden Sie ein neues Foto im Editor zu, oder klicken Sie auf **Foto entfernen**, um wieder Ihre Initialen zu zeigen. Für eine neue E-Mail-Adresse bestätigen Sie Ihre Identität, dann geht ein Bestätigungslink an die neue Adresse. Die Änderung gilt, sobald Sie diesen Link öffnen.

**Zeitzone** legt fest, wie jedes Datum und jede Uhrzeit in der App für Sie angezeigt werden, und jedes Mitglied behält seine eigene. **Sprache** legt die Sprache der App, Ihrer E-Mails und Ihrer Benachrichtigungen fest.

Im Tab **Erscheinungsbild** neben **Profil** wählen Sie ein helles, dunkles oder System-**Design** und eine **Akzentfarbe** für den Browser, den Sie gerade nutzen.

## Passwort

Geben Sie im Tab **Sicherheit** ein **Neues Passwort** ein, bestätigen Sie es, klicken Sie auf **Speichern** und bestätigen Sie Ihre Identität. Ein Konto, das sich nur mit Google oder Microsoft anmeldet, zeigt an derselben Stelle **Passwort festlegen**. Wenn Sie Ihr Passwort ändern oder zurücksetzen, werden Ihre anderen Geräte abgemeldet. Nach dem Zurücksetzen nennt Ihnen Relaticle per E-Mail die übrigen Anmeldemethoden Ihres Kontos.

## Passkeys

Mit einem Passkey melden Sie sich per Face ID, Touch ID oder Bildschirmsperre Ihres Geräts an, statt mit einem Passwort. **Passkeys** listet Ihre Passkeys auf, mit dem Datum, an dem jeder hinzugefügt und zuletzt genutzt wurde.

**Passkey hinzufügen** bestätigt Ihre Identität und übergibt dann an Ihren Browser oder Passwort-Manager, der den Schlüssel erstellt. Relaticle benennt ihn nach dem erkannten Authenticator, und mit **Umbenennen** geben Sie ihm stattdessen den Namen des Geräts. **Entfernen** nimmt einen Passkey von Ihrem Konto, aber nicht Ihre letzte Anmeldemethode. Fügen Sie vorher einen weiteren Passkey hinzu, legen Sie ein Passwort fest oder verbinden Sie Google oder Microsoft.

Bei der nächsten Anmeldung geben Sie Ihre E-Mail-Adresse ein und fahren fort, dann erscheint die Passkey-Abfrage von selbst.

## Anmeldekonten

**Anmeldekonten** zeigt die Google- und Microsoft-Konten, die Ihr Relaticle-Konto öffnen. **Google-Anmeldung hinzufügen** und **Microsoft-Anmeldung hinzufügen** bestätigen Ihre Identität und lassen Sie dann ein Konto auswählen. Sie können mehrere verbinden, etwa ein privates und ein berufliches Google-Konto.

Eine neue E-Mail-Adresse ändert diese Konten nicht. Hat Ihre neue Adresse ein eigenes Google-Konto, verbinden Sie es hier, bevor Sie sich damit anmelden. Mit **Trennen** meldet Sie ein Konto nicht mehr an, aber Ihre letzte Anmeldemethode bleibt. Relaticle schickt Ihnen eine E-Mail, wenn ein Konto verbunden oder getrennt wird.

Diese Konten dienen nur der Anmeldung. Um ein Postfach zu synchronisieren, [verbinden Sie Ihr Google-Konto](/de/help/email-and-calendar/connect-your-google-account) in den **Einstellungen des Arbeitsbereichs**.

Wenn Sie Ihr Google- oder Microsoft-Konto nicht mehr verwenden können, geben Sie auf der Anmeldeseite Ihre E-Mail-Adresse ein und wählen Sie **Passwort zurücksetzen**.

## Ihre Identität bestätigen

Bei sensiblen Änderungen bestätigen Sie Ihre Identität mit einem Passkey, Ihrem Passwort oder mit Google oder Microsoft, wenn Sie sich so anmelden. Mit Passwort oder Anbieter geben Sie zusätzlich einen Authenticator-Code ein, wenn die Zwei-Faktor-Authentifizierung aktiv ist.

## Zwei-Faktor-Authentifizierung

Klicken Sie unter **Zwei-Faktor-Authentifizierung** auf **Aktivieren**, bestätigen Sie Ihre Identität, scannen Sie den Code mit Ihrer Authenticator-App und geben Sie deren sechsstelligen Code ein. Speichern Sie Ihre Wiederherstellungscodes, bevor Sie den Dialog schließen.

Eine Anmeldung mit Passkey zählt als Zwei-Faktor-Authentifizierung. Solange sie aktiv ist, verlangt eine Anmeldung mit Passwort, Google oder Microsoft zusätzlich einen Authenticator-Code, und ein Wiederherstellungscode ersetzt ihn, wenn Sie die App nicht erreichen.

## Browsersitzungen

**Browsersitzungen** listet die Geräte und Browser, auf denen Sie angemeldet sind, mit ihrer letzten Aktivität. **Andere Browsersitzungen abmelden** meldet alle ab, außer dem Gerät, das Sie gerade nutzen. Wenn Sie vergessen haben, sich an einem fremden Rechner abzumelden, starten Sie die Abmeldung von einem anderen Gerät aus.

Auf einer selbst gehosteten Installation, die Sitzungen in Redis speichert, kann diese Abmeldung andere Sitzungen nicht beenden. Jede endet nach zwei Stunden ohne Aktivität, der Standard-Sitzungsdauer. Ändern Sie Ihr Passwort, um ein Gerät sofort abzumelden.

## Benachrichtigungen

Der Tab **Benachrichtigungen** schaltet die tägliche Zusammenfassung überfälliger und heute fälliger Aufgaben ein oder aus und wählt App- oder E-Mail-Benachrichtigungen für Aufgabenzuweisungen, Anfragen zum E-Mail-Zugriff und geteilte E-Mails. [Eine Aufgabe erstellen und zuweisen](/de/help/tasks-and-notes/work-with-tasks) erklärt die Benachrichtigungen zu Aufgaben.

## Ihr Konto löschen

Um die Löschung Ihres Kontos zu beantragen, schreiben Sie an [privacy@relaticle.com](mailto:privacy@relaticle.com) oder [kontaktieren Sie uns](/de/contact). Bei einer selbst gehosteten Installation wenden Sie sich an die Person, die sie verwaltet.

Wenn unten im **Profil** **Konto löschen** erscheint, können Sie die Löschung selbst planen. Geben Sie die E-Mail-Adresse Ihres Kontos ein und bestätigen Sie Ihre Identität, dann wird die Löschung {{ fact:deletion.grace_days }} Tage später angesetzt. Melden Sie sich in dieser Zeit an und wählen Sie **Mein Konto behalten**, um sie abzubrechen.

Nach der Frist wird Ihr Konto endgültig entfernt, mit jedem Arbeitsbereich, dessen Inhaber Sie sind, und seinen Einträgen. Einträge, die Sie in Arbeitsbereichen anderer angelegt haben, bleiben bestehen.

## Grenzen und was nicht geht

| Grenze | Details |
|---|---|
| Name | Darf keinen Weblink enthalten. Eine einfache Domain wie `acme.com` ist erlaubt |
| Neue E-Mail-Adresse | Gilt erst, wenn Sie den Bestätigungslink an diese Adresse öffnen |
| Letzte Anmeldemethode | Lässt sich nicht entfernen. Fügen Sie vorher einen Passkey hinzu, legen Sie ein Passwort fest oder verbinden Sie Google oder Microsoft |
| **Konto löschen** | Erscheint nur, wenn die Installation die Funktion aktiviert hat. Sonst schreiben Sie uns oder nehmen Kontakt auf |
| Arbeitsbereiche mit weiteren Mitgliedern, deren Inhaber Sie sind | Blockieren die Kontolöschung, bis Sie die Mitglieder entfernen oder diese Arbeitsbereiche löschen |
| Arbeitsbereich mit einem von Relaticle abgerechneten Tarif | Blockiert die Kontolöschung, bis wir den Tarif beenden |
| Frist bis zur Löschung | {{ fact:deletion.grace_days }} Tage |
