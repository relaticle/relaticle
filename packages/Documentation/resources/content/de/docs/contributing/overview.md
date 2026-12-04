---
title: Code zu Relaticle beitragen
description: Richten Sie Relaticle mit PostgreSQL und Redis lokal ein. Prüfen Sie Ihre Änderung und öffnen Sie einen Pull Request, den CI vollständig testet.
order: 4
updated: "2026-12-04"
related: [docs/self-hosting/overview, docs/rest-api/overview, docs/mcp/overview]
source: ed7d1218fe66
---

Klonen Sie das Repository, führen Sie `composer app-install` aus und wählen Sie PostgreSQL, dann starten Sie die App mit `composer dev` unter `http://localhost:8000/app`. Führen Sie vor dem Push `composer test:affected` für die Tests aus, die Ihre Änderung berührt, und überlassen Sie die vollständige Testsuite der CI in Ihrem Pull Request.

Relaticle ist eine Laravel-13-App auf PHP 8.5, mit Filament 5, Livewire 4 und PostgreSQL. `AGENTS.md` im Stammverzeichnis des Repositorys enthält die Regeln des Projekts. Die Architekturtests in `tests/Arch` und PHPStan setzen viele davon durch.

## Voraussetzungen

- PHP 8.5 mit den Erweiterungen `intl`, `pdo_pgsql`, `redis`, `gd`, `bcmath`, `mbstring` und `xml`. Das Installationsprogramm bricht außerdem ab, wenn `pdo_sqlite` fehlt.
- PostgreSQL 17 oder neuer.
- Redis. Der Cache und der Horizon-Queue-Worker nutzen es.
- Node.js 22.22 oder neuer, mit pnpm.
- Composer 2.
- Die GitHub CLI, angemeldet mit `gh auth login`. `composer test:affected` lädt damit die Test-Baseline herunter.

## Eine lokale Kopie einrichten

::::steps
1. Forken Sie Relaticle auf GitHub. Klonen Sie dann das Haupt-Repository und fügen Sie Ihren Fork als zweites Remote hinzu:

   ```bash
   git clone https://github.com/Relaticle/relaticle.git
   cd relaticle
   git remote add fork https://github.com/YOUR-USERNAME/relaticle.git
   ```

   Lassen Sie `origin` auf `relaticle/relaticle` zeigen. `composer test:affected` liest die Test-Baseline des Repositorys, auf das `origin` zeigt.

2. Legen Sie eine Datenbank für die App und eine für die Tests an:

   ```bash
   createdb relaticle
   createdb relaticle_testing
   ```

3. Kopieren Sie die Umgebungsdatei:

   ```bash
   cp .env.example .env
   ```

   Sie verbindet sich als `postgres` auf `127.0.0.1:5432` mit der Datenbank `relaticle`. Ändern Sie `DB_USERNAME` und `DB_PASSWORD`, wenn Ihre PostgreSQL-Zugangsdaten abweichen. Setzen Sie dann `QUEUE_CONNECTION=redis`, denn `composer dev` startet Horizon, und Horizon liest nur Redis-Queues. Mit `database` bleiben Jobs in der Queue, etwa Importe und Benachrichtigungen, in der Tabelle `jobs` liegen und laufen nie.

4. Führen Sie das Installationsprogramm aus und wählen Sie **PostgreSQL**, wenn es nach der Datenbank fragt:

   ```bash
   composer app-install
   ```

   Es installiert die Composer- und pnpm-Pakete, erzeugt den App-Schlüssel, führt die Migrationen aus, baut das Frontend und verlinkt den Speicher. Beantworten Sie **Install demo data?** mit Ja, um Beispieleinträge und Test-Logins zu erhalten. SQLite ist die Voreinstellung des Installationsprogramms, und die Migrationen schlagen damit fehl.

5. Starten Sie die App:

   ```bash
   composer dev
   ```

   Das startet den Webserver, den Horizon-Queue-Worker, die Log-Ausgabe und Vite zusammen. Wenn einer davon stoppt, stoppen alle vier.

6. Öffnen Sie `http://localhost:8000/app`. Mit Demodaten melden Sie sich als `owner@relaticle.test` mit dem Passwort `password` an.
::::

Die Tests lesen `.env.testing`, die sich als `root` ohne Passwort mit `relaticle_testing` verbindet. Wenn Ihre PostgreSQL-Zugangsdaten abweichen, exportieren Sie `DB_USERNAME` und `DB_PASSWORD` in Ihrer Shell, bevor Sie Tests ausführen. Werte aus der Shell haben Vorrang vor der Datei.

## Wo der Code liegt

Relaticle ist ein modularer Monolith. Das CRM liegt in `app/`, und jedes eigenständige Teilsystem ist ein Paket unter `packages/` mit dem Namespace `Relaticle\<Name>`.

| Pfad | Enthält |
|---|---|
| `app/` | Das CRM: Models, Actions, Queries, das App-Panel, die REST API und den MCP-Server |
| `packages/Chat` | Rela, den integrierten KI-Assistenten |
| `packages/EmailIntegration` | E-Mail- und Kalender-Synchronisierung |
| `packages/ImportWizard` | CSV-Importe |
| `packages/Documentation` | Diese Entwicklerleitfäden und die Hilfe |
| `packages/SystemAdmin` | Das interne Admin-Panel |
| `packages/OnboardSeed` | Beispieldaten für neue Arbeitsbereiche |
| `packages/Cloud` | Das gehostete Geschäft hinter relaticle.com, unter eigener Lizenz |

Geschäftsvorgänge sind Action-Klassen in `app/Actions/<Domain>/`, und jede hat eine `execute()`-Methode. Wiederverwendbare Lesezugriffe sind Query-Klassen in `app/Queries/`. Controller, Filament-Klassen, Livewire-Komponenten und MCP-Tools rufen sie auf und enthalten keine Geschäftslogik. Ein einfaches Filament-Formular zum Erstellen oder Bearbeiten ohne Seiteneffekte ist die Ausnahme. PHPStan meldet jeden anderen Eloquent-Schreibzugriff in diesen Klassen als Fehler. Ausgenommen sind ältere Dateien, die `phpstan.neon` aufführt.

`packages/Cloud` wird nur mit `RELATICLE_CLOUD=true` geladen, und die Tests schalten es ein. Benutzerdefinierte Attribute kommen aus dem separaten Paket `relaticle/custom-fields`.

## Ihre Änderung prüfen

Formatieren Sie während der Arbeit die geänderten Dateien und führen Sie die Tests aus, die Ihre Änderung berührt:

```bash
vendor/bin/pint --dirty
composer test:affected
```

`composer test:affected` wählt die Tests aus der Baseline, die CI auf `main` aufzeichnet. `composer test:affected -- --plan` listet sie auf und führt nichts aus. Es nennt auch geänderte Dateien, die die Coverage nicht zuordnen kann, etwa in `config/` und `routes/`. Wählen Sie deren Tests von Hand. Es bricht ab, wenn die Änderung mehr als 60 Testdateien berührt oder keine Baseline zu Ihrem Checkout passt. Führen Sie dann die Testdateien aus, die Sie geändert haben, und die Tests, die die geänderten Klassen nutzen (`grep -rl 'ClassName' tests` findet sie):

```bash
php artisan test --compact tests/Feature/Path/To/YourTest.php
```

Einmal vor dem Push:

```bash
composer test:refactor
vendor/bin/phpstan analyse
composer test:lint
composer test:arch
```

CI führt bei jedem Push in einen Pull Request Lint, Rector, PHPStan, Type Coverage, die vollständige Testsuite und die Browsertests aus. Der Workflow `Tests` entscheidet, ob ein Pull Request gemergt werden kann. Führen Sie `composer test`, `composer test:pest`, `composer test:pest:full`, `composer test:type-coverage` oder `composer test:browser` nicht aus, um einen Push zu bestätigen. CI führt sie auf dem Commit aus, den Sie gepusht haben.

Wenn Ihre Änderung eine Seite betrifft, führen Sie die Browsertests dafür in Chromium und dann in WebKit aus:

```bash
pnpm exec playwright install chromium webkit
php artisan test --compact tests/Browser/Path/To/PageTest.php
php artisan test --compact tests/Browser/Path/To/PageTest.php --browser safari
```

## Tests schreiben

- Tests liegen in den Suites, die `phpunit.xml` deklariert: meist `tests/Feature`, dazu `tests/Browser`, `tests/Smoke`, `tests/Arch`, `tests/PHPStan` und `packages/Cloud/tests`. `tests/Evals` lässt Rela auf echten Modellen laufen und kostet Geld, deshalb führt der Workflow `Tests` es nie aus. Es gibt keine Unit-Suite, und `tests/Arch/TestSuiteIntegrityTest.php` schlägt bei einer Testdatei außerhalb einer deklarierten Suite fehl.
- Testen Sie eine Action, einen Service oder ein Enum über den echten Einstiegspunkt: einen API-Endpunkt, eine Filament-Resource oder eine Livewire-Komponente.
- Zu einem Bugfix gehört ein Test, der ohne den Fix fehlschlägt.
- Erweitern Sie die Testdatei, die die Klasse bereits abdeckt, bevor Sie eine neue anlegen.
- Deklarieren Sie jeden Parameter- und Rückgabetyp. CI schlägt unter 100 % Type Coverage fehl.
- Migrationen bekommen keine Tests. Sie haben nur eine `up()`-Methode und zielen nur auf PostgreSQL.

## Einen Pull Request öffnen

::::steps
1. Erstellen Sie einen Branch von `main` und benennen Sie ihn nach der Änderung, etwa `feat/opportunity-stages` oder `fix/import-encoding`.
2. Schreiben Sie Commit-Nachrichten im Conventional-Commits-Format, etwa `fix: keep the stage when an import updates an opportunity`.
3. Pushen Sie den Branch in Ihren Fork:

   ```bash
   git push fork feat/opportunity-stages
   ```

4. Öffnen Sie auf `relaticle/relaticle` einen Pull Request gegen `main`. Füllen Sie die Vorlage aus: was sich geändert hat, warum, wie Sie es geprüft haben, und die Checkliste. Fügen Sie für alles Sichtbare Vorher-nachher-Screenshots hinzu.
5. Akzeptieren Sie bei Ihrem ersten Pull Request das Contributor License Agreement. Posten Sie diesen Kommentar im Pull Request:

   ```text
   I have read the Relaticle CLA version 1.0 and I agree to it
   ```

6. Beheben Sie, was CI meldet, und pushen Sie erneut. Eine Maintainerin oder ein Maintainer prüft jeden Pull Request.
::::

Ein Pull Request folgt außerdem diesen Regeln, und CI prüft die meisten davon:

- Setzen Sie jeden sichtbaren Text in `__()`. Führen Sie `php artisan lang:extract` aus und ergänzen Sie dann die deutschen, spanischen und französischen Werte. PHPStan schlägt bei einer fest codierten Beschriftung fehl, und `tests/Arch/TranslationsTest.php` bei einer fehlenden Übersetzung.
- Kein Geviertstrich in Code, Texten, Kommentaren oder Commit-Nachrichten. `tests/Arch/ConventionsTest.php` schlägt bei einem in Quell- und Inhaltsdateien fehl.
- Beschränken Sie einen Pull Request auf eine Änderung.

## Fehlerbehebung

### `composer dev` stoppt sofort

`composer dev` stoppt alle vier Prozesse, wenn einer fehlschlägt. Scrollen Sie zum ersten Fehler und prüfen Sie, ob PostgreSQL und Redis laufen.

### Die Queue führt alten Code aus

Horizon hält Klassen im Speicher, bis sein Worker neu startet. Installieren Sie `watchexec`, dann startet `composer dev` den Worker nach jeder PHP-Änderung in `app`, `packages`, `config` oder `routes` neu. Ohne das Tool stoppen Sie `composer dev` und starten es erneut.

### Unable to locate file in Vite manifest

Führen Sie `pnpm run build` aus, oder lassen Sie `composer dev` laufen, damit Vite die Assets ausliefert.

### `composer test:affected` verlangt eine Anmeldung

Führen Sie `gh auth login` aus. Der Befehl lädt die Test-Baseline über die GitHub CLI herunter.

## Grenzen und was nicht möglich ist

| Grenze | Detail |
|---|---|
| Datenbank | Nur PostgreSQL. Das Installationsprogramm bietet SQLite als Voreinstellung an, und die Migrationen schlagen damit fehl |
| Vollständige Testsuite | Läuft in CI bei jedem Push in einen Pull Request, nie lokal zur Bestätigung eines Pushs |
| `composer test:affected` | Braucht die angemeldete GitHub CLI und `origin` auf `relaticle/relaticle`. Es bricht ab über 60 Testdateien |
| WebKit-Browsertests | CI überspringt sie bei Pull Requests, führen Sie sie also für eine geänderte Seite selbst aus |
| Demodaten | Die bezahlten Test-Logins erhalten nur dann ein Abonnement, wenn `STRIPE_SECRET` in `.env` ein Stripe-Testschlüssel ist. Ohne ihn haben sie kein Abonnement |
| `packages/Cloud` | Die Lizenz erlaubt Kopieren und Ändern für Entwicklung und Tests. Für den Produktionsbetrieb braucht es eine Vereinbarung mit Relaticle |
| Mergen | Braucht ein akzeptiertes CLA und bestandene Prüfungen. Eine Maintainerin oder ein Maintainer mergt |
