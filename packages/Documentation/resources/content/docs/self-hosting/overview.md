---
title: Self-host Relaticle with Docker Compose
description: Run Relaticle on your own server with Docker Compose and one .env file. The guide also covers upgrades, backups, proxies and hosting platforms.
order: 1
updated: "2026-12-25"
related: [docs/self-hosting/run-local-ai-with-ollama, docs/rest-api/overview, docs/mcp/overview]
---

Put `APP_KEY`, `DB_PASSWORD` and `APP_URL` in a `.env` file next to Relaticle's `compose.yml`, then run `docker compose up -d` to start its six containers. Create your first user with `make:filament-user` in the `app` container, and sign in at `{APP_URL}/app`.

A self-hosted install is free and meters no AI credits. You run upgrades and backups yourself. Rela, the built-in AI assistant, answers through your own provider key or a [local model](/developers/self-hosting/run-local-ai-with-ollama).

## Quick start

::::steps
1. Download the compose file into an empty directory:

   ```bash
   curl -o compose.yml https://raw.githubusercontent.com/Relaticle/relaticle/main/compose.yml
   ```

2. Create a `.env` file next to it with a new key, a database password and your address:

   ```bash
   cat > .env <<EOF
   APP_KEY=base64:$(openssl rand -base64 32)
   DB_PASSWORD=$(openssl rand -hex 24)
   APP_URL=https://crm.example.com
   EOF
   ```

3. Start the containers:

   ```bash
   docker compose up -d
   ```

   Without `APP_KEY` or `DB_PASSWORD`, Compose refuses to start and prints `required variable APP_KEY is missing a value`.

4. Create your user. Pick the `app` panel when asked, then enter a name, an email and a password:

   ```bash
   docker compose exec app php artisan make:filament-user
   ```

5. Open `{APP_URL}/app` and sign in.
::::

The stack serves plain HTTP on port 80. Put a [reverse proxy](#reverse-proxy-and-ssl) in front of it for HTTPS.

## Requirements

- Docker Engine 20.10 or newer. `compose.yml` uses its `host-gateway` address.
- Docker Compose v2, run as `docker compose`.
- A domain and a reverse proxy for HTTPS.

## Pass settings to the containers

`compose.yml` hands the containers a fixed list of variables. A setting it does not name, such as Google sign-in, email sync or a feature flag, has no effect from `.env` alone. To pass the whole file, create `compose.override.yml` next to `compose.yml`:

```yaml
services:
  app:
    env_file: .env
  horizon:
    env_file: .env
  scheduler:
    env_file: .env
```

Docker Compose reads the override on its own, and a newer `compose.yml` leaves it in place. The values `compose.yml` sets itself, such as `DB_HOST`, still win. Run `docker compose config` to see what each container gets, then `docker compose up -d` to apply it.

The override also gives the `horizon` container your mail settings. `compose.yml` passes them to `app` only, and `horizon` sends the email that background jobs queue.

## Environment variables

Each section says whether `compose.yml` already passes its variables. Defaults are in brackets.

### Required

Compose refuses to start without these two.

- `APP_KEY`: the encryption key. Generate it with `openssl rand -base64 32` and prefix it with `base64:`.
- `DB_PASSWORD`: the PostgreSQL password. Use a long random value.

### Application

Passed by `compose.yml`, except `PASSKEYS_USER_HANDLE_SECRET`.

- `APP_NAME` (`Relaticle`): shown in the browser tab and in emails.
- `APP_ENV` (`production`): keep `production` on a server.
- `APP_DEBUG` (`false`): set `true` only while you debug. Debug pages expose your configuration.
- `APP_TIMEZONE` (`UTC`): the application timezone. Keep `UTC`. `compose.yml` passes it to `app` only, so another value makes `app` and `horizon` write different wall-clock times. To change it, pass it to every container through the override.
- `APP_URL` (`http://localhost`): the full address of your install, with the scheme.
- `APP_PORT` (`80`): the host port the `app` container binds to. Inside the container it listens on 8080.
- `APP_PANEL_DOMAIN` (empty): a domain such as `app.example.com` to serve the panel on its own host. Empty serves it at `/app`.
- `TRUSTED_HOSTS` (`localhost`): extra hostnames the app accepts, comma separated. The `APP_URL` host and any `*_DOMAIN` host are always accepted. Keep `localhost`, because the container health check calls it.
- `TRUSTED_PROXIES` (empty): proxy addresses whose `X-Forwarded-For`, `-Proto` and `-Port` headers the app believes, as IPs or CIDR ranges. Empty trusts every private range and loopback, which a proxy on a Docker network needs. Narrow it to your proxy so no other container can forge a client IP. `*` trusts every sender and is unsafe.
- `SESSION_SECURE_COOKIE` (empty): sends the session cookie over HTTPS only. Empty follows `APP_URL`: secure for `https://`, not secure otherwise. A browser drops a secure cookie over plain HTTP. Set `false` when people also sign in over plain HTTP, such as through a LAN IP.
- `HSTS_MAX_AGE` (`15552000`): seconds a browser keeps forcing HTTPS for your host. The header is sent only when `APP_ENV=production` and the request is HTTPS. `0` makes browsers forget it.
- `HSTS_INCLUDE_SUBDOMAINS` (`false`): `true` extends HSTS to every subdomain. Leave it off while any sibling subdomain serves plain HTTP.
- `CSP_MODE` (`enforce`): the Content-Security-Policy for HTML pages. `report-only` reports without blocking, and `off` drops the header. `frame-ancestors`, `object-src` and `base-uri` stay enforced in every mode.
- `CSP_SCRIPT_SRC`, `CSP_STYLE_SRC`, `CSP_IMG_SRC`, `CSP_FONT_SRC`, `CSP_CONNECT_SRC`, `CSP_FRAME_SRC` (empty): extra origins for that directive, comma separated. Set `CSP_IMG_SRC` when media loads from a bucket on another host. The websocket origin is added for you.
- `PASSKEYS_USER_HANDLE_SECRET` (`APP_KEY`): derives the WebAuthn user handle stored on each passkey. Set your own random value before anyone registers a passkey, so a new `APP_KEY` later does not change every handle.
- `REQUIRE_EMAIL_VERIFICATION` (`true`): `false` lets users sign in without verifying their email, for an install without mail yet. `make:filament-user` verifies the user it creates. With verification off, anyone who can reach the sign-in page can create a working account. Keep it on unless the panel is on a private network.
- `LOG_CHANNEL` (`stderr`): where logs go. `stderr` suits Docker.
- `LOG_LEVEL` (`warning`): the minimum log level. `debug` helps while troubleshooting.
- `RELATICLE_UPDATE_CHECK` (`true`): the daily update check, passed to the `scheduler` container. `false` turns it off, as [Update check](#update-check) describes.

### Mail

Passed to the `app` container only. Add the [override](#pass-settings-to-the-containers) so background jobs send mail too.

- `MAIL_MAILER` (`log`): `smtp`, `ses`, `postmark` or `log`. `log` writes each email to the log and sends nothing. `ses` needs `AWS_ACCESS_KEY_ID`, `AWS_SECRET_ACCESS_KEY` and `AWS_DEFAULT_REGION`, and `postmark` needs `POSTMARK_TOKEN`. `compose.yml` passes none of these keys, so add them through the override.
- `MAIL_HOST`, `MAIL_PORT` (`587`), `MAIL_USERNAME`, `MAIL_PASSWORD`: your SMTP server.
- `MAIL_ENCRYPTION` (`tls`): `tls` or `ssl`.
- `MAIL_FROM_ADDRESS` (`hello@example.com`) and `MAIL_FROM_NAME` (`Relaticle`): the sender.

### Database and Redis

Passed by `compose.yml`, and set up for you.

- `DB_DATABASE` and `DB_USERNAME` (`relaticle`): the PostgreSQL database and user.
- `REDIS_PASSWORD` (`null`): leave `null` for no Redis password.

### Live updates

Rela streams its replies over a websocket. The `reverb` container serves it, and the `app` container proxies it under `/reverb` on your address, so it needs no extra port, domain or certificate.

- `REVERB_APP_SECRET` (`APP_KEY`): signs messages between the app and `reverb`. Set it to rotate it apart from `APP_KEY`.
- `REVERB_HOST`, `REVERB_PORT`, `REVERB_SCHEME` (empty): only for a websocket on its own public address. They need the override.

Without the websocket the chat still works. Each reply appears a few seconds after it is saved, and the suggested next steps show after a reload.

### Sign-in and monitoring

These need the [override](#pass-settings-to-the-containers).

- `GOOGLE_CLIENT_ID`, `GOOGLE_CLIENT_SECRET`: Google sign-in. The Google button appears only when the client ID is set.
- `GOOGLE_REDIRECT_URI`: the callback. Use the path `/auth/callback/google` on your host, or the path alone to take the host from the request. Register `/auth/confirm/callback/google` and `/auth/link/callback/google` too. People use them to confirm a change and to add a sign-in account.
- `MICROSOFT_CLIENT_ID`, `MICROSOFT_CLIENT_SECRET`: Microsoft sign-in through Entra ID. Register `/auth/callback/microsoft` on your host as the redirect URI. Register `/auth/confirm/callback/microsoft` and `/auth/link/callback/microsoft` too. People use them to confirm a change and to add a sign-in account.
- `SENTRY_LARAVEL_DSN`: sends errors to Sentry.
- `FATHOM_ANALYTICS_SITE_ID`: Fathom Analytics.

### Legal and help links

These need the [override](#pass-settings-to-the-containers). A self-hosted install ships no legal pages, and relaticle.com's policies do not cover it. An unset link is not shown.

- `RELATICLE_PRIVACY_URL`: your privacy policy, linked from the sign-in footer, the onboarding screens, the scheduled-deletion page and the email accounts page.
- `RELATICLE_TERMS_URL`: your terms, linked from the sign-in footer, the onboarding screens and the scheduled-deletion page.
- `RELATICLE_CONTACT_URL`: your support page, linked from the sign-in footer.
- `DOCUMENTATION_PUBLIC_URL` (`https://relaticle.com`): where Rela and the panel's help links point. Set your own mirror if you host one.

### Email and calendar

These need the [override](#pass-settings-to-the-containers). Email and calendar sync is off until you set `RELATICLE_FEATURE_EMAIL_INTEGRATION=true`.

Google mailboxes need their own OAuth client, separate from the sign-in one, with the Gmail API and the Google Calendar API turned on. Add the scopes `gmail.readonly`, `gmail.send` and `calendar.events` to its consent screen. While the consent screen is in testing mode, only its test users can connect.

- `GMAIL_CLIENT_ID`, `GMAIL_CLIENT_SECRET`: that client.
- `GMAIL_REDIRECT_URI`: register `/email-accounts/callback/gmail` on your host in Google Cloud.

Outlook and Microsoft 365 mailboxes need an app registration in Microsoft Entra ID with the delegated Graph permissions `Mail.Read`, `Mail.Send`, `Calendars.ReadWrite`, `User.Read` and `offline_access`. The **Connect Microsoft account** button appears only when `AZURE_CLIENT_ID` is set.

- `AZURE_CLIENT_ID`, `AZURE_CLIENT_SECRET`: that app registration.
- `AZURE_REDIRECT_URI`: register `/email-accounts/callback/azure` on your host as a Web redirect URI.
- `AZURE_TENANT_ID` (`common`): your tenant ID accepts accounts from one organization only.
- `EMAIL_SYNC_INITIAL_DAYS` (unset): limits a mailbox's first import to the last N days. Unset imports the whole mailbox.

{#ai-assistant}
### AI assistant

Passed by `compose.yml`. Rela offers a model only when its provider is set, and with none set it cannot answer.

- `ANTHROPIC_API_KEY`: adds the Claude models to Rela's model picker.
- `OPENAI_API_KEY`: adds the GPT models.
- `OLLAMA_BASE_URL`, `OLLAMA_MODEL`, `SELF_HOSTED_AI_URL`, `SELF_HOSTED_AI_KEY`, `SELF_HOSTED_AI_MODELS`: a model on your own hardware, as [Run Rela on a local model with Ollama](/developers/self-hosting/run-local-ai-with-ollama) describes.
- `CHAT_RATE_LIMIT_PER_MINUTE` (`60`): messages a workspace may send to Rela per minute. `0` removes the limit.

A self-hosted install meters no AI credits, and you pay your provider directly. `CHAT_RATE_LIMIT_PER_MINUTE` is the only limit on messages to Rela. Sequences write their [AI texts](/help/sequences/create-a-sequence#let-ai-write-a-part-of-the-email) with the first provider that is set: `ANTHROPIC_API_KEY`, then `GEMINI_API_KEY`, then `OLLAMA_MODEL`, then `OPENAI_API_KEY`. The next provider writes the text when one is down, too busy or out of credit. `SELF_HOSTED_AI_URL` alone is not enough for them.

### Feature flags

These need the [override](#pass-settings-to-the-containers). They turn features on or off without a code change.

- `RELATICLE_FEATURE_ONBOARD_SEED` (`true`): adds sample companies, people and tasks to each new workspace. `false` starts empty.
- `RELATICLE_FEATURE_SOCIAL_AUTH` (`true`): Google and Microsoft sign-in. `false` keeps email, password and passkey sign-in only.
- `RELATICLE_FEATURE_DOCUMENTATION` (`true`): serves the OpenAPI spec at `/openapi.json` and `/openapi.yaml`, and the MCP guide link on the access tokens page. To serve the spec, run `php artisan scribe:generate` in the `app` container. The spec stays in the `storage` volume, so run it again after an upgrade to match the new API.
- `RELATICLE_FEATURE_EMAIL_INTEGRATION` (`false`): email and calendar sync, the email composer and the Email & calendar help pages. It needs the Google client above, and the Entra app for Microsoft accounts.
- `RELATICLE_FEATURE_SIGNUP_CHALLENGE` (`false`): asks new sign-ups to pass a Cloudflare Turnstile check, which needs `TURNSTILE_SITE_KEY` and `TURNSTILE_SECRET_KEY`. It also refuses sign-ups from Tor exit relays, from a list it refreshes every hour. Email sign-up then allows 3 accounts a day per IP address and 5 an hour across the install. Change the caps with `RELATICLE_SIGNUP_MAX_PER_IP_PER_DAY` and `RELATICLE_SIGNUP_MAX_PER_HOUR`, or set one to `0` to turn it off. Relaticle keeps each sign-up's IP address and browser for system administrators for 90 days.

Leave `RELATICLE_FEATURE_BILLING` unset. A self-hosted install has no checkout, so no workspace can subscribe. With the flag on, email sending, mailbox sync and calendar sync stop in every workspace created after your install ran its July 2026 billing migration. On a new install, that is every workspace. Queued mail fails when it comes due, and turning the flag off does not resend it. `RELATICLE_FEATURE_BLOG` does nothing here: the blog, the marketing site and these docs pages are not in the Docker image.

## Architecture

The stack runs six containers. The first four run `ghcr.io/relaticle/relaticle:latest`.

| Container | What it does |
|---|---|
| `app` | Web server on port 8080 inside. Runs pending migrations and rebuilds its caches each time it starts |
| `horizon` | Runs background jobs, including Rela's replies |
| `scheduler` | Runs recurring tasks |
| `reverb` | Streams Rela's replies to the browser |
| `postgres` | PostgreSQL 17 |
| `redis` | Cache, sessions and queues, saved to disk |

| Volume | Holds |
|---|---|
| `postgres` | The database. Back it up |
| `storage` | Uploaded files. Back it up |
| `redis` | Redis data |

Only `app` publishes a port, `APP_PORT` on the host. The containers reach each other on Docker's internal network, and the browser reaches the websocket through `app` at `/reverb`.

## Create the admin accounts

The Quick Start creates a user of the CRM panel at `{APP_URL}/app`. With `APP_PANEL_DOMAIN` set, the panel is on that host instead.

The `sysadmin` panel at `{APP_URL}/sysadmin` manages every workspace and user of your install. Create its first account by picking `sysadmin` at the `make:filament-user` prompt, or with:

```bash
docker compose exec app php artisan sysadmin:create
```

It opens on the **Instance** dashboard, which counts the users, workspaces, companies, people and opportunities of your install.

{#reverse-proxy-and-ssl}
## Reverse proxy and SSL

The `app` container serves HTTP. A reverse proxy in front of it handles HTTPS and forwards traffic to `APP_PORT`.

Passkeys need HTTPS, and a passkey is bound to the host it was registered on: `APP_PANEL_DOMAIN` when set, otherwise the `APP_URL` host. Keep that hostname stable.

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

The `Upgrade` and `Connection` headers carry the chat websocket. A proxy that drops them still serves the app, and replies then appear a few seconds late.

### Caddy

```
crm.example.com {
    reverse_proxy 127.0.0.1:80
}
```

Caddy gets certificates from Let's Encrypt and forwards websockets without extra configuration.

### Traefik

Add these labels to the `app` service, in `compose.override.yml` so a newer `compose.yml` keeps them:

```yaml
labels:
  - "traefik.enable=true"
  - "traefik.http.routers.relaticle.rule=Host(`crm.example.com`)"
  - "traefik.http.routers.relaticle.entrypoints=websecure"
  - "traefik.http.routers.relaticle.tls.certresolver=letsencrypt"
  - "traefik.http.services.relaticle.loadbalancer.server.port=8080"
```

### What the app expects from a proxy

- Set `APP_URL` to your public HTTPS address.
- Forward the real `Host` header. The app answers `400` to a host that is not the `APP_URL` host, `www.` plus it, a `*_DOMAIN` or a `TRUSTED_HOSTS` entry.
- Never pass a client's `X-Forwarded-Host` through. The app ignores it and `X-Forwarded-Prefix`.
- A probe that calls the container by IP or an internal name needs that name in `TRUSTED_HOSTS`, or must send your domain as `Host`.
- Never publish the app port directly to an untrusted network.

## Deploy on a hosting platform

### Dokploy

::::steps
1. In the [Dokploy](https://dokploy.com/) dashboard, click **Create Project** and name it.
2. In the project, click **Create Service**, select **Compose**, set the source to **Raw**, paste the [compose.yml](https://raw.githubusercontent.com/Relaticle/relaticle/main/compose.yml) and click **Create**.
3. In the service's **Environment** tab, add the variables. `APP_PORT=8080` keeps the stack off Dokploy's own port 80:

   ```bash
   APP_KEY=base64:your-generated-key-here
   DB_PASSWORD=your-secure-database-password
   APP_URL=https://crm.yourdomain.com
   APP_PORT=8080
   ```

4. Click **Deploy** and wait for the health checks to pass.
5. In the `app` service's **Domains** tab, add your domain, set the container port to `8080` and turn on HTTPS.
6. Open the Dokploy terminal for the `app` container and run `php artisan make:filament-user`.
::::

### Selfhost.dev

[Selfhost.dev](https://selfhost.dev/) deploys Relaticle from a one-click template on a managed server. It generates `APP_KEY`, the database password and `APP_URL`, and creates your admin account, so you run no command.

::::steps
1. Sign up at [console.selfhost.dev](https://console.selfhost.dev/).
2. Open the [Relaticle deployment page](https://console.selfhost.dev/deploy/relaticle?src=relaticle_docs), or search for **Relaticle** under **Templates** in **Projects**.
3. Review the server (type, region and size) and the login email. The region cannot change after deployment.
4. Click **Deploy**. Your admin account is created once the migrations finish.
5. Optional: to use your own domain, open the service and go to **Settings** → **Domain**. Enter it under **Your domain** and click **Add domain**. Add the A record shown to your DNS, then click **Check now**.
6. Click **Open Relaticle** and sign in with the email and password in the service's **Credentials** section.
::::

### Railway

[Railway](https://railway.com/) runs Relaticle, PostgreSQL and Redis from the [template we maintain](https://railway.com/deploy/relaticle-2). It generates `APP_KEY` and the passwords, sets `APP_URL` and creates your first user, so you run no command. It needs the Hobby plan or higher.

::::steps
1. Open the [Relaticle template](https://railway.com/deploy/relaticle-2) and click **Deploy Now**.
2. On the **Relaticle** service, enter your email address in `FIRST_USER_EMAIL` and click **Save Config**. Then click **Deploy**.
3. When the service is running, copy `FIRST_USER_PASSWORD` from its **Variables** tab.
4. Open the service's public address and sign in. Then change the password on the **Security** tab of your settings.
5. Copy `APP_KEY` from the **Variables** tab and keep it outside Railway. Encrypted data in a backup cannot be read without it.
6. In the **Backups** tab of the **Postgres** and **Relaticle** services, turn on a backup schedule.
::::

Railway blocks SMTP on the Hobby plan. To send email, set `MAIL_MAILER=postmark`, `POSTMARK_TOKEN` and `MAIL_FROM_ADDRESS` on the **Relaticle** service. The template page also covers custom domains and upgrades.

### Coolify

::::steps
1. In the [Coolify](https://coolify.io/) dashboard, click **New Project**, then **Add Resource**, select **Docker Compose**, choose **Empty** and paste the [compose.yml](https://raw.githubusercontent.com/Relaticle/relaticle/main/compose.yml).
2. In **Environment Variables**, add `APP_KEY`, `DB_PASSWORD` and `APP_URL`.
3. In the app service's **Settings**, set your domain. Coolify provisions the certificate.
4. Click **Deploy**.
5. In Coolify's **Terminal** for the `app` container, run `php artisan make:filament-user`.
::::

### Simafri

[Simafri](https://www.simafri.com/) runs Relaticle with this guide's Docker Compose setup on a managed VPS, where Simafri keeps the server updated and backed up. Its [step-by-step guide](https://www.simafri.com/en/guides/self-host-relaticle/) pins the image to a release and covers backups and restores.

::::steps
1. Order a VPS with at least 6 GB of memory and point your domain to it.
2. Download `compose.yml` and create `.env` with `APP_KEY`, `DB_PASSWORD`, `APP_URL` and `APP_PORT=127.0.0.1:8081`, so that only Caddy reaches the app.
3. Pin `ghcr.io/relaticle/relaticle` to a release in `compose.override.yml`, then run `docker compose up -d`.
4. Create your user with `docker compose exec app php artisan make:filament-user --panel=app` and the system administrator with `docker compose exec app php artisan sysadmin:create`.
5. Add your domain to Caddy with `reverse_proxy 127.0.0.1:8081`, reload it, and sign in at `{APP_URL}/app`.
::::

### Laravel Cloud

Laravel Cloud runs Relaticle without Docker. Each web and worker replica has its own short-lived disk, so every file Relaticle keeps goes to object storage.

::::steps
1. Create an application from your fork of the repository, and attach these resources to its environment:

   | Resource | Setting |
   |---|---|
   | Database | Laravel Serverless Postgres |
   | Cache | Laravel Valkey, eviction policy **No eviction** |
   | WebSockets | Laravel Reverb |
   | Bucket | **Public**, disk name `public` |
   | Bucket | **Private**, disk name `s3` |

2. Leave **default disk** unchecked on both buckets, and set each bucket's allowed origin to your application's URL. Browsers upload straight to the private bucket.
3. Add these environment variables. Cloud injects the database, cache, Reverb and bucket credentials:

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

   Email attachments store paths only. Docker keeps them on `local` by default. Before changing `EMAIL_ATTACHMENTS_DISK`, pause writes and workers. Copy `email-attachments/` and `email-inline-attachments/` to the new private disk and verify the files at the same paths. Restart the app and workers with the same setting. Otherwise, downloads can fail and queued emails can go out without attachments.

4. Set the build command. Cloud does not install pnpm, so it installs the version `package.json` pins:

   ```bash
   composer install --no-dev --optimize-autoloader
   npm install -g "$(node -p 'require("./package.json").packageManager')"
   pnpm install --frozen-lockfile --ignore-scripts
   pnpm run build
   php artisan scribe:generate
   php artisan optimize
   php artisan filament:optimize
   ```

5. Set the deploy command to `php artisan migrate --force`.
6. Turn on the Scheduler toggle on the App cluster. Add a worker cluster (Growth plan or higher), keep it awake, and give it one background process: `php artisan horizon`.
7. In the environment's Commands tab, create your user with every value as an option, because that tab cannot answer prompts:

   ```bash
   php artisan make:filament-user --name="Your Name" --email=you@example.com --password=your-secure-password
   ```
::::

Generate the Passport keys once with `php artisan passport:keys --force` on your machine, and paste the contents of `storage/oauth-private.key` and `storage/oauth-public.key`. `FILAMENT_FILESYSTEM_DISK` must be `s3`, or an export written on one replica cannot be downloaded from another. Never point it at the public bucket, because exports hold customer data. Keep **No eviction**: queued jobs live in Valkey next to the cache, and an evicting policy can drop one.

Leave `RELATICLE_CLOUD` out of the environment. It loads `packages/Cloud`, relaticle.com's own code. Cloud restarts Horizon on each deployment, and `HORIZON_DEFAULT_MIN`, `HORIZON_DEFAULT_MAX`, `HORIZON_IMPORTS_MIN` and `HORIZON_IMPORTS_MAX` tune the worker counts.

## Upgrade

::::steps
1. Before upgrading, back up the database and the storage volume, as [Back up and restore](#back-up-and-restore) shows.
2. Read the [release notes](https://github.com/Relaticle/relaticle/releases) for breaking changes.
3. Pull the new images and restart:

   ```bash
   docker compose pull && docker compose up -d
   ```
::::

The `app` container runs pending migrations and rebuilds its caches before it serves traffic, so you run no other command.

Connected AI apps keep their access, because the keys that sign it stay in the storage volume. Version 3.22.0 and older kept them inside the container. Before you upgrade from one of those versions, copy the keys to the volume. Otherwise each connected app is refused until it renews its access:

```bash
docker compose exec app sh -c 'mkdir -p -m 700 storage/app/passport && cp -p storage/oauth-*.key storage/app/passport/'
```

Ask members to save their work before you upgrade. A page that was open during the upgrade asks to be reloaded, and saves nothing until it is. To keep unsaved text, choose **Cancel**, copy the text, then reload the page. An install that runs from source, such as a [manual deployment](#manual-deployment), has no version set, so its pages rarely ask. There, tell members to reload every open page. A form opened before the upgrade can clear custom attribute values when it is saved.

A `compose.yml` downloaded before October 2026 has no `reverb` container, and its chat replies appear a few seconds after they are saved. Download the file again to get live streaming, then run `docker compose up -d`. Copy any edits you made to the old file into `compose.override.yml` first. The newer file also passes the AI provider variables. Its containers share one Redis cache, which lets the chat's Stop button reach the worker.

### Update API scripts written before 3.17.1

Version 3.17.1 renamed `custom_fields` to `custom_attributes` in the REST API. Existing tokens keep working. Change these parts of a script when you upgrade past that version:

| Old name | New name | What the old name does now |
|---|---|---|
| `custom_fields` in a create or update | `custom_attributes` | Returns `422` and saves nothing |
| `custom_fields` in a filter | `custom_attributes` | Returns `422` |
| `custom_fields` in a response | `custom_attributes` | The key is gone |
| `/api/v1/custom-fields` | `/api/v1/custom-attributes` | Returns `404` |

### Give every access token a workspace

Versions after 3.23.0 answer `403` to an access token that has no workspace. A token created on the **Access Tokens** page since version 3.1.0 always has one. An older token, or one made in code, may not.

The upgrade gives such a token its owner's workspace when the owner has only one. An owner with several workspaces creates a new token for each, as [Create a token](/developers/rest-api/authentication#create-a-token) describes. **Manage Access Tokens** shows a dash in the **Workspace** column of a token without one.

The `X-Workspace-Id` header no longer picks a workspace. A script that sent it needs one token per workspace.

## Update check

Once a day, the `scheduler` container sends relaticle.com a random ID created for this install and the version it runs. Nothing else leaves the server: no records, no member or workspace data, no hostname. The update check stores no IP address.

The reply names the newest release and the oldest release with no known vulnerability. When your install is behind, the **Instance** dashboard in the system admin panel shows a notice that links to the [upgrade steps](#upgrade). The notice turns red when the installed version has a known vulnerability.

To turn the check off, set `RELATICLE_UPDATE_CHECK=false` in `.env`. A `compose.yml` downloaded before December 2026 does not pass that variable to the `scheduler` container. Add `RELATICLE_UPDATE_CHECK: "false"` under that service's `environment` in `compose.override.yml`, or download the file again as [Quick start](#quick-start) shows.

Only images built from a release send the check. A manual install has no version set, so it never sends one.

## Back up and restore

Back up the database:

```bash
docker compose exec -T postgres pg_dump -U relaticle relaticle > backup-$(date +%Y%m%d).sql
```

To restore into an existing install, stop the application services, recreate the database, import the dump with `ON_ERROR_STOP=1`, and start the services again:

```bash
docker compose stop app horizon scheduler reverb
docker compose exec -T postgres psql -U relaticle -d postgres -c "DROP DATABASE IF EXISTS relaticle WITH (FORCE);"
docker compose exec -T postgres psql -U relaticle -d postgres -c "CREATE DATABASE relaticle OWNER relaticle;"
docker compose exec -T postgres psql -v ON_ERROR_STOP=1 -U relaticle -d relaticle < backup-20260320.sql
docker compose up -d
docker compose exec -T app php artisan cache:clear
```

Piping a dump straight into a migrated database fails on existing tables and keys while `psql` still exits `0`. Recreating the database first gives you a clean restore, and `ON_ERROR_STOP=1` stops on the first SQL error.

The last command clears the cache in Redis, which the database import leaves as it was. Without it, pages can return `500` after you restore a backup from an older version.

To go back to an older version, set its image tag, then run these steps with the backup you took before the upgrade. The tag alone is not enough: the older version cannot read the upgraded database.

Back up uploaded files from the storage volume:

```bash
docker compose cp app:/var/www/html/storage/app/. ./storage-backup
```

To restore them, start the containers, copy the files back and make `www-data`, the user the app runs as, their owner:

```bash
docker compose cp ./storage-backup/. app:/var/www/html/storage/app
docker compose exec -u root app chown -R www-data:www-data /var/www/html/storage/app
```

Keep the `/.` in both copy commands. Without it, the files can land in a nested folder that the app does not read. Without the `chown`, images can return `404` and uploads can fail, even though the copy reports success. If you restarted the app before the `chown`, also run `docker compose up -d --force-recreate app`.

The restore replaces files with the same name. It does not delete files added after the backup.

Keep a copy of `.env` in a safe place outside the server. The database and file backups do not contain it. When you move to a new server, use the same `APP_KEY`. Without it, encrypted data in the backup, such as the access tokens of connected mailboxes, cannot be read.

The file backup holds the private key that signs the access of connected AI apps. Store it as safely as `.env`.

Back up the database every night at 03:00 with a cron entry:

```bash
0 3 * * * cd /path/to/relaticle && f=/backups/relaticle-$(date +\%Y\%m\%d).sql && docker compose exec -T postgres pg_dump -U relaticle relaticle > $f && gzip -f $f
```

## Manual deployment

Without Docker, you install and update every part yourself.

### Requirements

- PHP 8.5 with the `pdo_pgsql`, `gd`, `bcmath`, `mbstring`, `xml` and `redis` extensions
- PostgreSQL 17 and Redis 7
- Node.js 22.22 or newer, and Composer 2
- Nginx or Apache, and Supervisor for the workers

### Installation

::::steps
1. Clone the repository and install the PHP dependencies:

   ```bash
   git clone https://github.com/Relaticle/relaticle.git /var/www/relaticle
   cd /var/www/relaticle
   composer install --no-dev --optimize-autoloader
   ```

2. Create the environment file and a key:

   ```bash
   cp .env.example .env
   php artisan key:generate
   ```

3. Edit `.env`: your database, mail and `APP_URL`, plus `APP_ENV=production` and `APP_DEBUG=false`. The example file ships `local` and `true`. Leave `RELATICLE_CLOUD` unset, so relaticle.com's own code in `packages/Cloud` stays out of the app and the build.
4. Build the frontend:

   ```bash
   pnpm install --frozen-lockfile && pnpm run build
   ```

5. Set up the database and the storage link:

   ```bash
   php artisan migrate --force
   php artisan storage:link
   ```

6. Set permissions:

   ```bash
   chown -R www-data:www-data storage bootstrap/cache
   chmod -R 775 storage bootstrap/cache
   ```

7. Create your user with `php artisan make:filament-user`.
::::

### Update a manual install

A manual install has no container to run migrations for you, so the update runs them by hand:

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

`php artisan optimize` rebuilds the config and route caches. If you cache components with `php artisan filament:optimize`, run it again after `php artisan up`. If PHP-FPM runs with `opcache.validate_timestamps=0`, reload it too. Supervisor restarts Horizon after `horizon:terminate`.

### Nginx configuration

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

The `/reverb/app/` block carries the chat websocket. In `.env`, set `BROADCAST_CONNECTION=reverb`, `BROADCAST_REVERB_HOST=127.0.0.1` and `BROADCAST_REVERB_PORT=8080`, and leave `REVERB_HOST` empty.

### Supervisor for Horizon and Reverb

Create `/etc/supervisor/conf.d/relaticle-horizon.conf`:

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

Create `/etc/supervisor/conf.d/relaticle-reverb.conf`:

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

Then load both:

```bash
sudo supervisorctl reread
sudo supervisorctl update
```

### Scheduler cron

Add to `www-data`'s crontab:

```bash
* * * * * cd /var/www/relaticle && php artisan schedule:run >> /dev/null 2>&1
```

## Troubleshooting

### "APP_KEY is required" on startup

`docker compose up -d` stops with `required variable APP_KEY is missing a value: APP_KEY is required`. Add a key to `.env` and start again:

```bash
echo "APP_KEY=base64:$(openssl rand -base64 32)" >> .env
docker compose up -d
```

### A setting in .env has no effect

`compose.yml` passes only the variables it names. Add the [override](#pass-settings-to-the-containers), then run `docker compose up -d`, which recreates the containers with the new values. Check what a container gets with `docker compose config`.

### Container restart loops

Read the last log lines with `docker compose logs app --tail 50`. Check whether a custom setup starts the app before PostgreSQL is healthy, and whether the server ran out of memory.

### 500 errors after deployment

1. Read the error with `docker compose logs app --tail 100`.
2. Check that `APP_URL` matches your address, scheme included.
3. For the full error page, set `APP_DEBUG=true`, run `docker compose up -d`, reproduce it, then set it back.

### Email not sending

1. Check that `MAIL_MAILER` is `smtp` or another real mailer, not `log`, and that the override passes it to `horizon`.
2. Send a test mail from the container:

   ```bash
   docker compose exec app php artisan tinker --execute "Mail::raw('Test', fn(\$m) => \$m->to('you@example.com')->subject('Test'))"
   ```

3. Read the mail lines with `docker compose logs app horizon | grep -i mail`.

### Chat stays on "Thinking..."

Since October 2026 a reply appears a few seconds after it is saved, even without the websocket. If the chat still waits, nothing produced the reply:

1. Check the job ran: `docker compose logs horizon --tail 50` shows `ProcessChatMessage` as `DONE`.
2. Probe the model: `docker compose exec horizon php artisan chat:models --probe=<id>`. Relaticle remembers a probe that passed, so also check that the model's server still answers.
3. Check every container shares the cache: `docker compose exec horizon php artisan config:show cache.default` prints `redis`.

To see whether replies stream live, open the browser's Network tab, filter by WS and look for a `/reverb/app/...` request with status 101. Without one, the `reverb` container is missing or your proxy drops the `Upgrade` header.

### The homepage shows the Relaticle marketing site

On a manual install, `RELATICLE_CLOUD` is set in `.env` or the server environment. Remove it, run `php artisan config:clear` (and `php artisan optimize` if you cache configuration), then rebuild the frontend with `pnpm run build`.

### Horizon not processing jobs

1. Check the status: `docker compose exec app php artisan horizon:status`.
2. Check the container runs: `docker compose ps`.
3. Read its log: `docker compose logs horizon --tail 50`.
4. Restart it: `docker compose restart horizon`.

### Permission errors on storage

```bash
docker compose exec -u root app chown -R www-data:www-data /var/www/html/storage
docker compose exec -u root app chmod -R u+rwX /var/www/html/storage
```

An earlier version of this guide used `chmod -R 775`. It also opens the key files that sign the access of connected AI apps, and their requests then fail. If you ran it, close them again:

```bash
docker compose exec app chmod 600 storage/oauth-private.key storage/oauth-public.key
```

### Database connection refused

1. Check PostgreSQL runs: `docker compose ps postgres`.
2. Read its log: `docker compose logs postgres --tail 20`.
3. Both containers read `DB_PASSWORD` from the same `.env`. PostgreSQL keeps the password its volume was created with, so set `DB_PASSWORD` back to that value.

## Limits and what it can't do

| Limit | Detail |
|---|---|
| AI credits | None. You pay your AI provider directly |
| Messages to Rela | `CHAT_RATE_LIMIT_PER_MINUTE` per workspace, 60 a minute by default. `0` removes it |
| Rela reply time | A reply stops after {{ fact:chat.reply_timeout }} seconds |
| REST API | {{ fact:api.workspace_limit }} requests a minute per workspace, {{ fact:api.read_limit }} reads and {{ fact:api.write_limit }} writes per token, the same for every workspace |
| MCP server | {{ fact:mcp.limits }} tool requests a minute for each user |
| Upgrades | Pulling new images and restarting runs migrations and rebuilds caches, and nothing else |
| Settings in `.env` | Only the variables `compose.yml` names reach the containers, until you add the override |
| HTTPS | The stack serves plain HTTP. Your proxy terminates HTTPS |
| Billing, blog, marketing site and these docs | Not in the Docker image |
| OpenAPI spec | Served only after `php artisan scribe:generate` |
