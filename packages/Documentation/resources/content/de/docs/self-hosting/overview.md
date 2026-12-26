---
title: Relaticle mit Docker Compose selbst hosten
description: Betreiben Sie Relaticle mit Docker Compose und einer .env-Datei auf Ihrem eigenen Server. Dazu Updates, Sicherungen, Proxys und Hosting-Plattformen.
order: 1
updated: "2026-12-25"
related: [docs/self-hosting/run-local-ai-with-ollama, docs/rest-api/overview, docs/mcp/overview]
source: e3cbb89b7720
---

Legen Sie `APP_KEY`, `DB_PASSWORD` und `APP_URL` in einer `.env`-Datei neben der `compose.yml` von Relaticle ab und starten Sie mit `docker compose up -d` die sechs Container. Erstellen Sie dann mit `make:filament-user` im Container `app` Ihren ersten Benutzer und melden Sie sich unter `{APP_URL}/app` an.

Eine selbst gehostete Installation ist kostenlos und verbraucht keine KI-Credits. Beim Self-Hosting aktualisieren und sichern Sie die Installation selbst. Rela, der integrierte KI-Assistent, antwortet über Ihren eigenen Anbieterschlüssel oder ein [lokales Modell](/de/developers/self-hosting/run-local-ai-with-ollama).

## Schnellstart

::::steps
1. Laden Sie die Compose-Datei in ein leeres Verzeichnis herunter:

   ```bash
   curl -o compose.yml https://raw.githubusercontent.com/Relaticle/relaticle/main/compose.yml
   ```

2. Legen Sie daneben eine `.env`-Datei mit einem neuen Schlüssel, einem Datenbankpasswort und Ihrer Adresse an:

   ```bash
   cat > .env <<EOF
   APP_KEY=base64:$(openssl rand -base64 32)
   DB_PASSWORD=$(openssl rand -hex 24)
   APP_URL=https://crm.example.com
   EOF
   ```

3. Starten Sie die Container:

   ```bash
   docker compose up -d
   ```

   Ohne `APP_KEY` oder `DB_PASSWORD` startet Compose nicht und meldet `required variable APP_KEY is missing a value`.

4. Erstellen Sie Ihren Benutzer. Wählen Sie bei der Abfrage das Panel `app` und geben Sie dann Namen, E-Mail-Adresse und Passwort ein:

   ```bash
   docker compose exec app php artisan make:filament-user
   ```

5. Öffnen Sie `{APP_URL}/app` und melden Sie sich an.
::::

Der Stack liefert reines HTTP auf Port 80 aus. Für HTTPS setzen Sie einen [Reverse-Proxy](#reverse-proxy-und-ssl) davor.

## Voraussetzungen

- Docker Engine 20.10 oder neuer. Die `compose.yml` nutzt dessen Adresse `host-gateway`.
- Docker Compose v2, aufgerufen als `docker compose`.
- Eine Domain und ein Reverse-Proxy für HTTPS.

## Einstellungen an die Container übergeben

Die `compose.yml` gibt den Containern eine feste Liste von Variablen mit. Eine Einstellung, die sie nicht nennt, etwa die Anmeldung mit Google, die E-Mail-Synchronisierung oder ein Feature-Flag, wirkt allein über die `.env` nicht. Um die ganze Datei zu übergeben, legen Sie neben der `compose.yml` eine `compose.override.yml` an:

```yaml
services:
  app:
    env_file: .env
  horizon:
    env_file: .env
  scheduler:
    env_file: .env
```

Docker Compose liest die Override-Datei von selbst, und eine neuere `compose.yml` lässt sie unberührt. Werte, die die `compose.yml` selbst setzt, etwa `DB_HOST`, haben weiter Vorrang. Prüfen Sie mit `docker compose config`, was jeder Container erhält, und übernehmen Sie es mit `docker compose up -d`.

Die Override-Datei gibt auch dem Container `horizon` Ihre E-Mail-Einstellungen. Die `compose.yml` übergibt sie nur an `app`, doch `horizon` versendet die E-Mails, die Hintergrundjobs einplanen.

## Umgebungsvariablen

Jeder Abschnitt sagt, ob die `compose.yml` seine Variablen bereits übergibt. Standardwerte stehen in Klammern.

### Erforderlich

Ohne diese beiden startet Compose nicht.

- `APP_KEY`: der Verschlüsselungsschlüssel. Erzeugen Sie ihn mit `openssl rand -base64 32` und stellen Sie `base64:` voran.
- `DB_PASSWORD`: das PostgreSQL-Passwort. Verwenden Sie einen langen Zufallswert.

### Anwendung

Von der `compose.yml` übergeben, außer `PASSKEYS_USER_HANDLE_SECRET`.

- `APP_NAME` (`Relaticle`): erscheint im Browser-Tab und in E-Mails.
- `APP_ENV` (`production`): behalten Sie auf einem Server `production` bei.
- `APP_DEBUG` (`false`): nur zur Fehlersuche `true`. Debug-Seiten zeigen Ihre Konfiguration.
- `APP_TIMEZONE` (`UTC`): die Zeitzone der Anwendung. Behalten Sie `UTC`. `compose.yml` übergibt sie nur an `app`, daher schreiben `app` und `horizon` bei einem anderen Wert unterschiedliche Uhrzeiten. Um sie zu ändern, übergeben Sie sie über die Override-Datei an jeden Container.
- `APP_URL` (`http://localhost`): die vollständige Adresse Ihrer Installation, mit Schema.
- `APP_PORT` (`80`): der Host-Port, an den der Container `app` gebunden wird. Im Container lauscht er auf 8080.
- `APP_PANEL_DOMAIN` (leer): eine Domain wie `app.example.com`, um das Panel auf einem eigenen Host auszuliefern. Leer liefert es unter `/app` aus.
- `TRUSTED_HOSTS` (`localhost`): weitere Hostnamen, die die App annimmt, durch Kommas getrennt. Der Host aus `APP_URL` und jeder `*_DOMAIN`-Host gelten immer. Behalten Sie `localhost`, denn der Health-Check des Containers ruft ihn auf.
- `TRUSTED_PROXIES` (leer): Proxy-Adressen, deren Header `X-Forwarded-For`, `-Proto` und `-Port` die App glaubt, als IPs oder CIDR-Bereiche. Leer vertraut allen privaten Bereichen und Loopback, was ein Proxy in einem Docker-Netzwerk braucht. Beschränken Sie es auf Ihren Proxy, damit kein anderer Container eine Client-IP fälschen kann. `*` vertraut jedem Absender und ist unsicher.
- `SESSION_SECURE_COOKIE` (leer): sendet das Sitzungscookie nur über HTTPS. Leer folgt `APP_URL`: sicher bei `https://`, sonst nicht. Ein Browser verwirft ein sicheres Cookie über reines HTTP. Setzen Sie `false`, wenn man sich auch über reines HTTP anmeldet, etwa per LAN-IP.
- `HSTS_MAX_AGE` (`15552000`): Sekunden, die ein Browser für Ihren Host HTTPS erzwingt. Der Header wird nur bei `APP_ENV=production` und einer HTTPS-Anfrage gesendet. `0` lässt Browser ihn vergessen.
- `HSTS_INCLUDE_SUBDOMAINS` (`false`): `true` dehnt HSTS auf alle Subdomains aus. Lassen Sie es aus, solange eine benachbarte Subdomain reines HTTP ausliefert.
- `CSP_MODE` (`enforce`): die Content-Security-Policy für HTML-Seiten. `report-only` meldet, ohne zu blockieren, und `off` entfernt den Header. `frame-ancestors`, `object-src` und `base-uri` bleiben in jedem Modus erzwungen.
- `CSP_SCRIPT_SRC`, `CSP_STYLE_SRC`, `CSP_IMG_SRC`, `CSP_FONT_SRC`, `CSP_CONNECT_SRC`, `CSP_FRAME_SRC` (leer): weitere Ursprünge für diese Direktive, durch Kommas getrennt. Setzen Sie `CSP_IMG_SRC`, wenn Medien aus einem Bucket auf einem anderen Host geladen werden. Den Websocket-Ursprung ergänzt die App selbst.
- `PASSKEYS_USER_HANDLE_SECRET` (`APP_KEY`): leitet das WebAuthn-Benutzerhandle ab, das auf jedem Passkey gespeichert wird. Setzen Sie einen eigenen Zufallswert, bevor jemand einen Passkey registriert, damit ein neuer `APP_KEY` später nicht jedes Handle ändert.
- `REQUIRE_EMAIL_VERIFICATION` (`true`): `false` erlaubt die Anmeldung ohne bestätigte E-Mail-Adresse, für eine Installation noch ohne E-Mail-Versand. `make:filament-user` bestätigt den Benutzer, den es anlegt. Ohne Bestätigung kann jeder, der die Anmeldeseite erreicht, ein funktionierendes Konto anlegen. Lassen Sie sie also an, außer das Panel liegt in einem privaten Netzwerk.
- `LOG_CHANNEL` (`stderr`): das Ziel der Logs. `stderr` passt zu Docker.
- `LOG_LEVEL` (`warning`): die niedrigste Log-Stufe. `debug` hilft bei der Fehlersuche.
- `RELATICLE_UPDATE_CHECK` (`true`): die tägliche Update-Prüfung, an den Container `scheduler` übergeben. `false` schaltet sie ab, wie [Update-Prüfung](#update-prüfung) beschreibt.

### E-Mail

Nur an den Container `app` übergeben. Fügen Sie die [Override-Datei](#einstellungen-an-die-container-übergeben) hinzu, damit auch Hintergrundjobs E-Mails senden.

- `MAIL_MAILER` (`log`): `smtp`, `ses`, `postmark` oder `log`. `log` schreibt jede E-Mail ins Log und sendet nichts. `ses` braucht `AWS_ACCESS_KEY_ID`, `AWS_SECRET_ACCESS_KEY` und `AWS_DEFAULT_REGION`, `postmark` braucht `POSTMARK_TOKEN`. `compose.yml` übergibt keinen dieser Schlüssel, also fügen Sie sie über die Override-Datei hinzu.
- `MAIL_HOST`, `MAIL_PORT` (`587`), `MAIL_USERNAME`, `MAIL_PASSWORD`: Ihr SMTP-Server.
- `MAIL_ENCRYPTION` (`tls`): `tls` oder `ssl`.
- `MAIL_FROM_ADDRESS` (`hello@example.com`) und `MAIL_FROM_NAME` (`Relaticle`): der Absender.

### Datenbank und Redis

Von der `compose.yml` übergeben und bereits eingerichtet.

- `DB_DATABASE` und `DB_USERNAME` (`relaticle`): die PostgreSQL-Datenbank und ihr Benutzer.
- `REDIS_PASSWORD` (`null`): bleibt `null` für Redis ohne Passwort.

### Live-Aktualisierungen

Rela streamt seine Antworten über einen Websocket. Der Container `reverb` stellt ihn bereit, und der Container `app` leitet ihn unter `/reverb` auf Ihrer Adresse weiter. Er braucht also keinen zusätzlichen Port, keine Domain und kein Zertifikat.

- `REVERB_APP_SECRET` (`APP_KEY`): signiert die Nachrichten zwischen App und `reverb`. Setzen Sie ihn, um ihn unabhängig von `APP_KEY` zu wechseln.
- `REVERB_HOST`, `REVERB_PORT`, `REVERB_SCHEME` (leer): nur für einen Websocket mit eigener öffentlicher Adresse. Sie brauchen die Override-Datei.

Ohne Websocket funktioniert der Chat weiter. Jede Antwort erscheint wenige Sekunden nach dem Speichern, und die vorgeschlagenen nächsten Schritte zeigen sich nach dem Neuladen.

### Anmeldung und Überwachung

Diese brauchen die [Override-Datei](#einstellungen-an-die-container-übergeben).

- `GOOGLE_CLIENT_ID`, `GOOGLE_CLIENT_SECRET`: die Anmeldung mit Google. Die Google-Schaltfläche erscheint nur, wenn die Client-ID gesetzt ist.
- `GOOGLE_REDIRECT_URI`: der Callback. Verwenden Sie den Pfad `/auth/callback/google` auf Ihrem Host, oder nur den Pfad, damit der Host aus der Anfrage kommt. Registrieren Sie auch `/auth/confirm/callback/google` und `/auth/link/callback/google`. Darüber bestätigt man eine Änderung und fügt ein Anmeldekonto hinzu.
- `MICROSOFT_CLIENT_ID`, `MICROSOFT_CLIENT_SECRET`: die Anmeldung mit Microsoft über Entra ID. Registrieren Sie `/auth/callback/microsoft` auf Ihrem Host als Umleitungs-URI. Registrieren Sie auch `/auth/confirm/callback/microsoft` und `/auth/link/callback/microsoft`. Darüber bestätigt man eine Änderung und fügt ein Anmeldekonto hinzu.
- `SENTRY_LARAVEL_DSN`: sendet Fehler an Sentry.
- `FATHOM_ANALYTICS_SITE_ID`: Fathom Analytics.

### Rechtliche Hinweise und Hilfelinks

Diese brauchen die [Override-Datei](#einstellungen-an-die-container-übergeben). Eine selbst gehostete Installation bringt keine rechtlichen Seiten mit, und die Richtlinien von relaticle.com gelten für sie nicht. Ein nicht gesetzter Link wird nicht angezeigt.

- `RELATICLE_PRIVACY_URL`: Ihre Datenschutzerklärung, verlinkt in der Fußzeile der Anmeldeseiten, auf den Onboarding-Seiten, auf der Seite zur geplanten Löschung und auf der Seite der Postfächer.
- `RELATICLE_TERMS_URL`: Ihre Nutzungsbedingungen, verlinkt in der Fußzeile der Anmeldeseiten, auf den Onboarding-Seiten und auf der Seite zur geplanten Löschung.
- `RELATICLE_CONTACT_URL`: Ihre Support-Seite, verlinkt in der Fußzeile der Anmeldeseiten.
- `DOCUMENTATION_PUBLIC_URL` (`https://relaticle.com`): das Ziel der Hilfelinks von Rela und dem Panel. Setzen Sie Ihren eigenen Spiegel, wenn Sie einen betreiben.

### E-Mail und Kalender

Diese brauchen die [Override-Datei](#einstellungen-an-die-container-übergeben). Die Synchronisierung von E-Mail und Kalender bleibt aus, bis Sie `RELATICLE_FEATURE_EMAIL_INTEGRATION=true` setzen.

Google-Postfächer brauchen einen eigenen OAuth-Client, getrennt von dem für die Anmeldung, mit aktivierter Gmail API und Google Calendar API. Tragen Sie die Bereiche `gmail.readonly`, `gmail.send` und `calendar.events` in seinen Zustimmungsbildschirm ein. Solange dieser im Testmodus ist, können nur seine Testnutzer verbinden.

- `GMAIL_CLIENT_ID`, `GMAIL_CLIENT_SECRET`: dieser Client.
- `GMAIL_REDIRECT_URI`: registrieren Sie `/email-accounts/callback/gmail` auf Ihrem Host in Google Cloud.

Outlook- und Microsoft-365-Postfächer brauchen eine App-Registrierung in Microsoft Entra ID mit den delegierten Graph-Berechtigungen `Mail.Read`, `Mail.Send`, `Calendars.ReadWrite`, `User.Read` und `offline_access`. Die Schaltfläche **Mit Microsoft verbinden** erscheint nur, wenn `AZURE_CLIENT_ID` gesetzt ist.

- `AZURE_CLIENT_ID`, `AZURE_CLIENT_SECRET`: diese App-Registrierung.
- `AZURE_REDIRECT_URI`: registrieren Sie `/email-accounts/callback/azure` auf Ihrem Host als Web-Umleitungs-URI.
- `AZURE_TENANT_ID` (`common`): Ihre Mandanten-ID lässt nur Konten einer Organisation zu.
- `EMAIL_SYNC_INITIAL_DAYS` (nicht gesetzt): begrenzt den ersten Import eines Postfachs auf die letzten N Tage. Nicht gesetzt importiert das ganze Postfach.

{#ai-assistant}
### KI-Assistent

Von der `compose.yml` übergeben. Rela bietet ein Modell nur an, wenn sein Anbieter eingerichtet ist, und ohne einen kann es nicht antworten.

- `ANTHROPIC_API_KEY`: fügt die Claude-Modelle zur Modellauswahl von Rela hinzu.
- `OPENAI_API_KEY`: fügt die GPT-Modelle hinzu.
- `OLLAMA_BASE_URL`, `OLLAMA_MODEL`, `SELF_HOSTED_AI_URL`, `SELF_HOSTED_AI_KEY`, `SELF_HOSTED_AI_MODELS`: ein Modell auf Ihrer eigenen Hardware, wie [Rela mit lokalem Modell über Ollama betreiben](/de/developers/self-hosting/run-local-ai-with-ollama) beschreibt.
- `CHAT_RATE_LIMIT_PER_MINUTE` (`60`): Nachrichten, die ein Arbeitsbereich Rela pro Minute senden darf. `0` hebt die Grenze auf.

Eine selbst gehostete Installation verbraucht keine KI-Credits, und Sie bezahlen Ihren Anbieter direkt. `CHAT_RATE_LIMIT_PER_MINUTE` ist die einzige Grenze für Nachrichten an Rela. Sequenzen schreiben ihre [KI-Texte](/de/help/sequences/create-a-sequence#ki-einen-teil-der-e-mail-schreiben-lassen) mit dem ersten Anbieter, der eingerichtet ist: `ANTHROPIC_API_KEY`, dann `GEMINI_API_KEY`, dann `OLLAMA_MODEL`, dann `OPENAI_API_KEY`. Der nächste Anbieter schreibt den Text, wenn einer ausfällt, überlastet ist oder kein Guthaben mehr hat. `SELF_HOSTED_AI_URL` allein reicht dafür nicht.

### Feature-Flags

Diese brauchen die [Override-Datei](#einstellungen-an-die-container-übergeben). Sie schalten Funktionen ohne Codeänderung ein oder aus.

- `RELATICLE_FEATURE_ONBOARD_SEED` (`true`): fügt jedem neuen Arbeitsbereich Beispiel-Unternehmen, -Personen und -Aufgaben hinzu. `false` beginnt leer.
- `RELATICLE_FEATURE_SOCIAL_AUTH` (`true`): die Anmeldung mit Google und Microsoft. `false` behält nur E-Mail, Passwort und Passkey.
- `RELATICLE_FEATURE_DOCUMENTATION` (`true`): liefert die OpenAPI-Spezifikation unter `/openapi.json` und `/openapi.yaml` aus und zeigt den Link zum MCP-Leitfaden auf der Seite der Zugriffstoken. Um die Spezifikation auszuliefern, führen Sie `php artisan scribe:generate` im Container `app` aus. Die Spezifikation bleibt im Volume `storage` liegen. Führen Sie den Befehl deshalb nach einem Update erneut aus, damit sie zur neuen API passt.
- `RELATICLE_FEATURE_EMAIL_INTEGRATION` (`false`): die Synchronisierung von E-Mail und Kalender, der E-Mail-Editor und die Hilfeseiten zu E-Mail und Kalender. Sie braucht den Google-Client oben und für Microsoft-Konten die Entra-App.
- `RELATICLE_FEATURE_SIGNUP_CHALLENGE` (`false`): verlangt von neuen Registrierungen eine Prüfung mit Cloudflare Turnstile, die `TURNSTILE_SITE_KEY` und `TURNSTILE_SECRET_KEY` braucht. Es lehnt auch Registrierungen von Tor-Exit-Relays ab, nach einer Liste, die es stündlich aktualisiert. Die Registrierung per E-Mail erlaubt dann 3 Konten pro Tag und IP-Adresse und 5 pro Stunde für die ganze Installation. Ändern Sie die Grenzen mit `RELATICLE_SIGNUP_MAX_PER_IP_PER_DAY` und `RELATICLE_SIGNUP_MAX_PER_HOUR`, oder setzen Sie eine auf `0`, um sie abzuschalten. Relaticle speichert IP-Adresse und Browser jeder Registrierung 90 Tage lang für Systemadministratoren.

Lassen Sie `RELATICLE_FEATURE_BILLING` ungesetzt. Eine selbst gehostete Installation hat keinen Checkout, also kann kein Arbeitsbereich ein Abonnement abschließen. Mit dem Flag stoppen E-Mail-Versand, Postfach- und Kalendersynchronisierung in jedem Arbeitsbereich, der nach der Billing-Migration vom Juli 2026 Ihrer Installation angelegt wurde. Auf einer neuen Installation ist das jeder Arbeitsbereich. Eingeplante E-Mails schlagen fehl, sobald sie fällig werden, und das Abschalten des Flags sendet sie nicht erneut. `RELATICLE_FEATURE_BLOG` bewirkt hier nichts: Blog, Marketing-Website und diese Dokumentationsseiten sind nicht im Docker-Image.

## Architektur

Der Stack betreibt sechs Container. Die ersten vier laufen mit `ghcr.io/relaticle/relaticle:latest`.

| Container | Aufgabe |
|---|---|
| `app` | Webserver, intern auf Port 8080. Führt bei jedem Start ausstehende Migrationen aus und baut seine Caches neu auf |
| `horizon` | Führt Hintergrundjobs aus, auch die Antworten von Rela |
| `scheduler` | Führt wiederkehrende Aufgaben aus |
| `reverb` | Streamt die Antworten von Rela an den Browser |
| `postgres` | PostgreSQL 17 |
| `redis` | Cache, Sitzungen und Warteschlangen, auf Datenträger gespeichert |

| Volume | Enthält |
|---|---|
| `postgres` | Die Datenbank. Sichern Sie es |
| `storage` | Hochgeladene Dateien. Sichern Sie es |
| `redis` | Redis-Daten |

Nur `app` veröffentlicht einen Port, `APP_PORT` auf dem Host. Die Container erreichen einander über das interne Docker-Netzwerk, und der Browser erreicht den Websocket über `app` unter `/reverb`.

## Administratorkonten erstellen

Der Schnellstart legt einen Benutzer des CRM-Panels unter `{APP_URL}/app` an. Mit gesetzter `APP_PANEL_DOMAIN` liegt das Panel stattdessen auf diesem Host.

Das Panel `sysadmin` unter `{APP_URL}/sysadmin` verwaltet jeden Arbeitsbereich und jeden Benutzer Ihrer Installation. Legen Sie sein erstes Konto an, indem Sie bei der Abfrage von `make:filament-user` das Panel `sysadmin` wählen, oder mit:

```bash
docker compose exec app php artisan sysadmin:create
```

Es öffnet sich mit dem Dashboard **Instance**, das die Benutzer, Arbeitsbereiche, Unternehmen, Personen und Verkaufschancen Ihrer Installation zählt.

{#reverse-proxy-and-ssl}
## Reverse-Proxy und SSL

Der Container `app` liefert HTTP aus. Ein vorgeschalteter Reverse-Proxy übernimmt HTTPS und leitet den Verkehr an `APP_PORT` weiter.

Passkeys brauchen HTTPS, und ein Passkey ist an den Host gebunden, auf dem er registriert wurde: `APP_PANEL_DOMAIN`, wenn gesetzt, sonst der Host aus `APP_URL`. Halten Sie diesen Hostnamen stabil.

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

Die Header `Upgrade` und `Connection` tragen den Websocket des Chats. Ein Proxy, der sie verwirft, liefert die App trotzdem aus, und Antworten erscheinen dann einige Sekunden später.

### Caddy

```
crm.example.com {
    reverse_proxy 127.0.0.1:80
}
```

Caddy holt Zertifikate von Let's Encrypt und leitet Websockets ohne weitere Konfiguration weiter.

### Traefik

Fügen Sie diese Labels dem Dienst `app` in der `compose.override.yml` hinzu, damit eine neuere `compose.yml` sie behält:

```yaml
labels:
  - "traefik.enable=true"
  - "traefik.http.routers.relaticle.rule=Host(`crm.example.com`)"
  - "traefik.http.routers.relaticle.entrypoints=websecure"
  - "traefik.http.routers.relaticle.tls.certresolver=letsencrypt"
  - "traefik.http.services.relaticle.loadbalancer.server.port=8080"
```

### Was die App von einem Proxy erwartet

- Setzen Sie `APP_URL` auf Ihre öffentliche HTTPS-Adresse.
- Leiten Sie den echten `Host`-Header weiter. Die App antwortet mit `400` auf einen Host, der weder der Host aus `APP_URL`, noch dieser mit `www.`, noch eine `*_DOMAIN` oder ein Eintrag in `TRUSTED_HOSTS` ist.
- Reichen Sie nie ein `X-Forwarded-Host` eines Clients durch. Die App ignoriert es ebenso wie `X-Forwarded-Prefix`.
- Ein Prüfdienst, der den Container per IP oder internem Namen aufruft, braucht diesen Namen in `TRUSTED_HOSTS` oder muss Ihre Domain als `Host` senden.
- Veröffentlichen Sie den App-Port nie direkt in einem nicht vertrauenswürdigen Netzwerk.

## Auf einer Hosting-Plattform bereitstellen

### Dokploy

::::steps
1. Klicken Sie im Dashboard von [Dokploy](https://dokploy.com/) auf **Create Project** und vergeben Sie einen Namen.
2. Klicken Sie im Projekt auf **Create Service**, wählen Sie **Compose**, stellen Sie die Quelle auf **Raw**, fügen Sie die [compose.yml](https://raw.githubusercontent.com/Relaticle/relaticle/main/compose.yml) ein und klicken Sie auf **Create**.
3. Fügen Sie im Tab **Environment** des Dienstes die Variablen hinzu. `APP_PORT=8080` hält den Stack von Dokploys eigenem Port 80 fern:

   ```bash
   APP_KEY=base64:your-generated-key-here
   DB_PASSWORD=your-secure-database-password
   APP_URL=https://crm.yourdomain.com
   APP_PORT=8080
   ```

4. Klicken Sie auf **Deploy** und warten Sie, bis die Health-Checks bestanden sind.
5. Fügen Sie im Tab **Domains** des Dienstes `app` Ihre Domain hinzu, setzen Sie den Container-Port auf `8080` und schalten Sie HTTPS ein.
6. Öffnen Sie das Dokploy-Terminal des Containers `app` und führen Sie `php artisan make:filament-user` aus.
::::

### Selfhost.dev

[Selfhost.dev](https://selfhost.dev/) stellt Relaticle aus einer Ein-Klick-Vorlage auf einem verwalteten Server bereit. Es erzeugt `APP_KEY`, das Datenbankpasswort und `APP_URL` und legt Ihr Administratorkonto an, sodass Sie keinen Befehl ausführen.

::::steps
1. Registrieren Sie sich auf [console.selfhost.dev](https://console.selfhost.dev/).
2. Öffnen Sie die [Bereitstellungsseite für Relaticle](https://console.selfhost.dev/deploy/relaticle?src=relaticle_docs) oder suchen Sie unter **Templates** in **Projects** nach **Relaticle**.
3. Prüfen Sie den Server (Typ, Region und Größe) und die Anmelde-E-Mail. Die Region lässt sich nach der Bereitstellung nicht ändern.
4. Klicken Sie auf **Deploy**. Ihr Administratorkonto entsteht, sobald die Migrationen abgeschlossen sind.
5. Optional: Für Ihre eigene Domain öffnen Sie den Dienst und gehen zu **Settings** → **Domain**. Tragen Sie sie unter **Your domain** ein und klicken Sie auf **Add domain**. Legen Sie den angezeigten A-Eintrag in Ihrem DNS an und klicken Sie dann auf **Check now**.
6. Klicken Sie auf **Open Relaticle** und melden Sie sich mit E-Mail und Passwort aus dem Abschnitt **Credentials** des Dienstes an.
::::

### Railway

[Railway](https://railway.com/) betreibt Relaticle, PostgreSQL und Redis aus der [Vorlage, die wir pflegen](https://railway.com/deploy/relaticle-2). Es erzeugt `APP_KEY` und die Passwörter, setzt `APP_URL` und legt Ihren ersten Benutzer an, sodass Sie keinen Befehl ausführen. Sie brauchen mindestens den Hobby-Tarif.

::::steps
1. Öffnen Sie die [Relaticle-Vorlage](https://railway.com/deploy/relaticle-2) und klicken Sie auf **Deploy Now**.
2. Tragen Sie beim Dienst **Relaticle** Ihre E-Mail-Adresse in `FIRST_USER_EMAIL` ein und klicken Sie auf **Save Config**. Klicken Sie dann auf **Deploy**.
3. Sobald der Dienst läuft, kopieren Sie `FIRST_USER_PASSWORD` aus seinem Tab **Variables**.
4. Öffnen Sie die öffentliche Adresse des Dienstes und melden Sie sich an. Ändern Sie dann das Passwort in Ihren Einstellungen im Tab **Sicherheit**.
5. Kopieren Sie `APP_KEY` aus dem Tab **Variables** und bewahren Sie ihn außerhalb von Railway auf. Ohne ihn lassen sich verschlüsselte Daten in einer Sicherung nicht lesen.
6. Schalten Sie im Tab **Backups** der Dienste **Postgres** und **Relaticle** einen Zeitplan für Sicherungen ein.
::::

Railway sperrt SMTP im Hobby-Tarif. Um E-Mails zu senden, setzen Sie beim Dienst **Relaticle** `MAIL_MAILER=postmark`, `POSTMARK_TOKEN` und `MAIL_FROM_ADDRESS`. Die Seite der Vorlage erklärt auch eigene Domains und Updates.

### Coolify

::::steps
1. Klicken Sie im Dashboard von [Coolify](https://coolify.io/) auf **New Project**, dann auf **Add Resource**, wählen Sie **Docker Compose** und **Empty** und fügen Sie die [compose.yml](https://raw.githubusercontent.com/Relaticle/relaticle/main/compose.yml) ein.
2. Fügen Sie unter **Environment Variables** `APP_KEY`, `DB_PASSWORD` und `APP_URL` hinzu.
3. Setzen Sie in den **Settings** des App-Dienstes Ihre Domain. Coolify stellt das Zertifikat bereit.
4. Klicken Sie auf **Deploy**.
5. Führen Sie im **Terminal** von Coolify für den Container `app` den Befehl `php artisan make:filament-user` aus.
::::

### Simafri

[Simafri](https://www.simafri.com/) betreibt Relaticle mit dem Docker-Compose-Setup dieser Anleitung auf einem verwalteten VPS und hält den Server aktuell und sichert ihn. Die [Schritt-für-Schritt-Anleitung](https://www.simafri.com/en/guides/self-host-relaticle/) von Simafri pinnt das Image auf ein Release und deckt Sicherungen und Wiederherstellungen ab.

::::steps
1. Bestellen Sie einen VPS mit mindestens 6 GB Arbeitsspeicher und richten Sie Ihre Domain darauf aus.
2. Laden Sie die `compose.yml` herunter und erstellen Sie eine `.env` mit `APP_KEY`, `DB_PASSWORD`, `APP_URL` und `APP_PORT=127.0.0.1:8081`, damit nur Caddy die App erreicht.
3. Pinnen Sie `ghcr.io/relaticle/relaticle` in der `compose.override.yml` auf ein Release und führen Sie dann `docker compose up -d` aus.
4. Erstellen Sie Ihren Benutzer mit `docker compose exec app php artisan make:filament-user --panel=app` und den Systemadministrator mit `docker compose exec app php artisan sysadmin:create`.
5. Tragen Sie Ihre Domain mit `reverse_proxy 127.0.0.1:8081` in Caddy ein, laden Sie Caddy neu und melden Sie sich unter `{APP_URL}/app` an.
::::

### Laravel Cloud

Laravel Cloud betreibt Relaticle ohne Docker. Jede Web- und Worker-Replik hat ihren eigenen kurzlebigen Datenträger, deshalb landet jede Datei, die Relaticle aufbewahrt, im Objektspeicher.

::::steps
1. Erstellen Sie eine Anwendung aus Ihrem Fork des Repositorys und verbinden Sie diese Ressourcen mit ihrer Umgebung:

   | Ressource | Einstellung |
   |---|---|
   | Datenbank | Laravel Serverless Postgres |
   | Cache | Laravel Valkey, Verdrängungsrichtlinie **No eviction** |
   | WebSockets | Laravel Reverb |
   | Bucket | **Public**, Disk-Name `public` |
   | Bucket | **Private**, Disk-Name `s3` |

2. Lassen Sie **default disk** bei beiden Buckets deaktiviert und setzen Sie den erlaubten Ursprung jedes Buckets auf die URL Ihrer Anwendung. Browser laden direkt in den privaten Bucket hoch.
3. Fügen Sie diese Umgebungsvariablen hinzu. Cloud ergänzt die Zugangsdaten für Datenbank, Cache, Reverb und Buckets:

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

   Für E-Mail-Anhänge speichert Relaticle nur Pfade. Docker verwendet standardmäßig `local`. Pausieren Sie Schreibvorgänge und Worker, bevor Sie `EMAIL_ATTACHMENTS_DISK` ändern. Kopieren Sie `email-attachments/` und `email-inline-attachments/` auf den neuen privaten Speicher und prüfen Sie die Dateien unter denselben Pfaden. Starten Sie App und Worker mit derselben Einstellung neu. Sonst können Downloads fehlschlagen und E-Mails aus der Warteschlange ohne Anhänge versendet werden.

4. Setzen Sie den Build-Befehl. Cloud installiert pnpm nicht, deshalb installiert er die Version, die `package.json` festlegt:

   ```bash
   composer install --no-dev --optimize-autoloader
   npm install -g "$(node -p 'require("./package.json").packageManager')"
   pnpm install --frozen-lockfile --ignore-scripts
   pnpm run build
   php artisan scribe:generate
   php artisan optimize
   php artisan filament:optimize
   ```

5. Setzen Sie den Deploy-Befehl auf `php artisan migrate --force`.
6. Schalten Sie im App-Cluster den Scheduler ein. Fügen Sie einen Worker-Cluster hinzu (ab dem Growth-Tarif), halten Sie ihn wach und geben Sie ihm einen Hintergrundprozess: `php artisan horizon`.
7. Legen Sie im Tab Commands der Umgebung Ihren Benutzer mit allen Werten als Optionen an, denn dieser Tab kann keine Abfragen beantworten:

   ```bash
   php artisan make:filament-user --name="Your Name" --email=you@example.com --password=your-secure-password
   ```
::::

Erzeugen Sie die Passport-Schlüssel einmal mit `php artisan passport:keys --force` auf Ihrem Rechner und fügen Sie den Inhalt von `storage/oauth-private.key` und `storage/oauth-public.key` ein. `FILAMENT_FILESYSTEM_DISK` muss `s3` sein, sonst lässt sich ein auf einer Replik geschriebener Export auf einer anderen nicht herunterladen. Richten Sie es nie auf den öffentlichen Bucket, denn Exporte enthalten Kundendaten. Behalten Sie **No eviction**: Eingeplante Jobs liegen in Valkey neben dem Cache, und eine verdrängende Richtlinie kann einen davon verwerfen.

Lassen Sie `RELATICLE_CLOUD` aus der Umgebung heraus. Es lädt `packages/Cloud`, den eigenen Code von relaticle.com. Cloud startet Horizon bei jeder Bereitstellung neu, und `HORIZON_DEFAULT_MIN`, `HORIZON_DEFAULT_MAX`, `HORIZON_IMPORTS_MIN` und `HORIZON_IMPORTS_MAX` steuern die Anzahl der Worker.

## Aktualisieren

::::steps
1. Sichern Sie die Datenbank und das Storage-Volume, wie [Sichern und wiederherstellen](#sichern-und-wiederherstellen) zeigt.
2. Lesen Sie die [Release Notes](https://github.com/Relaticle/relaticle/releases) auf Breaking Changes.
3. Laden Sie die neuen Images und starten Sie neu:

   ```bash
   docker compose pull && docker compose up -d
   ```
::::

Der Container `app` führt ausstehende Migrationen aus und baut seine Caches neu auf, bevor er Anfragen bedient. Sie führen also keinen weiteren Befehl aus.

Verbundene KI-Apps behalten ihren Zugriff, weil die Schlüssel, die ihn signieren, im Storage-Volume bleiben. Version 3.22.0 und ältere bewahrten sie im Container auf. Kopieren Sie die Schlüssel in das Volume, bevor Sie von einer dieser Versionen aktualisieren. Sonst wird jede verbundene App abgewiesen, bis sie ihren Zugriff erneuert:

```bash
docker compose exec app sh -c 'mkdir -p -m 700 storage/app/passport && cp -p storage/oauth-*.key storage/app/passport/'
```

Bitten Sie die Mitglieder, ihre Arbeit vor der Aktualisierung zu speichern. Eine Seite, die währenddessen geöffnet war, fordert zum Neuladen auf und speichert bis dahin nichts. Um nicht gespeicherten Text zu behalten, wählen Sie **Abbrechen**, kopieren Sie den Text und laden Sie die Seite dann neu. Eine Installation aus dem Quellcode, etwa eine [manuelle Bereitstellung](#manuelle-bereitstellung), hat keine Version gesetzt, daher fordern ihre Seiten nur selten dazu auf. Bitten Sie die Mitglieder dort, jede geöffnete Seite neu zu laden. Ein vor der Aktualisierung geöffnetes Formular kann beim Speichern Werte benutzerdefinierter Attribute leeren.

Eine vor Oktober 2026 heruntergeladene `compose.yml` hat keinen Container `reverb`, und ihre Chat-Antworten erscheinen einige Sekunden nach dem Speichern. Laden Sie die Datei erneut herunter, um Live-Streaming zu erhalten, und führen Sie dann `docker compose up -d` aus. Übertragen Sie vorher Ihre Änderungen an der alten Datei in die `compose.override.yml`. Die neuere Datei übergibt auch die Variablen der KI-Anbieter. Ihre Container teilen einen Redis-Cache, sodass die Stopp-Schaltfläche des Chats den Worker erreicht.

### API-Skripte von vor 3.17.1 anpassen

Version 3.17.1 hat `custom_fields` in der REST-API in `custom_attributes` umbenannt. Bestehende Tokens funktionieren weiter. Ändern Sie diese Teile eines Skripts, wenn Sie über diese Version hinaus aktualisieren:

| Alter Name | Neuer Name | Was der alte Name jetzt bewirkt |
|---|---|---|
| `custom_fields` beim Erstellen oder Aktualisieren | `custom_attributes` | Liefert `422` und speichert nichts |
| `custom_fields` in einem Filter | `custom_attributes` | Liefert `422` |
| `custom_fields` in einer Antwort | `custom_attributes` | Der Schlüssel fehlt |
| `/api/v1/custom-fields` | `/api/v1/custom-attributes` | Liefert `404` |

### Jedem Zugriffstoken einen Arbeitsbereich geben

Versionen nach 3.23.0 antworten mit `403` auf ein Zugriffstoken ohne Arbeitsbereich. Ein Token, das seit Version 3.1.0 auf der Seite **Zugriffstoken** erstellt wurde, hat immer einen. Einem älteren oder im Code erzeugten Token kann er fehlen.

Das Update gibt einem solchen Token den Arbeitsbereich seines Besitzers, wenn dieser nur einen hat. Ein Besitzer mit mehreren Arbeitsbereichen erstellt für jeden ein neues Token, wie unter [Ein Token erstellen](/de/developers/rest-api/authentication#ein-token-erstellen) beschrieben. **Zugriffstoken verwalten** zeigt bei einem Token ohne Arbeitsbereich einen Strich in der Spalte **Arbeitsbereich**.

Der Header `X-Workspace-Id` wählt keinen Arbeitsbereich mehr aus. Ein Skript, das ihn gesendet hat, braucht ein Token pro Arbeitsbereich.

## Update-Prüfung

Einmal am Tag sendet der Container `scheduler` an relaticle.com eine zufällige ID, die für diese Installation erzeugt wurde, und die laufende Version. Sonst verlässt nichts den Server: keine Einträge, keine Daten von Mitgliedern oder Arbeitsbereichen, kein Hostname. Die Update-Prüfung speichert keine IP-Adresse.

Die Antwort nennt das neueste Release und das älteste Release ohne bekannte Sicherheitslücke. Ist Ihre Installation nicht aktuell, zeigt das Dashboard **Instance** im Systemadministrationsbereich einen Hinweis mit einem Link zu den [Schritten für das Update](#aktualisieren). Der Hinweis wird rot, wenn die installierte Version eine bekannte Sicherheitslücke hat.

Um die Prüfung abzuschalten, setzen Sie `RELATICLE_UPDATE_CHECK=false` in der `.env`. Eine `compose.yml`, die vor Dezember 2026 heruntergeladen wurde, gibt diese Variable nicht an den Container `scheduler` weiter. Ergänzen Sie `RELATICLE_UPDATE_CHECK: "false"` in der `compose.override.yml` unter `environment` dieses Dienstes, oder laden Sie die Datei neu herunter, wie der [Schnellstart](#schnellstart) zeigt.

Nur Images, die aus einem Release gebaut wurden, senden die Prüfung. Eine manuelle Installation hat keine Version gesetzt und sendet daher nie eine.

## Sichern und wiederherstellen

Sichern Sie die Datenbank:

```bash
docker compose exec -T postgres pg_dump -U relaticle relaticle > backup-$(date +%Y%m%d).sql
```

Für eine Wiederherstellung in eine bestehende Installation stoppen Sie die Anwendungsdienste, erstellen die Datenbank neu, importieren den Dump mit `ON_ERROR_STOP=1` und starten die Dienste wieder:

```bash
docker compose stop app horizon scheduler reverb
docker compose exec -T postgres psql -U relaticle -d postgres -c "DROP DATABASE IF EXISTS relaticle WITH (FORCE);"
docker compose exec -T postgres psql -U relaticle -d postgres -c "CREATE DATABASE relaticle OWNER relaticle;"
docker compose exec -T postgres psql -v ON_ERROR_STOP=1 -U relaticle -d relaticle < backup-20260320.sql
docker compose up -d
docker compose exec -T app php artisan cache:clear
```

Wenn Sie einen Dump direkt in eine bereits migrierte Datenbank einspielen, schlagen bestehende Tabellen und Schlüssel fehl, während `psql` trotzdem mit `0` beendet. Durch das Neuerstellen der Datenbank erhalten Sie eine saubere Wiederherstellung, und `ON_ERROR_STOP=1` bricht beim ersten SQL-Fehler ab.

Der letzte Befehl leert den Cache in Redis, den der Datenbankimport unverändert lässt. Ohne ihn können Seiten `500` liefern, nachdem Sie ein Backup einer älteren Version wiederhergestellt haben.

Um zu einer älteren Version zurückzukehren, setzen Sie deren Image-Tag und führen Sie dann diese Schritte mit dem Backup von vor der Aktualisierung aus. Der Tag allein genügt nicht: Die ältere Version kann die aktualisierte Datenbank nicht lesen.

Sichern Sie hochgeladene Dateien aus dem Storage-Volume:

```bash
docker compose cp app:/var/www/html/storage/app/. ./storage-backup
```

Für die Wiederherstellung starten Sie die Container, kopieren die Dateien zurück und machen `www-data`, den Benutzer, unter dem die App läuft, zu ihrem Eigentümer:

```bash
docker compose cp ./storage-backup/. app:/var/www/html/storage/app
docker compose exec -u root app chown -R www-data:www-data /var/www/html/storage/app
```

Behalten Sie das `/.` in beiden Kopierbefehlen bei. Ohne es können die Dateien in einem verschachtelten Ordner landen, den die App nicht liest. Ohne `chown` können Bilder `404` liefern und Uploads fehlschlagen, obwohl der Kopierbefehl Erfolg meldet. Falls Sie die App vor dem `chown` neu gestartet haben, führen Sie zusätzlich `docker compose up -d --force-recreate app` aus.

Die Wiederherstellung ersetzt Dateien mit demselben Namen. Sie löscht keine Dateien, die nach dem Backup hinzugekommen sind.

Bewahren Sie eine Kopie von `.env` an einem sicheren Ort außerhalb des Servers auf. Die Backups der Datenbank und der Dateien enthalten sie nicht. Verwenden Sie beim Umzug auf einen neuen Server denselben `APP_KEY`. Ohne ihn lassen sich verschlüsselte Daten im Backup nicht lesen, etwa die Zugriffstoken verbundener Postfächer.

Das Backup der Dateien enthält den privaten Schlüssel, der den Zugriff verbundener KI-Apps signiert. Bewahren Sie es so sicher auf wie `.env`.

Sichern Sie die Datenbank jede Nacht um 03:00 Uhr mit einem Cron-Eintrag:

```bash
0 3 * * * cd /path/to/relaticle && f=/backups/relaticle-$(date +\%Y\%m\%d).sql && docker compose exec -T postgres pg_dump -U relaticle relaticle > $f && gzip -f $f
```

## Manuelle Bereitstellung

Ohne Docker installieren und aktualisieren Sie jeden Teil selbst.

### Voraussetzungen

- PHP 8.5 mit den Erweiterungen `pdo_pgsql`, `gd`, `bcmath`, `mbstring`, `xml` und `redis`
- PostgreSQL 17 und Redis 7
- Node.js 22.22 oder neuer und Composer 2
- Nginx oder Apache und Supervisor für die Worker

### Installation

::::steps
1. Klonen Sie das Repository und installieren Sie die PHP-Abhängigkeiten:

   ```bash
   git clone https://github.com/Relaticle/relaticle.git /var/www/relaticle
   cd /var/www/relaticle
   composer install --no-dev --optimize-autoloader
   ```

2. Legen Sie die Umgebungsdatei und einen Schlüssel an:

   ```bash
   cp .env.example .env
   php artisan key:generate
   ```

3. Bearbeiten Sie die `.env`: Datenbank, E-Mail und `APP_URL`, dazu `APP_ENV=production` und `APP_DEBUG=false`. Die Beispieldatei liefert `local` und `true`. Lassen Sie `RELATICLE_CLOUD` ungesetzt, damit der eigene Code von relaticle.com in `packages/Cloud` aus App und Build herausbleibt.
4. Bauen Sie das Frontend:

   ```bash
   pnpm install --frozen-lockfile && pnpm run build
   ```

5. Richten Sie die Datenbank und den Storage-Link ein:

   ```bash
   php artisan migrate --force
   php artisan storage:link
   ```

6. Setzen Sie die Berechtigungen:

   ```bash
   chown -R www-data:www-data storage bootstrap/cache
   chmod -R 775 storage bootstrap/cache
   ```

7. Erstellen Sie Ihren Benutzer mit `php artisan make:filament-user`.
::::

### Eine manuelle Installation aktualisieren

Eine manuelle Installation hat keinen Container, der die Migrationen für Sie ausführt, deshalb führt das Update sie von Hand aus:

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

`php artisan optimize` baut die Konfigurations- und Routen-Caches neu auf. Wenn Sie Komponenten mit `php artisan filament:optimize` cachen, führen Sie es nach `php artisan up` erneut aus. Läuft PHP-FPM mit `opcache.validate_timestamps=0`, laden Sie es ebenfalls neu. Supervisor startet Horizon nach `horizon:terminate` neu.

### Nginx-Konfiguration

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

Der Block `/reverb/app/` trägt den Websocket des Chats. Setzen Sie in der `.env` `BROADCAST_CONNECTION=reverb`, `BROADCAST_REVERB_HOST=127.0.0.1` und `BROADCAST_REVERB_PORT=8080`, und lassen Sie `REVERB_HOST` leer.

### Supervisor für Horizon und Reverb

Legen Sie `/etc/supervisor/conf.d/relaticle-horizon.conf` an:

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

Legen Sie `/etc/supervisor/conf.d/relaticle-reverb.conf` an:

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

Laden Sie dann beide:

```bash
sudo supervisorctl reread
sudo supervisorctl update
```

### Scheduler-Cron

Fügen Sie der Crontab von `www-data` hinzu:

```bash
* * * * * cd /var/www/relaticle && php artisan schedule:run >> /dev/null 2>&1
```

## Fehlerbehebung

### „APP_KEY is required“ beim Start

`docker compose up -d` bricht mit `required variable APP_KEY is missing a value: APP_KEY is required` ab. Fügen Sie der `.env` einen Schlüssel hinzu und starten Sie erneut:

```bash
echo "APP_KEY=base64:$(openssl rand -base64 32)" >> .env
docker compose up -d
```

### Eine Einstellung in der .env wirkt nicht

Die `compose.yml` übergibt nur die Variablen, die sie nennt. Fügen Sie die [Override-Datei](#einstellungen-an-die-container-übergeben) hinzu und führen Sie dann `docker compose up -d` aus, das die Container mit den neuen Werten neu erstellt. Was ein Container erhält, zeigt `docker compose config`.

### Container starten ständig neu

Lesen Sie die letzten Log-Zeilen mit `docker compose logs app --tail 50`. Prüfen Sie, ob ein eigenes Setup die App startet, bevor PostgreSQL bereit ist, und ob dem Server der Arbeitsspeicher ausging.

### 500-Fehler nach der Bereitstellung

1. Lesen Sie den Fehler mit `docker compose logs app --tail 100`.
2. Prüfen Sie, ob `APP_URL` mit Ihrer Adresse übereinstimmt, samt Schema.
3. Für die vollständige Fehlerseite setzen Sie `APP_DEBUG=true`, führen `docker compose up -d` aus, lösen den Fehler erneut aus und setzen den Wert zurück.

### E-Mails werden nicht gesendet

1. Prüfen Sie, ob `MAIL_MAILER` auf `smtp` oder einem anderen echten Mailer steht, nicht auf `log`, und ob die Override-Datei ihn an `horizon` übergibt.
2. Senden Sie eine Test-E-Mail aus dem Container:

   ```bash
   docker compose exec app php artisan tinker --execute "Mail::raw('Test', fn(\$m) => \$m->to('you@example.com')->subject('Test'))"
   ```

3. Lesen Sie die E-Mail-Zeilen mit `docker compose logs app horizon | grep -i mail`.

### Der Chat bleibt bei „Thinking...“

Seit Oktober 2026 erscheint eine Antwort wenige Sekunden nach dem Speichern, auch ohne Websocket. Wartet der Chat trotzdem, hat nichts die Antwort erzeugt:

1. Prüfen Sie, ob der Job lief: `docker compose logs horizon --tail 50` zeigt `ProcessChatMessage` als `DONE`.
2. Prüfen Sie das Modell: `docker compose exec horizon php artisan chat:models --probe=<id>`. Relaticle merkt sich eine bestandene Prüfung. Prüfen Sie also auch, ob der Server des Modells noch antwortet.
3. Prüfen Sie, ob alle Container den Cache teilen: `docker compose exec horizon php artisan config:show cache.default` gibt `redis` aus.

Ob Antworten live streamen, sehen Sie im Netzwerk-Tab des Browsers: Filtern Sie nach WS und suchen Sie eine Anfrage `/reverb/app/...` mit Status 101. Fehlt sie, fehlt der Container `reverb` oder Ihr Proxy verwirft den Header `Upgrade`.

### Die Startseite zeigt die Marketing-Website von Relaticle

Bei einer manuellen Installation ist `RELATICLE_CLOUD` in der `.env` oder der Serverumgebung gesetzt. Entfernen Sie es, führen Sie `php artisan config:clear` aus (und `php artisan optimize`, wenn Sie die Konfiguration cachen), und bauen Sie das Frontend mit `pnpm run build` neu.

### Horizon verarbeitet keine Jobs

1. Prüfen Sie den Status: `docker compose exec app php artisan horizon:status`.
2. Prüfen Sie, ob der Container läuft: `docker compose ps`.
3. Lesen Sie sein Log: `docker compose logs horizon --tail 50`.
4. Starten Sie ihn neu: `docker compose restart horizon`.

### Berechtigungsfehler im Storage

```bash
docker compose exec -u root app chown -R www-data:www-data /var/www/html/storage
docker compose exec -u root app chmod -R u+rwX /var/www/html/storage
```

Eine frühere Fassung dieser Anleitung verwendete `chmod -R 775`. Der Befehl öffnet auch die Schlüsseldateien, die den Zugriff verbundener KI-Apps signieren, und deren Anfragen schlagen dann fehl. Falls Sie ihn ausgeführt haben, schließen Sie die Dateien wieder:

```bash
docker compose exec app chmod 600 storage/oauth-private.key storage/oauth-public.key
```

### Datenbankverbindung abgelehnt

1. Prüfen Sie, ob PostgreSQL läuft: `docker compose ps postgres`.
2. Lesen Sie sein Log: `docker compose logs postgres --tail 20`.
3. Beide Container lesen `DB_PASSWORD` aus derselben `.env`. PostgreSQL behält das Passwort, mit dem sein Volume angelegt wurde. Setzen Sie `DB_PASSWORD` also auf diesen Wert zurück.

## Grenzen und was nicht möglich ist

| Grenze | Detail |
|---|---|
| KI-Credits | Keine. Sie bezahlen Ihren KI-Anbieter direkt |
| Nachrichten an Rela | `CHAT_RATE_LIMIT_PER_MINUTE` pro Arbeitsbereich, standardmäßig 60 pro Minute. `0` hebt die Grenze auf |
| Antwortzeit von Rela | Eine Antwort stoppt nach {{ fact:chat.reply_timeout }} Sekunden |
| REST-API | {{ fact:api.workspace_limit }} Anfragen pro Minute und Arbeitsbereich, {{ fact:api.read_limit }} Lese- und {{ fact:api.write_limit }} Schreibzugriffe pro Token, für jeden Arbeitsbereich gleich |
| MCP-Server | {{ fact:mcp.limits }} Tool-Anfragen pro Minute und Benutzer |
| Updates | Neue Images laden und neu starten führt Migrationen aus und baut Caches neu auf, sonst nichts |
| Einstellungen in der `.env` | Nur die Variablen, die die `compose.yml` nennt, erreichen die Container, bis Sie die Override-Datei hinzufügen |
| HTTPS | Der Stack liefert reines HTTP aus. Ihr Proxy terminiert HTTPS |
| Abrechnung, Blog, Marketing-Website und diese Dokumentation | Nicht im Docker-Image |
| OpenAPI-Spezifikation | Erst nach `php artisan scribe:generate` verfügbar |
