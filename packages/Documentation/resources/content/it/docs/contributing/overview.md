---
title: Contribuisci al codice di Relaticle
description: Configura Relaticle sul tuo computer con PostgreSQL e Redis. Poi esegui i controlli della tua modifica e apri una pull request che la CI testa per intero.
order: 4
updated: "2027-01-01"
related: [docs/self-hosting/overview, docs/rest-api/overview, docs/mcp/overview]
source: d5284804a84c
---

Clona il repository, esegui `composer app-install`, poi avvia l'app con `composer dev` su `http://localhost:8000/app`. Prima del push, esegui `composer test:affected` per i test che la tua modifica raggiunge, e lascia che la CI esegua la suite completa sulla tua pull request.

Relaticle è un'app Laravel 13 su PHP 8.5 e PostgreSQL. Le sue schermate sono pagine React 19 servite da Inertia 3, e il pannello di amministrazione di sistema usa Filament 5. `AGENTS.md` nella radice del repository contiene le regole del progetto. I test di architettura in `tests/Arch` e PHPStan ne fanno rispettare molte.

## Requisiti

- PHP 8.5 con le estensioni `intl`, `pdo_pgsql`, `redis`, `gd`, `bcmath`, `mbstring` e `xml`.
- PostgreSQL 17 o successivo.
- Redis. Lo usano la cache e il worker della coda Horizon.
- Node.js 22.22 o successivo, con pnpm.
- Composer 2.
- La GitHub CLI, con l'accesso fatto tramite `gh auth login`. `composer test:affected` la usa per scaricare la baseline dei test.

## Configura una copia locale

::::steps
1. Fai un fork di Relaticle su GitHub. Poi clona il repository principale e aggiungi il tuo fork come secondo remote:

   ```bash
   git clone https://github.com/Relaticle/relaticle.git
   cd relaticle
   git remote add fork https://github.com/YOUR-USERNAME/relaticle.git
   ```

   Lascia `origin` su `relaticle/relaticle`. `composer test:affected` legge la baseline dei test del repository a cui punta `origin`.

2. Crea un database per l'app e uno per i test:

   ```bash
   createdb relaticle
   createdb relaticle_testing
   ```

3. Copia il file di ambiente:

   ```bash
   cp .env.example .env
   ```

   Si connette al database `relaticle` come `postgres` su `127.0.0.1:5432`. Cambia `DB_USERNAME` e `DB_PASSWORD` se il tuo utente PostgreSQL è diverso. Imposta già `QUEUE_CONNECTION=redis`, perché `composer dev` avvia Horizon, che legge solo le code Redis. Con `database`, i job in coda come importazioni e notifiche restano nella tabella `jobs` e non vengono mai eseguiti.

4. Esegui l'installer:

   ```bash
   composer app-install
   ```

   Installa i pacchetti Composer e pnpm, genera la chiave dell'app, esegue le migrazioni, compila il frontend e collega lo storage. Rispondi sì a **Install demo data?** per avere record di esempio e accessi di prova.

5. Avvia l'app:

   ```bash
   composer dev
   ```

   Avvia insieme il server web, il worker della coda Horizon, la coda dei log, Vite e Reverb. Quando uno di questi si ferma, si fermano tutti e cinque.

6. Apri `http://localhost:8000/app`. Con i dati demo, accedi come `owner@relaticle.test` con la password `password`.
::::

I test leggono `.env.testing`, che si connette a `relaticle_testing` come `root` senza password. Se il tuo utente PostgreSQL è diverso, esporta `DB_USERNAME` e `DB_PASSWORD` nella shell prima di eseguire i test. I valori della shell hanno la precedenza su quelli del file.

## Dove si trova il codice

Relaticle è un monolite modulare. Il CRM sta in `app/`, e ogni sottosistema autonomo è un pacchetto in `packages/` con il namespace `Relaticle\<Name>`.

| Percorso | Contiene |
|---|---|
| `app/` | Il CRM: modelli, action, query, il pannello dell'app, la REST API e il server MCP |
| `packages/Chat` | Rela, l'assistente IA integrato |
| `packages/EmailIntegration` | La sincronizzazione di email e calendario |
| `packages/ImportWizard` | Le importazioni CSV |
| `packages/Documentation` | Queste guide per sviluppatori e il centro assistenza |
| `packages/SystemAdmin` | Il pannello di amministrazione interno |
| `packages/OnboardSeed` | I dati di esempio per i nuovi spazi di lavoro |
| `packages/Cloud` | Il servizio in hosting dietro relaticle.com, con una licenza propria |

Le operazioni di business sono classi action in `app/Actions/<Domain>/`, e ognuna ha un solo metodo `execute()`. Le letture riutilizzabili sono classi query in `app/Queries/`. Controller, classi Filament e tool MCP le chiamano e non contengono logica di business. Fa eccezione un semplice form Filament di creazione o modifica senza effetti collaterali. PHPStan segnala come errore qualsiasi altra scrittura Eloquent in queste classi, tranne nei file più vecchi elencati in `phpstan.neon`.

`packages/Cloud` si carica solo con `RELATICLE_CLOUD=true`, e i test lo attivano. Gli attributi personalizzati stanno in `packages/CustomAttributes`.

## Controlla la tua modifica

Mentre lavori, formatta i file che hai modificato ed esegui i test che la tua modifica raggiunge:

```bash
vendor/bin/pint --dirty
composer test:affected
```

`composer test:affected` sceglie i test dalla baseline che la CI registra su `main`. `composer test:affected -- --plan` li elenca e non esegue nulla. Indica anche i file modificati che la coverage non sa collocare, come `config/` e `routes/`, quindi scegli i loro test a mano. Si rifiuta di partire quando la modifica raggiunge più di 60 file di test o nessuna baseline corrisponde al tuo checkout. In quel caso esegui i file di test che hai toccato e i test che usano le classi che hai modificato (`grep -rl 'ClassName' tests` li trova):

```bash
php artisan test --compact tests/Feature/Path/To/YourTest.php
```

Una volta, prima del push:

```bash
composer test:refactor
vendor/bin/phpstan analyse
composer test:lint
composer test:arch
```

La CI esegue lint, rector, PHPStan, type coverage, la suite completa di test e i test nel browser a ogni push su una pull request. Il suo workflow `Tests` decide se una pull request può essere unita. Non eseguire `composer test`, `composer test:pest`, `composer test:pest:full`, `composer test:type-coverage` o `composer test:browser` per confermare un push. La CI li esegue sul commit che hai inviato.

Quando la tua modifica tocca una pagina, esegui i test nel browser che la coprono in Chromium, poi in WebKit:

```bash
pnpm exec playwright install chromium webkit
php artisan test --compact tests/Browser/Path/To/PageTest.php
php artisan test --compact tests/Browser/Path/To/PageTest.php --browser safari
```

## Scrivi i test

- I test stanno nelle suite dichiarate in `phpunit.xml`: soprattutto `tests/Feature`, più `tests/Browser`, `tests/Smoke`, `tests/Arch`, `tests/PHPStan` e `packages/Cloud/tests`. `tests/Evals` esegue Rela su modelli reali e costa denaro, quindi il workflow `Tests` non lo esegue mai. Non esiste una suite unit, e `tests/Arch/TestSuiteIntegrityTest.php` fallisce per un file di test fuori da una suite dichiarata.
- Testa una action, un service o un enum dal suo vero punto di ingresso: un endpoint API, una pagina dell'app o una resource Filament.
- Una correzione di bug arriva con un test che fallisce senza la correzione.
- Estendi il file di test che copre già la classe prima di crearne uno nuovo.
- Dichiara ogni tipo di parametro e di ritorno. La CI fallisce sotto il 100% di type coverage.
- Le migrazioni non hanno test. Hanno solo un metodo `up()` e funzionano solo con PostgreSQL.

## Apri una pull request

::::steps
1. Crea un branch da `main` e dagli il nome della modifica, ad esempio `feat/opportunity-stages` o `fix/import-encoding`.
2. Scrivi messaggi di commit in formato conventional commit, ad esempio `fix: keep the stage when an import updates an opportunity`.
3. Invia il branch al tuo fork:

   ```bash
   git push fork feat/opportunity-stages
   ```

4. Apri una pull request verso `main` su `relaticle/relaticle`. Compila il template: cosa è cambiato, perché, come l'hai verificato, e la sua checklist. Aggiungi screenshot prima e dopo per tutto ciò che è visivo.
5. Alla tua prima pull request, accetta il Contributor License Agreement. Pubblica questo commento sulla pull request:

   ```text
   I have read the Relaticle CLA version 1.0 and I agree to it
   ```

6. Correggi ciò che segnala la CI e invia di nuovo. Un maintainer rivede ogni pull request.
::::

Una pull request segue anche queste regole, e la CI ne controlla la maggior parte:

- Racchiudi ogni stringa visibile all'utente in `__()`. Esegui `php artisan lang:extract`, poi aggiungi i valori in tedesco, spagnolo e francese. PHPStan fallisce per un'etichetta scritta nel codice, e `tests/Arch/TranslationsTest.php` per una traduzione mancante.
- Niente lineetta lunga (em-dash) in codice, testi, commenti o messaggi di commit. `tests/Arch/ConventionsTest.php` fallisce se ne trova una nei file sorgente e di contenuto.
- Limita una pull request a una sola modifica.

## Risoluzione dei problemi

### `composer dev` si ferma subito

`composer dev` ferma tutti e cinque i processi quando uno fallisce. Scorri fino al primo errore e verifica che PostgreSQL e Redis siano in esecuzione.

### La coda esegue codice vecchio

Horizon tiene le classi in memoria finché il suo worker non si riavvia. Installa `watchexec`, e `composer dev` riavvia il worker dopo ogni modifica PHP in `app`, `packages`, `config` o `routes`. Senza, ferma `composer dev` e avvialo di nuovo.

### Unable to locate file in Vite manifest

Esegui `pnpm run build`, oppure tieni in esecuzione `composer dev` così che Vite serva gli asset.

### `composer test:affected` ti chiede di accedere

Esegui `gh auth login`. Il comando scarica la baseline dei test tramite la GitHub CLI.

## Limiti e cosa non è possibile

| Limite | Dettaglio |
|---|---|
| Database | Solo PostgreSQL |
| Suite completa di test | Viene eseguita in CI a ogni push su una pull request, mai in locale per confermare un push |
| `composer test:affected` | Richiede la GitHub CLI con l'accesso fatto e `origin` su `relaticle/relaticle`. Si rifiuta oltre 60 file di test |
| Test nel browser con WebKit | La CI li salta sulle pull request, quindi eseguili tu per una pagina che hai modificato |
| Dati demo | Gli accessi di prova a pagamento ricevono un abbonamento solo quando `STRIPE_SECRET` in `.env` è una chiave di test Stripe. Senza, non hanno alcun abbonamento |
| `packages/Cloud` | La sua licenza consente di copiarlo e modificarlo per sviluppo e test. L'uso in produzione richiede un accordo con Relaticle |
| Merge | Richiede un CLA accettato e controlli superati. Il merge lo fa un maintainer |
