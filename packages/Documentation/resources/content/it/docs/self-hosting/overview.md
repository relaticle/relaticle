---
title: Self-hosting di Relaticle con Docker Compose
description: Esegui Relaticle sul tuo server con Docker Compose e un solo file .env. La guida copre anche aggiornamenti, backup, proxy e piattaforme di hosting.
order: 1
updated: "2026-12-25"
related: [docs/self-hosting/run-local-ai-with-ollama, docs/rest-api/overview, docs/mcp/overview]
source: e3cbb89b7720
---

Inserisci `APP_KEY`, `DB_PASSWORD` e `APP_URL` in un file `.env` accanto al `compose.yml` di Relaticle, poi esegui `docker compose up -d` per avviare i suoi sei container. Crea il tuo primo utente con `make:filament-user` nel container `app` e accedi su `{APP_URL}/app`.

Un'installazione self-hosted è gratuita e non consuma crediti IA. Aggiornamenti e backup li gestisci tu. Rela, l'assistente IA integrato, risponde tramite la chiave del tuo provider o un [modello locale](/it/developers/self-hosting/run-local-ai-with-ollama).

## Avvio rapido

::::steps
1. Scarica il file compose in una cartella vuota:

   ```bash
   curl -o compose.yml https://raw.githubusercontent.com/Relaticle/relaticle/main/compose.yml
   ```

2. Crea accanto a esso un file `.env` con una nuova chiave, una password per il database e il tuo indirizzo:

   ```bash
   cat > .env <<EOF
   APP_KEY=base64:$(openssl rand -base64 32)
   DB_PASSWORD=$(openssl rand -hex 24)
   APP_URL=https://crm.example.com
   EOF
   ```

3. Avvia i container:

   ```bash
   docker compose up -d
   ```

   Senza `APP_KEY` o `DB_PASSWORD`, Compose si rifiuta di partire e stampa `required variable APP_KEY is missing a value`.

4. Crea il tuo utente. Quando ti viene chiesto, scegli il pannello `app`, poi inserisci un nome, un'email e una password:

   ```bash
   docker compose exec app php artisan make:filament-user
   ```

5. Apri `{APP_URL}/app` e accedi.
::::

Lo stack serve HTTP semplice sulla porta 80. Per HTTPS, mettici davanti un [reverse proxy](#reverse-proxy-e-ssl).

## Requisiti

- Docker Engine 20.10 o successivo. `compose.yml` usa il suo indirizzo `host-gateway`.
- Docker Compose v2, eseguito come `docker compose`.
- Un dominio e un reverse proxy per HTTPS.

## Passa le impostazioni ai container

`compose.yml` passa ai container un elenco fisso di variabili. Un'impostazione che non nomina, come l'accesso con Google, la sincronizzazione email o una feature flag, non ha effetto se sta solo nel `.env`. Per passare l'intero file, crea `compose.override.yml` accanto a `compose.yml`:

```yaml
services:
  app:
    env_file: .env
  horizon:
    env_file: .env
  scheduler:
    env_file: .env
```

Docker Compose legge l'override da solo, e un `compose.yml` più recente lo lascia al suo posto. I valori che `compose.yml` imposta da sé, come `DB_HOST`, hanno comunque la precedenza. Esegui `docker compose config` per vedere cosa riceve ogni container, poi `docker compose up -d` per applicarlo.

L'override passa anche le tue impostazioni di posta al container `horizon`. `compose.yml` le passa solo ad `app`, ed è `horizon` a inviare le email che i job in background mettono in coda.

## Variabili d'ambiente

Ogni sezione dice se `compose.yml` passa già le sue variabili. I valori predefiniti sono tra parentesi.

### Obbligatorie

Compose si rifiuta di partire senza queste due.

- `APP_KEY`: la chiave di crittografia. Generala con `openssl rand -base64 32` e anteponi `base64:`.
- `DB_PASSWORD`: la password di PostgreSQL. Usa un valore casuale lungo.

### Applicazione

Passate da `compose.yml`, tranne `PASSKEYS_USER_HANDLE_SECRET`.

- `APP_NAME` (`Relaticle`): mostrato nella scheda del browser e nelle email.
- `APP_ENV` (`production`): su un server lascia `production`.
- `APP_DEBUG` (`false`): imposta `true` solo mentre fai debug. Le pagine di debug espongono la tua configurazione.
- `APP_TIMEZONE` (`UTC`): il fuso orario dell'applicazione. Lascia `UTC`. `compose.yml` lo passa solo ad `app`, quindi un altro valore fa scrivere ad `app` e `horizon` orari diversi. Per cambiarlo, passalo a ogni container tramite l'override.
- `APP_URL` (`http://localhost`): l'indirizzo completo della tua installazione, con lo schema.
- `APP_PORT` (`80`): la porta dell'host a cui si collega il container `app`. Dentro il container ascolta sulla 8080.
- `APP_PANEL_DOMAIN` (vuoto): un dominio come `app.example.com` per servire il pannello su un host dedicato. Se è vuoto, il pannello è su `/app`.
- `TRUSTED_HOSTS` (`localhost`): altri nomi host che l'app accetta, separati da virgole. L'host di `APP_URL` e qualsiasi host `*_DOMAIN` sono sempre accettati. Lascia `localhost`, perché lo chiama il controllo di salute del container.
- `TRUSTED_PROXIES` (vuoto): gli indirizzi dei proxy di cui l'app si fida per le intestazioni `X-Forwarded-For`, `-Proto` e `-Port`, come IP o intervalli CIDR. Se è vuoto, si fida di tutti gli intervalli privati e del loopback, che servono a un proxy su una rete Docker. Restringilo al tuo proxy, così nessun altro container può falsificare l'IP di un client. `*` si fida di qualsiasi mittente e non è sicuro.
- `SESSION_SECURE_COOKIE` (vuoto): invia il cookie di sessione solo via HTTPS. Se è vuoto, segue `APP_URL`: sicuro per `https://`, non sicuro altrimenti. Un browser scarta un cookie sicuro su HTTP semplice. Imposta `false` se si accede anche via HTTP semplice, per esempio tramite un IP della LAN.
- `HSTS_MAX_AGE` (`15552000`): i secondi per cui un browser continua a imporre HTTPS per il tuo host. L'intestazione viene inviata solo quando `APP_ENV=production` e la richiesta è in HTTPS. `0` fa sì che i browser la dimentichino.
- `HSTS_INCLUDE_SUBDOMAINS` (`false`): `true` estende HSTS a ogni sottodominio. Lascialo disattivato finché un sottodominio vicino serve HTTP semplice.
- `CSP_MODE` (`enforce`): la Content-Security-Policy delle pagine HTML. `report-only` segnala senza bloccare, e `off` rimuove l'intestazione. `frame-ancestors`, `object-src` e `base-uri` restano applicate in ogni modalità.
- `CSP_SCRIPT_SRC`, `CSP_STYLE_SRC`, `CSP_IMG_SRC`, `CSP_FONT_SRC`, `CSP_CONNECT_SRC`, `CSP_FRAME_SRC` (vuoto): origini aggiuntive per quella direttiva, separate da virgole. Imposta `CSP_IMG_SRC` quando i file multimediali arrivano da un bucket su un altro host. L'origine del websocket viene aggiunta per te.
- `PASSKEYS_USER_HANDLE_SECRET` (`APP_KEY`): da qui deriva l'user handle WebAuthn salvato su ogni passkey. Imposta un tuo valore casuale prima che qualcuno registri una passkey, così una nuova `APP_KEY` in futuro non cambia tutti gli handle.
- `REQUIRE_EMAIL_VERIFICATION` (`true`): `false` permette agli utenti di accedere senza verificare l'email, per un'installazione che non ha ancora la posta. `make:filament-user` verifica l'utente che crea. Con la verifica disattivata, chiunque raggiunga la pagina di accesso può creare un account funzionante. Lasciala attiva, a meno che il pannello non sia su una rete privata.
- `LOG_CHANNEL` (`stderr`): dove vanno i log. `stderr` è adatto a Docker.
- `LOG_LEVEL` (`warning`): il livello minimo dei log. `debug` aiuta quando cerchi un problema.
- `RELATICLE_UPDATE_CHECK` (`true`): il controllo giornaliero degli aggiornamenti, passato al container `scheduler`. `false` lo disattiva, come descrive [Controllo degli aggiornamenti](#controllo-degli-aggiornamenti).

### Posta

Passate solo al container `app`. Aggiungi l'[override](#passa-le-impostazioni-ai-container) perché anche i job in background inviino email.

- `MAIL_MAILER` (`log`): `smtp`, `ses`, `postmark` o `log`. `log` scrive ogni email nel log e non invia nulla. `ses` richiede `AWS_ACCESS_KEY_ID`, `AWS_SECRET_ACCESS_KEY` e `AWS_DEFAULT_REGION`, e `postmark` richiede `POSTMARK_TOKEN`. `compose.yml` non passa nessuna di queste chiavi, quindi aggiungile tramite l'override.
- `MAIL_HOST`, `MAIL_PORT` (`587`), `MAIL_USERNAME`, `MAIL_PASSWORD`: il tuo server SMTP.
- `MAIL_ENCRYPTION` (`tls`): `tls` o `ssl`.
- `MAIL_FROM_ADDRESS` (`hello@example.com`) e `MAIL_FROM_NAME` (`Relaticle`): il mittente.

### Database e Redis

Passate da `compose.yml` e già configurate per te.

- `DB_DATABASE` e `DB_USERNAME` (`relaticle`): il database e l'utente PostgreSQL.
- `REDIS_PASSWORD` (`null`): lascia `null` per non usare una password Redis.

### Aggiornamenti in tempo reale

Rela trasmette le sue risposte tramite un websocket. Lo serve il container `reverb`, e il container `app` lo inoltra sotto `/reverb` sul tuo indirizzo, quindi non servono porte, domini o certificati in più.

- `REVERB_APP_SECRET` (`APP_KEY`): firma i messaggi tra l'app e `reverb`. Impostalo per ruotarlo separatamente da `APP_KEY`.
- `REVERB_HOST`, `REVERB_PORT`, `REVERB_SCHEME` (vuoto): solo per un websocket su un proprio indirizzo pubblico. Richiedono l'override.

Senza il websocket la chat funziona comunque. Ogni risposta appare qualche secondo dopo essere stata salvata, e i passi successivi suggeriti compaiono dopo un ricaricamento.

### Accesso e monitoraggio

Queste richiedono l'[override](#passa-le-impostazioni-ai-container).

- `GOOGLE_CLIENT_ID`, `GOOGLE_CLIENT_SECRET`: l'accesso con Google. Il pulsante Google appare solo quando il client ID è impostato.
- `GOOGLE_REDIRECT_URI`: il callback. Usa il percorso `/auth/callback/google` sul tuo host, oppure solo il percorso per prendere l'host dalla richiesta. Registra anche `/auth/confirm/callback/google` e `/auth/link/callback/google`. Servono per confermare una modifica e per aggiungere un account di accesso.
- `MICROSOFT_CLIENT_ID`, `MICROSOFT_CLIENT_SECRET`: l'accesso con Microsoft tramite Entra ID. Registra `/auth/callback/microsoft` sul tuo host come URI di reindirizzamento. Registra anche `/auth/confirm/callback/microsoft` e `/auth/link/callback/microsoft`. Servono per confermare una modifica e per aggiungere un account di accesso.
- `SENTRY_LARAVEL_DSN`: invia gli errori a Sentry.
- `FATHOM_ANALYTICS_SITE_ID`: Fathom Analytics.

### Link legali e di aiuto

Queste richiedono l'[override](#passa-le-impostazioni-ai-container). Un'installazione self-hosted non include pagine legali, e le policy di relaticle.com non la coprono. Un link non impostato non viene mostrato.

- `RELATICLE_PRIVACY_URL`: la tua informativa sulla privacy, collegata dal piè di pagina dell'accesso, dalle schermate di onboarding, dalla pagina di eliminazione programmata e dalla pagina degli account email.
- `RELATICLE_TERMS_URL`: i tuoi termini, collegati dal piè di pagina dell'accesso, dalle schermate di onboarding e dalla pagina di eliminazione programmata.
- `RELATICLE_CONTACT_URL`: la tua pagina di supporto, collegata dal piè di pagina dell'accesso.
- `DOCUMENTATION_PUBLIC_URL` (`https://relaticle.com`): dove puntano Rela e i link di aiuto del pannello. Se ospiti un tuo mirror, imposta quello.

### Email e calendario

Queste richiedono l'[override](#passa-le-impostazioni-ai-container). La sincronizzazione di email e calendario resta disattivata finché non imposti `RELATICLE_FEATURE_EMAIL_INTEGRATION=true`.

Le caselle di posta Google richiedono un proprio client OAuth, separato da quello per l'accesso, con la Gmail API e la Google Calendar API attivate. Aggiungi gli scope `gmail.readonly`, `gmail.send` e `calendar.events` alla sua schermata di consenso. Finché la schermata di consenso è in modalità di test, possono collegarsi solo i suoi utenti di test.

- `GMAIL_CLIENT_ID`, `GMAIL_CLIENT_SECRET`: quel client.
- `GMAIL_REDIRECT_URI`: registra `/email-accounts/callback/gmail` sul tuo host in Google Cloud.

Le caselle di posta Outlook e Microsoft 365 richiedono una registrazione dell'app in Microsoft Entra ID con le autorizzazioni Graph delegate `Mail.Read`, `Mail.Send`, `Calendars.ReadWrite`, `User.Read` e `offline_access`. Il pulsante **Collega account Microsoft** appare solo quando `AZURE_CLIENT_ID` è impostato.

- `AZURE_CLIENT_ID`, `AZURE_CLIENT_SECRET`: quella registrazione dell'app.
- `AZURE_REDIRECT_URI`: registra `/email-accounts/callback/azure` sul tuo host come URI di reindirizzamento Web.
- `AZURE_TENANT_ID` (`common`): con l'ID del tuo tenant vengono accettati solo gli account di un'organizzazione.
- `EMAIL_SYNC_INITIAL_DAYS` (non impostata): limita la prima importazione di una casella di posta agli ultimi N giorni. Se non è impostata, viene importata l'intera casella.

{#ai-assistant}
### Assistente IA

Passate da `compose.yml`. Rela offre un modello solo quando il suo provider è configurato, e senza nessun provider non può rispondere.

- `ANTHROPIC_API_KEY`: aggiunge i modelli Claude al selettore di modelli di Rela.
- `OPENAI_API_KEY`: aggiunge i modelli GPT.
- `OLLAMA_BASE_URL`, `OLLAMA_MODEL`, `SELF_HOSTED_AI_URL`, `SELF_HOSTED_AI_KEY`, `SELF_HOSTED_AI_MODELS`: un modello sul tuo hardware, come descrive [Usa Rela con un modello locale in Ollama](/it/developers/self-hosting/run-local-ai-with-ollama).
- `CHAT_RATE_LIMIT_PER_MINUTE` (`60`): i messaggi che uno spazio di lavoro può inviare a Rela ogni minuto. `0` rimuove il limite.

Un'installazione self-hosted non consuma crediti IA, e paghi direttamente il tuo provider. `CHAT_RATE_LIMIT_PER_MINUTE` è l'unico limite ai messaggi verso Rela. Le sequenze scrivono i loro [testi IA](/it/help/sequences/create-a-sequence#fai-scrivere-allia-una-parte-dellemail) con il primo provider configurato: `ANTHROPIC_API_KEY`, poi `GEMINI_API_KEY`, poi `OLLAMA_MODEL`, poi `OPENAI_API_KEY`. Il provider successivo scrive il testo quando uno non risponde, è sovraccarico o ha finito il credito. Per questi testi `SELF_HOSTED_AI_URL` da sola non basta.

### Feature flag

Queste richiedono l'[override](#passa-le-impostazioni-ai-container). Attivano o disattivano funzionalità senza modificare il codice.

- `RELATICLE_FEATURE_ONBOARD_SEED` (`true`): aggiunge aziende, persone e attività di esempio a ogni nuovo spazio di lavoro. Con `false` si parte vuoti.
- `RELATICLE_FEATURE_SOCIAL_AUTH` (`true`): l'accesso con Google e Microsoft. `false` lascia solo l'accesso con email, password e passkey.
- `RELATICLE_FEATURE_DOCUMENTATION` (`true`): serve la specifica OpenAPI su `/openapi.json` e `/openapi.yaml`, e il link alla guida MCP nella pagina dei token di accesso. Per servire la specifica, esegui `php artisan scribe:generate` nel container `app`. La specifica resta nel volume `storage`, quindi eseguilo di nuovo dopo un aggiornamento per allinearla alla nuova API.
- `RELATICLE_FEATURE_EMAIL_INTEGRATION` (`false`): la sincronizzazione di email e calendario, l'editor delle email e le pagine di aiuto Email e calendario. Richiede il client Google descritto sopra, e l'app Entra per gli account Microsoft.
- `RELATICLE_FEATURE_SIGNUP_CHALLENGE` (`false`): chiede a chi si registra di superare un controllo Cloudflare Turnstile, che richiede `TURNSTILE_SITE_KEY` e `TURNSTILE_SECRET_KEY`. Rifiuta anche le registrazioni dai relay di uscita Tor, in base a un elenco che aggiorna ogni ora. La registrazione con email permette poi 3 account al giorno per indirizzo IP e 5 all'ora su tutta l'installazione. Cambia questi limiti con `RELATICLE_SIGNUP_MAX_PER_IP_PER_DAY` e `RELATICLE_SIGNUP_MAX_PER_HOUR`, oppure imposta uno dei due a `0` per disattivarlo. Relaticle conserva l'indirizzo IP e il browser di ogni registrazione per gli amministratori di sistema per 90 giorni.

Lascia `RELATICLE_FEATURE_BILLING` non impostata. Un'installazione self-hosted non ha un checkout, quindi nessuno spazio di lavoro può abbonarsi. Con la flag attiva, l'invio di email e la sincronizzazione di caselle di posta e calendari si fermano in ogni spazio di lavoro creato dopo che la tua installazione ha eseguito la migrazione di fatturazione di luglio 2026. In una nuova installazione, sono tutti gli spazi di lavoro. La posta in coda fallisce quando arriva il suo momento, e disattivare la flag non la invia di nuovo. `RELATICLE_FEATURE_BLOG` qui non fa nulla: il blog, il sito marketing e queste pagine di documentazione non sono nell'immagine Docker.

## Architettura

Lo stack esegue sei container. I primi quattro eseguono `ghcr.io/relaticle/relaticle:latest`.

| Container | Cosa fa |
|---|---|
| `app` | Server web sulla porta interna 8080. Esegue le migrazioni in sospeso e ricostruisce le sue cache a ogni avvio |
| `horizon` | Esegue i job in background, comprese le risposte di Rela |
| `scheduler` | Esegue le operazioni ricorrenti |
| `reverb` | Trasmette al browser le risposte di Rela |
| `postgres` | PostgreSQL 17 |
| `redis` | Cache, sessioni e code, salvate su disco |

| Volume | Contiene |
|---|---|
| `postgres` | Il database. Fanne il backup |
| `storage` | I file caricati. Fanne il backup |
| `redis` | I dati di Redis |

Solo `app` pubblica una porta, `APP_PORT` sull'host. I container si raggiungono tra loro sulla rete interna di Docker, e il browser raggiunge il websocket tramite `app` su `/reverb`.

## Crea gli account amministratore

L'avvio rapido crea un utente del pannello CRM su `{APP_URL}/app`. Con `APP_PANEL_DOMAIN` impostato, il pannello si trova invece su quell'host.

Il pannello `sysadmin` su `{APP_URL}/sysadmin` gestisce tutti gli spazi di lavoro e tutti gli utenti della tua installazione. Crea il suo primo account scegliendo `sysadmin` quando `make:filament-user` te lo chiede, oppure con:

```bash
docker compose exec app php artisan sysadmin:create
```

Si apre sulla dashboard **Instance**, che conta utenti, spazi di lavoro, aziende, persone e opportunità della tua installazione.

{#reverse-proxy-and-ssl}
## Reverse proxy e SSL

Il container `app` serve HTTP. Un reverse proxy davanti a esso gestisce HTTPS e inoltra il traffico ad `APP_PORT`.

Le passkey richiedono HTTPS, e una passkey è legata all'host su cui è stata registrata: `APP_PANEL_DOMAIN` se impostato, altrimenti l'host di `APP_URL`. Non cambiare quel nome host.

### Nginx

```nginx
map $http_upgrade $connection_upgrade {
    default upgrade;
    '' close;
}

server {
    listen 443 ssl http2;
    server_name crm.example.com;

    ssl_certificate /etc/letsencrypt/live/crm.example.com/fullchain.pem;
    ssl_certificate_key /etc/letsencrypt/live/crm.example.com/privkey.pem;

    location / {
        proxy_pass http://127.0.0.1:80;
        proxy_set_header Host $host;
        proxy_set_header X-Real-IP $remote_addr;
        proxy_set_header X-Forwarded-For $proxy_add_x_forwarded_for;
        proxy_set_header X-Forwarded-Proto $scheme;
        proxy_http_version 1.1;
        proxy_set_header Upgrade $http_upgrade;
        proxy_set_header Connection $connection_upgrade;
    }
}

server {
    listen 80;
    server_name crm.example.com;
    return 301 https://$server_name$request_uri;
}
```

Le intestazioni `Upgrade` e `Connection` trasportano il websocket della chat. Un proxy che le scarta serve comunque l'app, ma le risposte arrivano con qualche secondo di ritardo.

### Caddy

```
crm.example.com {
    reverse_proxy 127.0.0.1:80
}
```

Caddy ottiene i certificati da Let's Encrypt e inoltra i websocket senza configurazione aggiuntiva.

### Traefik

Aggiungi queste label al servizio `app`, in `compose.override.yml`, così un `compose.yml` più recente le mantiene:

```yaml
labels:
  - "traefik.enable=true"
  - "traefik.http.routers.relaticle.rule=Host(`crm.example.com`)"
  - "traefik.http.routers.relaticle.entrypoints=websecure"
  - "traefik.http.routers.relaticle.tls.certresolver=letsencrypt"
  - "traefik.http.services.relaticle.loadbalancer.server.port=8080"
```

### Cosa si aspetta l'app da un proxy

- Imposta `APP_URL` sul tuo indirizzo HTTPS pubblico.
- Inoltra la vera intestazione `Host`. L'app risponde `400` a un host che non sia l'host di `APP_URL`, lo stesso con `www.` davanti, un `*_DOMAIN` o una voce di `TRUSTED_HOSTS`.
- Non far mai passare l'intestazione `X-Forwarded-Host` di un client. L'app la ignora, così come `X-Forwarded-Prefix`.
- Una sonda che chiama il container per IP o con un nome interno deve avere quel nome in `TRUSTED_HOSTS`, oppure inviare il tuo dominio come `Host`.
- Non pubblicare mai la porta dell'app direttamente su una rete non fidata.

## Deploy su una piattaforma di hosting

### Dokploy

::::steps
1. Nella dashboard di [Dokploy](https://dokploy.com/), fai clic su **Create Project** e dagli un nome.
2. Nel progetto, fai clic su **Create Service**, seleziona **Compose**, imposta la sorgente su **Raw**, incolla il [compose.yml](https://raw.githubusercontent.com/Relaticle/relaticle/main/compose.yml) e fai clic su **Create**.
3. Nella scheda **Environment** del servizio, aggiungi le variabili. `APP_PORT=8080` tiene lo stack lontano dalla porta 80 usata da Dokploy:

   ```bash
   APP_KEY=base64:your-generated-key-here
   DB_PASSWORD=your-secure-database-password
   APP_URL=https://crm.yourdomain.com
   APP_PORT=8080
   ```

4. Fai clic su **Deploy** e attendi che i controlli di salute vengano superati.
5. Nella scheda **Domains** del servizio `app`, aggiungi il tuo dominio, imposta la porta del container su `8080` e attiva HTTPS.
6. Apri il terminale di Dokploy per il container `app` ed esegui `php artisan make:filament-user`.
::::

### Selfhost.dev

[Selfhost.dev](https://selfhost.dev/) esegue il deploy di Relaticle da un template con un clic su un server gestito. Genera `APP_KEY`, la password del database e `APP_URL`, e crea il tuo account amministratore, quindi non devi eseguire alcun comando.

::::steps
1. Registrati su [console.selfhost.dev](https://console.selfhost.dev/).
2. Apri la [pagina di deploy di Relaticle](https://console.selfhost.dev/deploy/relaticle?src=relaticle_docs), oppure cerca **Relaticle** in **Templates** dentro **Projects**.
3. Controlla il server (tipo, regione e dimensione) e l'email di accesso. La regione non può cambiare dopo il deploy.
4. Fai clic su **Deploy**. Il tuo account amministratore viene creato al termine delle migrazioni.
5. Facoltativo: per usare un tuo dominio, apri il servizio e vai in **Settings** → **Domain**. Inseriscilo in **Your domain** e fai clic su **Add domain**. Aggiungi al tuo DNS il record A indicato, poi fai clic su **Check now**.
6. Fai clic su **Open Relaticle** e accedi con l'email e la password che trovi nella sezione **Credentials** del servizio.
::::

### Railway

[Railway](https://railway.com/) esegue Relaticle, PostgreSQL e Redis dal [template che manteniamo](https://railway.com/deploy/relaticle-2). Genera `APP_KEY` e le password, imposta `APP_URL` e crea il tuo primo utente, quindi non devi eseguire alcun comando. Serve il piano Hobby o superiore.

::::steps
1. Apri il [template di Relaticle](https://railway.com/deploy/relaticle-2) e fai clic su **Deploy Now**.
2. Nel servizio **Relaticle**, inserisci il tuo indirizzo email in `FIRST_USER_EMAIL` e fai clic su **Save Config**. Poi fai clic su **Deploy**.
3. Quando il servizio è in esecuzione, copia `FIRST_USER_PASSWORD` dalla sua scheda **Variables**.
4. Apri l'indirizzo pubblico del servizio e accedi. Poi cambia la password nella scheda **Sicurezza** delle impostazioni.
5. Copia `APP_KEY` dalla scheda **Variables** e conservala fuori da Railway. Senza di essa i dati cifrati di un backup non si possono leggere.
6. Nella scheda **Backups** dei servizi **Postgres** e **Relaticle**, attiva una pianificazione dei backup.
::::

Railway blocca SMTP nel piano Hobby. Per inviare email, imposta `MAIL_MAILER=postmark`, `POSTMARK_TOKEN` e `MAIL_FROM_ADDRESS` nel servizio **Relaticle**. La pagina del template spiega anche domini personalizzati e aggiornamenti.

### Coolify

::::steps
1. Nella dashboard di [Coolify](https://coolify.io/), fai clic su **New Project**, poi su **Add Resource**, seleziona **Docker Compose**, scegli **Empty** e incolla il [compose.yml](https://raw.githubusercontent.com/Relaticle/relaticle/main/compose.yml).
2. In **Environment Variables**, aggiungi `APP_KEY`, `DB_PASSWORD` e `APP_URL`.
3. Nelle **Settings** del servizio app, imposta il tuo dominio. Coolify si occupa del certificato.
4. Fai clic su **Deploy**.
5. Nel **Terminal** di Coolify per il container `app`, esegui `php artisan make:filament-user`.
::::

### Simafri

[Simafri](https://www.simafri.com/) esegue Relaticle con la configurazione Docker Compose di questa guida su un VPS gestito, dove Simafri tiene il server aggiornato e con i backup. La sua [guida passo passo](https://www.simafri.com/en/guides/self-host-relaticle/) fissa l'immagine a un rilascio e copre backup e ripristini.

::::steps
1. Ordina un VPS con almeno 6 GB di memoria e punta il tuo dominio verso di esso.
2. Scarica `compose.yml` e crea `.env` con `APP_KEY`, `DB_PASSWORD`, `APP_URL` e `APP_PORT=127.0.0.1:8081`, così solo Caddy raggiunge l'app.
3. Fissa `ghcr.io/relaticle/relaticle` a un rilascio in `compose.override.yml`, poi esegui `docker compose up -d`.
4. Crea il tuo utente con `docker compose exec app php artisan make:filament-user --panel=app` e l'amministratore di sistema con `docker compose exec app php artisan sysadmin:create`.
5. Aggiungi il tuo dominio a Caddy con `reverse_proxy 127.0.0.1:8081`, ricaricalo e accedi su `{APP_URL}/app`.
::::

### Laravel Cloud

Laravel Cloud esegue Relaticle senza Docker. Ogni replica web e worker ha un proprio disco temporaneo, quindi ogni file che Relaticle conserva finisce nell'object storage.

::::steps
1. Crea un'applicazione dal tuo fork del repository e collega queste risorse al suo ambiente:

   | Risorsa | Impostazione |
   |---|---|
   | Database | Laravel Serverless Postgres |
   | Cache | Laravel Valkey, eviction policy **No eviction** |
   | WebSockets | Laravel Reverb |
   | Bucket | **Public**, nome del disco `public` |
   | Bucket | **Private**, nome del disco `s3` |

2. Lascia deselezionato **default disk** su entrambi i bucket, e imposta come origine consentita di ogni bucket l'URL della tua applicazione. I browser caricano i file direttamente nel bucket privato.
3. Aggiungi queste variabili d'ambiente. Cloud inserisce da sé le credenziali di database, cache, Reverb e bucket:

   ```bash
   APP_KEY=base64:your-generated-key-here
   QUEUE_CONNECTION=redis
   CACHE_STORE=redis
   BROADCAST_CONNECTION=reverb
   APP_MAINTENANCE_DRIVER=cache
   MEDIA_DISK=s3
   FILAMENT_FILESYSTEM_DISK=s3
   LIVEWIRE_TEMPORARY_FILE_UPLOAD_DISK=s3
   IMPORT_STORE_DISK=s3
   EMAIL_ATTACHMENTS_DISK=s3
   PASSPORT_PRIVATE_KEY="-----BEGIN PRIVATE KEY-----..."
   PASSPORT_PUBLIC_KEY="-----BEGIN PUBLIC KEY-----..."
   ```

   Relaticle salva solo il percorso degli allegati. Docker usa `local` per impostazione predefinita. Prima di modificare `EMAIL_ATTACHMENTS_DISK`, sospendi le scritture e i worker. Copia `email-attachments/` e `email-inline-attachments/` sul nuovo disco privato e verifica i file negli stessi percorsi. Riavvia l'applicazione e i worker con la stessa impostazione. Altrimenti i download potrebbero fallire e le email in coda potrebbero partire senza allegati.

4. Imposta il comando di build. Cloud non installa pnpm, quindi il comando installa la versione fissata in `package.json`:

   ```bash
   composer install --no-dev --optimize-autoloader
   npm install -g "$(node -p 'require("./package.json").packageManager')"
   pnpm install --frozen-lockfile --ignore-scripts
   pnpm run build
   php artisan scribe:generate
   php artisan optimize
   php artisan filament:optimize
   ```

5. Imposta il comando di deploy su `php artisan migrate --force`.
6. Attiva l'interruttore Scheduler sul cluster App. Aggiungi un cluster worker (piano Growth o superiore), tienilo sempre attivo e dagli un processo in background: `php artisan horizon`.
7. Nella scheda Commands dell'ambiente, crea il tuo utente passando ogni valore come opzione, perché quella scheda non può rispondere alle domande interattive:

   ```bash
   php artisan make:filament-user --name="Your Name" --email=you@example.com --password=your-secure-password
   ```
::::

Genera una sola volta le chiavi Passport con `php artisan passport:keys --force` sulla tua macchina, e incolla il contenuto di `storage/oauth-private.key` e `storage/oauth-public.key`. `FILAMENT_FILESYSTEM_DISK` deve essere `s3`, altrimenti un export scritto su una replica non si può scaricare da un'altra. Non puntarlo mai al bucket pubblico, perché gli export contengono dati dei clienti. Mantieni **No eviction**: i job in coda vivono in Valkey accanto alla cache, e una policy di eviction può eliminarne uno.

Non inserire `RELATICLE_CLOUD` nell'ambiente. Carica `packages/Cloud`, il codice proprietario di relaticle.com. Cloud riavvia Horizon a ogni deploy, e `HORIZON_DEFAULT_MIN`, `HORIZON_DEFAULT_MAX`, `HORIZON_IMPORTS_MIN` e `HORIZON_IMPORTS_MAX` regolano il numero di worker.

## Aggiornamento

::::steps
1. Prima di aggiornare, fai il backup del database e del volume di storage, come mostra [Backup e ripristino](#backup-e-ripristino).
2. Leggi le [note di rilascio](https://github.com/Relaticle/relaticle/releases) per le modifiche incompatibili.
3. Scarica le nuove immagini e riavvia:

   ```bash
   docker compose pull && docker compose up -d
   ```
::::

Il container `app` esegue le migrazioni in sospeso e ricostruisce le sue cache prima di servire il traffico, quindi non devi eseguire altri comandi.

Le app IA collegate mantengono l'accesso, perché le chiavi che lo firmano restano nel volume di storage. La versione 3.22.0 e le precedenti le tenevano dentro il container. Prima di aggiornare da una di queste versioni, copia le chiavi nel volume. Altrimenti ogni app collegata viene rifiutata finché non rinnova l'accesso:

```bash
docker compose exec app sh -c 'mkdir -p -m 700 storage/app/passport && cp -p storage/oauth-*.key storage/app/passport/'
```

Chiedi ai membri di salvare il loro lavoro prima dell'aggiornamento. Una pagina rimasta aperta durante l'aggiornamento chiede di essere ricaricata e fino ad allora non salva nulla. Per conservare il testo non salvato, scegli **Annulla**, copia il testo e poi ricarica la pagina. Un'installazione eseguita dal codice sorgente, come un [deploy manuale](#deploy-manuale), non ha una versione impostata, quindi le sue pagine lo chiedono di rado. In quel caso chiedi ai membri di ricaricare ogni pagina aperta. Un modulo aperto prima dell'aggiornamento può svuotare i valori degli attributi personalizzati quando viene salvato.

Un `compose.yml` scaricato prima di ottobre 2026 non ha il container `reverb`, e le sue risposte in chat appaiono qualche secondo dopo essere state salvate. Scarica di nuovo il file per avere lo streaming in tempo reale, poi esegui `docker compose up -d`. Prima copia in `compose.override.yml` le modifiche che avevi fatto al vecchio file. Il file più recente passa anche le variabili dei provider IA. I suoi container condividono una sola cache Redis, così il pulsante Stop della chat raggiunge il worker.

### Aggiornare gli script API precedenti alla 3.17.1

La versione 3.17.1 ha rinominato `custom_fields` in `custom_attributes` nell'API REST. I token esistenti continuano a funzionare. Modifica queste parti di uno script quando aggiorni oltre quella versione:

| Vecchio nome | Nuovo nome | Cosa fa ora il vecchio nome |
|---|---|---|
| `custom_fields` in una creazione o un aggiornamento | `custom_attributes` | Restituisce `422` e non salva nulla |
| `custom_fields` in un filtro | `custom_attributes` | Restituisce `422` |
| `custom_fields` in una risposta | `custom_attributes` | La chiave non c'è più |
| `/api/v1/custom-fields` | `/api/v1/custom-attributes` | Restituisce `404` |

### Assegnare uno spazio di lavoro a ogni token di accesso

Le versioni successive alla 3.23.0 rispondono `403` a un token di accesso senza spazio di lavoro. Un token creato nella pagina **Token di accesso** dalla versione 3.1.0 in poi ne ha sempre uno. Un token più vecchio, o creato nel codice, può non averlo.

L'aggiornamento assegna a quel token lo spazio di lavoro del proprietario quando ne ha uno solo. Un proprietario con più spazi di lavoro crea un nuovo token per ciascuno, come descrive [Creare un token](/it/developers/rest-api/authentication#crea-un-token). **Gestisci token di accesso** mostra un trattino nella colonna **Spazio di lavoro** di un token che non ne ha uno.

L'header `X-Workspace-Id` non sceglie più uno spazio di lavoro. Uno script che lo inviava ha bisogno di un token per ogni spazio di lavoro.

## Controllo degli aggiornamenti

Una volta al giorno, il container `scheduler` invia a relaticle.com un ID casuale creato per questa installazione e la versione che esegue. Nient'altro lascia il server: nessun record, nessun dato su membri o spazi di lavoro, nessun nome host. Il controllo degli aggiornamenti non salva alcun indirizzo IP.

La risposta indica il rilascio più recente e il rilascio più vecchio senza vulnerabilità note. Quando la tua installazione è indietro, la dashboard **Instance** nel pannello di amministrazione di sistema mostra un avviso con un link ai [passi di aggiornamento](#aggiornamento). L'avviso diventa rosso quando la versione installata ha una vulnerabilità nota.

Per disattivare il controllo, imposta `RELATICLE_UPDATE_CHECK=false` nel `.env`. Un `compose.yml` scaricato prima di dicembre 2026 non passa quella variabile al container `scheduler`. Aggiungi `RELATICLE_UPDATE_CHECK: "false"` sotto `environment` di quel servizio in `compose.override.yml`, oppure scarica di nuovo il file come mostra [Avvio rapido](#avvio-rapido).

Solo le immagini costruite da un rilascio inviano il controllo. Un'installazione manuale non ha una versione impostata, quindi non lo invia mai.

## Backup e ripristino

Fai il backup del database:

```bash
docker compose exec -T postgres pg_dump -U relaticle relaticle > backup-$(date +%Y%m%d).sql
```

Per ripristinare su un'installazione esistente, ferma i servizi applicativi, ricrea il database, importa il dump con `ON_ERROR_STOP=1` e riavvia i servizi:

```bash
docker compose stop app horizon scheduler reverb
docker compose exec -T postgres psql -U relaticle -d postgres -c "DROP DATABASE IF EXISTS relaticle WITH (FORCE);"
docker compose exec -T postgres psql -U relaticle -d postgres -c "CREATE DATABASE relaticle OWNER relaticle;"
docker compose exec -T postgres psql -v ON_ERROR_STOP=1 -U relaticle -d relaticle < backup-20260320.sql
docker compose up -d
docker compose exec -T app php artisan cache:clear
```

Importare un dump direttamente in un database già migrato genera errori sulle tabelle e chiavi esistenti, ma `psql` termina comunque con `0`. Ricreare prima il database garantisce un ripristino pulito, e `ON_ERROR_STOP=1` si ferma al primo errore SQL.

L'ultimo comando svuota la cache in Redis, che l'importazione del database lascia com'era. Senza, le pagine possono restituire `500` dopo il ripristino di un backup di una versione precedente.

Per tornare a una versione precedente, imposta il tag della sua immagine, poi segui questi passaggi con il backup fatto prima dell'aggiornamento. Il tag da solo non basta: la versione precedente non può leggere il database aggiornato.

Fai il backup dei file caricati dal volume di storage:

```bash
docker compose cp app:/var/www/html/storage/app/. ./storage-backup
```

Per ripristinarli, avvia i container, ricopia i file e assegnali a `www-data`, l'utente con cui gira l'app:

```bash
docker compose cp ./storage-backup/. app:/var/www/html/storage/app
docker compose exec -u root app chown -R www-data:www-data /var/www/html/storage/app
```

Mantieni il `/.` in entrambi i comandi di copia. Senza, i file possono finire in una cartella annidata che l'app non legge. Senza il `chown`, le immagini possono restituire `404` e i caricamenti possono fallire, anche se la copia segnala che è riuscita. Se hai riavviato l'app prima del `chown`, esegui anche `docker compose up -d --force-recreate app`.

Il ripristino sostituisce i file con lo stesso nome. Non elimina i file aggiunti dopo il backup.

Conserva una copia di `.env` in un luogo sicuro, fuori dal server. I backup del database e dei file non lo contengono. Quando passi a un nuovo server, usa la stessa `APP_KEY`. Senza, i dati cifrati nel backup, come i token di accesso delle caselle collegate, non si possono leggere.

Il backup dei file contiene la chiave privata che firma l'accesso delle app IA collegate. Conservalo con la stessa cura di `.env`.

Fai il backup del database ogni notte alle 03:00 con una voce cron:

```bash
0 3 * * * cd /path/to/relaticle && f=/backups/relaticle-$(date +\%Y\%m\%d).sql && docker compose exec -T postgres pg_dump -U relaticle relaticle > $f && gzip -f $f
```

## Deploy manuale

Senza Docker, installi e aggiorni ogni componente da solo.

### Requisiti

- PHP 8.5 con le estensioni `pdo_pgsql`, `gd`, `bcmath`, `mbstring`, `xml` e `redis`
- PostgreSQL 17 e Redis 7
- Node.js 22.22 o successivo, e Composer 2
- Nginx o Apache, e Supervisor per i worker

### Installazione

::::steps
1. Clona il repository e installa le dipendenze PHP:

   ```bash
   git clone https://github.com/Relaticle/relaticle.git /var/www/relaticle
   cd /var/www/relaticle
   composer install --no-dev --optimize-autoloader
   ```

2. Crea il file d'ambiente e una chiave:

   ```bash
   cp .env.example .env
   php artisan key:generate
   ```

3. Modifica il `.env`: database, posta e `APP_URL`, più `APP_ENV=production` e `APP_DEBUG=false`. Il file di esempio contiene `local` e `true`. Lascia `RELATICLE_CLOUD` non impostata, così il codice proprietario di relaticle.com in `packages/Cloud` resta fuori dall'app e dalla build.
4. Compila il frontend:

   ```bash
   pnpm install --frozen-lockfile && pnpm run build
   ```

5. Prepara il database e il link allo storage:

   ```bash
   php artisan migrate --force
   php artisan storage:link
   ```

6. Imposta i permessi:

   ```bash
   chown -R www-data:www-data storage bootstrap/cache
   chmod -R 775 storage bootstrap/cache
   ```

7. Crea il tuo utente con `php artisan make:filament-user`.
::::

### Aggiorna un'installazione manuale

Un'installazione manuale non ha un container che esegue le migrazioni per te, quindi l'aggiornamento le esegue a mano:

```bash
cd /var/www/relaticle
php artisan down
git pull
composer install --no-dev --optimize-autoloader
pnpm install --frozen-lockfile && pnpm run build
php artisan migrate --force
php artisan optimize
php artisan up
php artisan horizon:terminate
php artisan reverb:restart
```

`php artisan optimize` ricostruisce le cache di configurazione e delle route. Se metti in cache i componenti con `php artisan filament:optimize`, eseguilo di nuovo dopo `php artisan up`. Se PHP-FPM gira con `opcache.validate_timestamps=0`, ricaricalo. Supervisor riavvia Horizon dopo `horizon:terminate`.

### Configurazione di Nginx

```nginx
server {
    listen 80;
    server_name crm.example.com;
    root /var/www/relaticle/public;

    index index.php;

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    location ~ \.php$ {
        fastcgi_pass unix:/run/php/php8.5-fpm.sock;
        fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name;
        include fastcgi_params;
    }

    location /reverb/app/ {
        rewrite ^/reverb(/.*)$ $1 break;
        proxy_pass http://127.0.0.1:8080;
        proxy_http_version 1.1;
        proxy_set_header Host $http_host;
        proxy_set_header Upgrade $http_upgrade;
        proxy_set_header Connection "Upgrade";
    }

    location ~ /\.(?!well-known).* {
        deny all;
    }
}
```

Il blocco `/reverb/app/` trasporta il websocket della chat. Nel `.env`, imposta `BROADCAST_CONNECTION=reverb`, `BROADCAST_REVERB_HOST=127.0.0.1` e `BROADCAST_REVERB_PORT=8080`, e lascia vuoto `REVERB_HOST`.

### Supervisor per Horizon e Reverb

Crea `/etc/supervisor/conf.d/relaticle-horizon.conf`:

```ini
[program:relaticle-horizon]
process_name=%(program_name)s
command=php /var/www/relaticle/artisan horizon
autostart=true
autorestart=true
user=www-data
redirect_stderr=true
stdout_logfile=/var/www/relaticle/storage/logs/horizon.log
stopwaitsecs=3600
```

Crea `/etc/supervisor/conf.d/relaticle-reverb.conf`:

```ini
[program:relaticle-reverb]
process_name=%(program_name)s
command=php /var/www/relaticle/artisan reverb:start --host=127.0.0.1 --port=8080
autostart=true
autorestart=true
user=www-data
redirect_stderr=true
stdout_logfile=/var/www/relaticle/storage/logs/reverb.log
```

Poi caricali entrambi:

```bash
sudo supervisorctl reread
sudo supervisorctl update
```

### Cron dello scheduler

Aggiungi al crontab di `www-data`:

```bash
* * * * * cd /var/www/relaticle && php artisan schedule:run >> /dev/null 2>&1
```

## Risoluzione dei problemi

### "APP_KEY is required" all'avvio

`docker compose up -d` si ferma con `required variable APP_KEY is missing a value: APP_KEY is required`. Aggiungi una chiave al `.env` e avvia di nuovo:

```bash
echo "APP_KEY=base64:$(openssl rand -base64 32)" >> .env
docker compose up -d
```

### Un'impostazione nel .env non ha effetto

`compose.yml` passa solo le variabili che nomina. Aggiungi l'[override](#passa-le-impostazioni-ai-container), poi esegui `docker compose up -d`, che ricrea i container con i nuovi valori. Controlla cosa riceve un container con `docker compose config`.

### Il container si riavvia in loop

Leggi le ultime righe di log con `docker compose logs app --tail 50`. Verifica se una configurazione personalizzata avvia l'app prima che PostgreSQL sia pronto, e se il server ha esaurito la memoria.

### Errori 500 dopo il deploy

1. Leggi l'errore con `docker compose logs app --tail 100`.
2. Verifica che `APP_URL` corrisponda al tuo indirizzo, schema compreso.
3. Per la pagina di errore completa, imposta `APP_DEBUG=true`, esegui `docker compose up -d`, riproduci l'errore, poi ripristina il valore.

### Le email non vengono inviate

1. Verifica che `MAIL_MAILER` sia `smtp` o un altro mailer reale, non `log`, e che l'override lo passi a `horizon`.
2. Invia un'email di prova dal container:

   ```bash
   docker compose exec app php artisan tinker --execute "Mail::raw('Test', fn(\$m) => \$m->to('you@example.com')->subject('Test'))"
   ```

3. Leggi le righe relative alla posta con `docker compose logs app horizon | grep -i mail`.

### La chat resta su "Sto pensando…"

Da ottobre 2026 una risposta appare qualche secondo dopo essere stata salvata, anche senza il websocket. Se la chat resta in attesa, nessun processo ha prodotto la risposta:

1. Verifica che il job sia stato eseguito: `docker compose logs horizon --tail 50` mostra `ProcessChatMessage` come `DONE`.
2. Prova il modello: `docker compose exec horizon php artisan chat:models --probe=<id>`. Relaticle ricorda una prova superata, quindi verifica anche che il server del modello risponda ancora.
3. Verifica che tutti i container condividano la cache: `docker compose exec horizon php artisan config:show cache.default` stampa `redis`.

Per vedere se le risposte arrivano in streaming, apri la scheda Network del browser, filtra per WS e cerca una richiesta `/reverb/app/...` con stato 101. Se manca, il container `reverb` non c'è oppure il tuo proxy scarta l'intestazione `Upgrade`.

### La homepage mostra il sito marketing di Relaticle

In un'installazione manuale, `RELATICLE_CLOUD` è impostata nel `.env` o nell'ambiente del server. Rimuovila, esegui `php artisan config:clear` (e `php artisan optimize` se metti in cache la configurazione), poi ricompila il frontend con `pnpm run build`.

### Horizon non elabora i job

1. Controlla lo stato: `docker compose exec app php artisan horizon:status`.
2. Verifica che il container sia in esecuzione: `docker compose ps`.
3. Leggi il suo log: `docker compose logs horizon --tail 50`.
4. Riavvialo: `docker compose restart horizon`.

### Errori di permessi sullo storage

```bash
docker compose exec -u root app chown -R www-data:www-data /var/www/html/storage
docker compose exec -u root app chmod -R u+rwX /var/www/html/storage
```

Una versione precedente di questa guida usava `chmod -R 775`. Quel comando apre anche i file delle chiavi che firmano l'accesso delle app IA collegate, e le loro richieste poi falliscono. Se lo hai eseguito, richiudili:

```bash
docker compose exec app chmod 600 storage/oauth-private.key storage/oauth-public.key
```

### Connessione al database rifiutata

1. Verifica che PostgreSQL sia in esecuzione: `docker compose ps postgres`.
2. Leggi il suo log: `docker compose logs postgres --tail 20`.
3. Entrambi i container leggono `DB_PASSWORD` dallo stesso `.env`. PostgreSQL mantiene la password con cui è stato creato il suo volume, quindi riporta `DB_PASSWORD` a quel valore.

## Limiti e cosa non è possibile

| Limite | Dettaglio |
|---|---|
| Crediti IA | Nessuno. Paghi direttamente il tuo provider IA |
| Messaggi a Rela | `CHAT_RATE_LIMIT_PER_MINUTE` per spazio di lavoro, 60 al minuto per impostazione predefinita. `0` lo rimuove |
| Tempo di risposta di Rela | Una risposta si interrompe dopo {{ fact:chat.reply_timeout }} secondi |
| API REST | {{ fact:api.workspace_limit }} richieste al minuto per spazio di lavoro, {{ fact:api.read_limit }} letture e {{ fact:api.write_limit }} scritture per token, uguali per ogni spazio di lavoro |
| Server MCP | {{ fact:mcp.limits }} richieste agli strumenti al minuto per ogni utente |
| Aggiornamenti | Scaricare le nuove immagini e riavviare esegue le migrazioni e ricostruisce le cache, nient'altro |
| Impostazioni nel `.env` | Solo le variabili che `compose.yml` nomina arrivano ai container, finché non aggiungi l'override |
| HTTPS | Lo stack serve HTTP semplice. Il tuo proxy termina HTTPS |
| Fatturazione, blog, sito marketing e queste pagine di documentazione | Non sono nell'immagine Docker |
| Specifica OpenAPI | Servita solo dopo `php artisan scribe:generate` |
