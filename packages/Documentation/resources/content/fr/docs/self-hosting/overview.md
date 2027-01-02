---
title: Auto-héberger Relaticle avec Docker Compose
description: Exécutez Relaticle sur votre propre serveur avec Docker Compose et un fichier .env. Le guide couvre aussi les mises à jour, sauvegardes, proxys et plateformes.
order: 1
updated: "2026-12-25"
related: [docs/self-hosting/run-local-ai-with-ollama, docs/rest-api/overview, docs/mcp/overview]
source: e3cbb89b7720
---

Placez `APP_KEY`, `DB_PASSWORD` et `APP_URL` dans un fichier `.env` à côté du `compose.yml` de Relaticle, puis lancez `docker compose up -d` pour démarrer ses six conteneurs. Créez ensuite votre premier utilisateur avec `make:filament-user` dans le conteneur `app`, et connectez-vous sur `{APP_URL}/app`.

Une installation auto-hébergée est gratuite et ne consomme aucun crédit d'IA. Vous gérez vous-même les mises à jour et les sauvegardes. Rela, l'assistant IA intégré, répond avec votre propre clé de fournisseur ou un [modèle local](/fr/developers/self-hosting/run-local-ai-with-ollama).

## Démarrage rapide

::::steps
1. Téléchargez le fichier Compose dans un répertoire vide :

   ```bash
   curl -o compose.yml https://raw.githubusercontent.com/Relaticle/relaticle/main/compose.yml
   ```

2. Créez à côté un fichier `.env` avec une nouvelle clé, un mot de passe de base de données et votre adresse :

   ```bash
   cat > .env <<EOF
   APP_KEY=base64:$(openssl rand -base64 32)
   DB_PASSWORD=$(openssl rand -hex 24)
   APP_URL=https://crm.example.com
   EOF
   ```

3. Démarrez les conteneurs :

   ```bash
   docker compose up -d
   ```

   Sans `APP_KEY` ou `DB_PASSWORD`, Compose refuse de démarrer et affiche `required variable APP_KEY is missing a value`.

4. Créez votre utilisateur. Choisissez le panneau `app` quand la question s'affiche, puis saisissez un nom, une adresse e-mail et un mot de passe :

   ```bash
   docker compose exec app php artisan make:filament-user
   ```

5. Ouvrez `{APP_URL}/app` et connectez-vous.
::::

La pile sert du HTTP non chiffré sur le port 80. Placez un [proxy inverse](#proxy-inverse-et-ssl) devant pour le HTTPS.

## Prérequis

- Docker Engine 20.10 ou plus récent. `compose.yml` utilise son adresse `host-gateway`.
- Docker Compose v2, lancé avec `docker compose`.
- Un domaine et un proxy inverse pour le HTTPS.

## Transmettre les réglages aux conteneurs

`compose.yml` transmet aux conteneurs une liste fixe de variables. Un réglage qu'il ne nomme pas, comme la connexion avec Google, la synchronisation des e-mails ou un feature flag, n'a aucun effet depuis le seul `.env`. Pour transmettre tout le fichier, créez `compose.override.yml` à côté de `compose.yml` :

```yaml
services:
  app:
    env_file: .env
  horizon:
    env_file: .env
  scheduler:
    env_file: .env
```

Docker Compose lit l'override de lui-même, et un `compose.yml` plus récent le laisse en place. Les valeurs que `compose.yml` définit lui-même, comme `DB_HOST`, restent prioritaires. Lancez `docker compose config` pour voir ce que reçoit chaque conteneur, puis `docker compose up -d` pour l'appliquer.

L'override donne aussi vos réglages d'e-mail au conteneur `horizon`. `compose.yml` ne les transmet qu'à `app`, alors que `horizon` envoie les e-mails que les tâches en arrière-plan mettent en file d'attente.

## Variables d'environnement

Chaque section indique si `compose.yml` transmet déjà ses variables. Les valeurs par défaut sont entre parenthèses.

### Obligatoires

Compose refuse de démarrer sans ces deux variables.

- `APP_KEY` : la clé de chiffrement. Générez-la avec `openssl rand -base64 32` et préfixez-la par `base64:`.
- `DB_PASSWORD` : le mot de passe PostgreSQL. Utilisez une longue valeur aléatoire.

### Application

Transmises par `compose.yml`, sauf `PASSKEYS_USER_HANDLE_SECRET`.

- `APP_NAME` (`Relaticle`) : affiché dans l'onglet du navigateur et dans les e-mails.
- `APP_ENV` (`production`) : gardez `production` sur un serveur.
- `APP_DEBUG` (`false`) : `true` seulement pendant un débogage. Les pages de débogage exposent votre configuration.
- `APP_TIMEZONE` (`UTC`) : le fuseau horaire de l'application. Gardez `UTC`. `compose.yml` le transmet au seul conteneur `app`, donc une autre valeur fait écrire à `app` et `horizon` des heures différentes. Pour le changer, transmettez-le à chaque conteneur avec l'override.
- `APP_URL` (`http://localhost`) : l'adresse complète de votre installation, avec le schéma.
- `APP_PORT` (`80`) : le port de l'hôte auquel le conteneur `app` se lie. Dans le conteneur, il écoute sur 8080.
- `APP_PANEL_DOMAIN` (vide) : un domaine comme `app.example.com` pour servir le panneau sur son propre hôte. Vide le sert sous `/app`.
- `TRUSTED_HOSTS` (`localhost`) : d'autres noms d'hôte acceptés par l'application, séparés par des virgules. L'hôte de `APP_URL` et tout hôte `*_DOMAIN` sont toujours acceptés. Gardez `localhost`, car le contrôle de santé du conteneur l'appelle.
- `TRUSTED_PROXIES` (vide) : les adresses de proxy dont l'application croit les en-têtes `X-Forwarded-For`, `-Proto` et `-Port`, en IP ou en plages CIDR. Vide fait confiance à toutes les plages privées et au loopback, ce dont un proxy sur un réseau Docker a besoin. Limitez-le à votre proxy pour qu'aucun autre conteneur ne falsifie une IP cliente. `*` fait confiance à tout expéditeur et n'est pas sûr.
- `SESSION_SECURE_COOKIE` (vide) : envoie le cookie de session uniquement en HTTPS. Vide suit `APP_URL` : sécurisé avec `https://`, non sécurisé sinon. Un navigateur rejette un cookie sécurisé en HTTP non chiffré. Mettez `false` si l'on se connecte aussi en HTTP non chiffré, par exemple par une IP du réseau local.
- `HSTS_MAX_AGE` (`15552000`) : les secondes pendant lesquelles un navigateur impose le HTTPS pour votre hôte. L'en-tête n'est envoyé qu'avec `APP_ENV=production` et une requête HTTPS. `0` le fait oublier aux navigateurs.
- `HSTS_INCLUDE_SUBDOMAINS` (`false`) : `true` étend HSTS à tous les sous-domaines. Laissez-le désactivé tant qu'un sous-domaine voisin sert du HTTP non chiffré.
- `CSP_MODE` (`enforce`) : la Content-Security-Policy des pages HTML. `report-only` signale sans bloquer, et `off` retire l'en-tête. `frame-ancestors`, `object-src` et `base-uri` restent appliqués dans tous les modes.
- `CSP_SCRIPT_SRC`, `CSP_STYLE_SRC`, `CSP_IMG_SRC`, `CSP_FONT_SRC`, `CSP_CONNECT_SRC`, `CSP_FRAME_SRC` (vide) : des origines supplémentaires pour cette directive, séparées par des virgules. Définissez `CSP_IMG_SRC` quand les médias viennent d'un bucket sur un autre hôte. L'origine du websocket est ajoutée pour vous.
- `PASSKEYS_USER_HANDLE_SECRET` (`APP_KEY`) : dérive l'identifiant utilisateur WebAuthn stocké sur chaque clé d'accès. Définissez votre propre valeur aléatoire avant que quiconque enregistre une clé d'accès, pour qu'un nouveau `APP_KEY` ne change pas ensuite tous les identifiants.
- `REQUIRE_EMAIL_VERIFICATION` (`true`) : `false` permet de se connecter sans vérifier son e-mail, pour une installation qui n'envoie pas encore d'e-mails. `make:filament-user` vérifie l'utilisateur qu'il crée. Sans vérification, quiconque atteint la page de connexion peut créer un compte fonctionnel. Gardez-la active, sauf si le panneau est sur un réseau privé.
- `LOG_CHANNEL` (`stderr`) : la destination des journaux. `stderr` convient à Docker.
- `LOG_LEVEL` (`warning`) : le niveau minimal des journaux. `debug` aide à diagnostiquer un problème.
- `RELATICLE_UPDATE_CHECK` (`true`) : la vérification quotidienne des mises à jour, transmise au conteneur `scheduler`. `false` la désactive, comme l'explique [Vérification des mises à jour](#vérification-des-mises-à-jour).

### E-mail

Transmises au seul conteneur `app`. Ajoutez l'[override](#transmettre-les-réglages-aux-conteneurs) pour que les tâches en arrière-plan envoient aussi des e-mails.

- `MAIL_MAILER` (`log`) : `smtp`, `ses`, `postmark` ou `log`. `log` écrit chaque e-mail dans le journal et n'envoie rien. `ses` demande `AWS_ACCESS_KEY_ID`, `AWS_SECRET_ACCESS_KEY` et `AWS_DEFAULT_REGION`, et `postmark` demande `POSTMARK_TOKEN`. `compose.yml` ne transmet aucune de ces clés, ajoutez-les donc avec l'override.
- `MAIL_HOST`, `MAIL_PORT` (`587`), `MAIL_USERNAME`, `MAIL_PASSWORD` : votre serveur SMTP.
- `MAIL_ENCRYPTION` (`tls`) : `tls` ou `ssl`.
- `MAIL_FROM_ADDRESS` (`hello@example.com`) et `MAIL_FROM_NAME` (`Relaticle`) : l'expéditeur.

### Base de données et Redis

Transmises par `compose.yml` et déjà configurées.

- `DB_DATABASE` et `DB_USERNAME` (`relaticle`) : la base PostgreSQL et son utilisateur.
- `REDIS_PASSWORD` (`null`) : laissez `null` pour Redis sans mot de passe.

### Mises à jour en direct

Rela diffuse ses réponses par un websocket. Le conteneur `reverb` le sert, et le conteneur `app` le relaie sous `/reverb` sur votre adresse : il ne demande ni port, ni domaine, ni certificat de plus.

- `REVERB_APP_SECRET` (`APP_KEY`) : signe les messages entre l'application et `reverb`. Définissez-le pour le changer indépendamment de `APP_KEY`.
- `REVERB_HOST`, `REVERB_PORT`, `REVERB_SCHEME` (vide) : seulement pour un websocket avec sa propre adresse publique. Elles demandent l'override.

Sans le websocket, le chat fonctionne toujours. Chaque réponse apparaît quelques secondes après son enregistrement, et les étapes suivantes suggérées s'affichent après un rechargement.

### Connexion et supervision

Ces variables demandent l'[override](#transmettre-les-réglages-aux-conteneurs).

- `GOOGLE_CLIENT_ID`, `GOOGLE_CLIENT_SECRET` : la connexion avec Google. Le bouton Google n'apparaît que si l'ID client est défini.
- `GOOGLE_REDIRECT_URI` : le callback. Utilisez le chemin `/auth/callback/google` sur votre hôte, ou le chemin seul pour prendre l'hôte de la requête. Enregistrez aussi `/auth/confirm/callback/google` et `/auth/link/callback/google`. Ils servent à confirmer une modification et à ajouter un compte de connexion.
- `MICROSOFT_CLIENT_ID`, `MICROSOFT_CLIENT_SECRET` : la connexion avec Microsoft via Entra ID. Enregistrez `/auth/callback/microsoft` sur votre hôte comme URI de redirection. Enregistrez aussi `/auth/confirm/callback/microsoft` et `/auth/link/callback/microsoft`. Ils servent à confirmer une modification et à ajouter un compte de connexion.
- `SENTRY_LARAVEL_DSN` : envoie les erreurs à Sentry.
- `FATHOM_ANALYTICS_SITE_ID` : Fathom Analytics.

### Liens juridiques et d'aide

Ces variables demandent l'[override](#transmettre-les-réglages-aux-conteneurs). Une installation auto-hébergée ne fournit aucune page juridique, et les politiques de relaticle.com ne la couvrent pas. Un lien non défini n'est pas affiché.

- `RELATICLE_PRIVACY_URL` : votre politique de confidentialité, liée depuis le pied des pages de connexion, les écrans d'accueil, la page de suppression programmée et la page des boîtes mail.
- `RELATICLE_TERMS_URL` : vos conditions d'utilisation, liées depuis le pied des pages de connexion, les écrans d'accueil et la page de suppression programmée.
- `RELATICLE_CONTACT_URL` : votre page d'assistance, liée depuis le pied des pages de connexion.
- `DOCUMENTATION_PUBLIC_URL` (`https://relaticle.com`) : la cible des liens d'aide de Rela et du panneau. Indiquez votre propre miroir si vous en hébergez un.

### E-mail et agenda

Ces variables demandent l'[override](#transmettre-les-réglages-aux-conteneurs). La synchronisation des e-mails et de l'agenda reste désactivée tant que vous ne définissez pas `RELATICLE_FEATURE_EMAIL_INTEGRATION=true`.

Les boîtes mail Google ont besoin de leur propre client OAuth, distinct de celui de la connexion, avec la Gmail API et la Google Calendar API activées. Ajoutez les portées `gmail.readonly`, `gmail.send` et `calendar.events` à son écran de consentement. Tant que cet écran est en mode test, seuls ses utilisateurs de test peuvent se connecter.

- `GMAIL_CLIENT_ID`, `GMAIL_CLIENT_SECRET` : ce client.
- `GMAIL_REDIRECT_URI` : enregistrez `/email-accounts/callback/gmail` sur votre hôte dans Google Cloud.

Les boîtes mail Outlook et Microsoft 365 ont besoin d'un enregistrement d'application dans Microsoft Entra ID avec les permissions Graph déléguées `Mail.Read`, `Mail.Send`, `Calendars.ReadWrite`, `User.Read` et `offline_access`. Le bouton **Connecter une boîte mail Microsoft** n'apparaît que si `AZURE_CLIENT_ID` est défini.

- `AZURE_CLIENT_ID`, `AZURE_CLIENT_SECRET` : cet enregistrement d'application.
- `AZURE_REDIRECT_URI` : enregistrez `/email-accounts/callback/azure` sur votre hôte comme URI de redirection Web.
- `AZURE_TENANT_ID` (`common`) : l'ID de votre locataire n'accepte que les comptes d'une seule organisation.
- `EMAIL_SYNC_INITIAL_DAYS` (non défini) : limite le premier import d'une boîte mail aux N derniers jours. Non défini importe toute la boîte.

{#ai-assistant}
### Assistant IA

Transmises par `compose.yml`. Rela ne propose un modèle que si son fournisseur est configuré, et sans aucun il ne peut pas répondre.

- `ANTHROPIC_API_KEY` : ajoute les modèles Claude au sélecteur de modèles de Rela.
- `OPENAI_API_KEY` : ajoute les modèles GPT.
- `OLLAMA_BASE_URL`, `OLLAMA_MODEL`, `SELF_HOSTED_AI_URL`, `SELF_HOSTED_AI_KEY`, `SELF_HOSTED_AI_MODELS` : un modèle sur votre propre matériel, comme le décrit [Exécuter Rela sur un modèle local avec Ollama](/fr/developers/self-hosting/run-local-ai-with-ollama).
- `CHAT_RATE_LIMIT_PER_MINUTE` (`60`) : les messages qu'un espace de travail peut envoyer à Rela par minute. `0` retire la limite.

Une installation auto-hébergée ne consomme aucun crédit d'IA, et vous payez directement votre fournisseur. `CHAT_RATE_LIMIT_PER_MINUTE` est la seule limite sur les messages envoyés à Rela. Les séquences écrivent leurs [textes IA](/fr/help/sequences/create-a-sequence#laisser-lia-écrire-une-partie-de-le-mail) avec le premier fournisseur configuré : `ANTHROPIC_API_KEY`, puis `GEMINI_API_KEY`, puis `OLLAMA_MODEL`, puis `OPENAI_API_KEY`. Le fournisseur suivant écrit le texte quand l'un d'eux est en panne, surchargé ou à court de crédit. `SELF_HOSTED_AI_URL` seule ne leur suffit pas.

### Feature flags

Ces variables demandent l'[override](#transmettre-les-réglages-aux-conteneurs). Elles activent ou désactivent des fonctions sans modifier le code.

- `RELATICLE_FEATURE_ONBOARD_SEED` (`true`) : ajoute des entreprises, personnes et tâches d'exemple à chaque nouvel espace de travail. `false` démarre vide.
- `RELATICLE_FEATURE_SOCIAL_AUTH` (`true`) : la connexion avec Google et Microsoft. `false` ne garde que l'e-mail, le mot de passe et la clé d'accès.
- `RELATICLE_FEATURE_DOCUMENTATION` (`true`) : sert la spécification OpenAPI sur `/openapi.json` et `/openapi.yaml`, et le lien vers le guide MCP sur la page des jetons d'accès. Pour servir la spécification, lancez `php artisan scribe:generate` dans le conteneur `app`. La spécification reste dans le volume `storage`, donc relancez la commande après une mise à jour pour qu'elle corresponde à la nouvelle API.
- `RELATICLE_FEATURE_EMAIL_INTEGRATION` (`false`) : la synchronisation des e-mails et de l'agenda, l'éditeur d'e-mails et les pages d'aide E-mail et agenda. Elle demande le client Google ci-dessus, et l'application Entra pour les comptes Microsoft.
- `RELATICLE_FEATURE_SIGNUP_CHALLENGE` (`false`) : demande aux nouvelles inscriptions de passer un contrôle Cloudflare Turnstile, qui demande `TURNSTILE_SITE_KEY` et `TURNSTILE_SECRET_KEY`. Il refuse aussi les inscriptions depuis les relais de sortie Tor, selon une liste qu'il rafraîchit toutes les heures. L'inscription par e-mail accepte alors 3 comptes par jour et par adresse IP, et 5 par heure pour toute l'installation. Changez ces plafonds avec `RELATICLE_SIGNUP_MAX_PER_IP_PER_DAY` et `RELATICLE_SIGNUP_MAX_PER_HOUR`, ou mettez-en un à `0` pour le désactiver. Relaticle conserve l'adresse IP et le navigateur de chaque inscription pendant 90 jours pour les administrateurs système.

Laissez `RELATICLE_FEATURE_BILLING` non défini. Une installation auto-hébergée n'a pas de paiement, donc aucun espace de travail ne peut s'abonner. Avec l'option active, l'envoi d'e-mails et la synchronisation des boîtes mail et de l'agenda s'arrêtent dans chaque espace de travail créé après la migration de facturation de juillet 2026 de votre installation. Sur une nouvelle installation, cela concerne chaque espace de travail. Les e-mails en file d'attente échouent à leur échéance, et désactiver l'option ne les renvoie pas. `RELATICLE_FEATURE_BLOG` n'a aucun effet ici : le blog, le site marketing et ces pages de documentation ne sont pas dans l'image Docker.

## Architecture

La pile exécute six conteneurs. Les quatre premiers utilisent `ghcr.io/relaticle/relaticle:latest`.

| Conteneur | Rôle |
|---|---|
| `app` | Serveur web, sur le port 8080 en interne. Applique les migrations en attente et reconstruit ses caches à chaque démarrage |
| `horizon` | Exécute les tâches en arrière-plan, dont les réponses de Rela |
| `scheduler` | Exécute les tâches récurrentes |
| `reverb` | Diffuse les réponses de Rela au navigateur |
| `postgres` | PostgreSQL 17 |
| `redis` | Cache, sessions et files d'attente, enregistrés sur disque |

| Volume | Contient |
|---|---|
| `postgres` | La base de données. Sauvegardez-le |
| `storage` | Les fichiers téléversés. Sauvegardez-le |
| `redis` | Les données Redis |

Seul `app` publie un port, `APP_PORT` sur l'hôte. Les conteneurs communiquent par le réseau interne de Docker, et le navigateur atteint le websocket via `app` sous `/reverb`.

## Créer les comptes administrateur

Le démarrage rapide crée un utilisateur du panneau CRM sur `{APP_URL}/app`. Avec `APP_PANEL_DOMAIN` défini, le panneau est sur cet hôte.

Le panneau `sysadmin` sur `{APP_URL}/sysadmin` gère tous les espaces de travail et utilisateurs de votre installation. Créez son premier compte en choisissant `sysadmin` à la question de `make:filament-user`, ou avec :

```bash
docker compose exec app php artisan sysadmin:create
```

Il s'ouvre sur le tableau de bord **Instance**, qui compte les utilisateurs, espaces de travail, entreprises, personnes et opportunités de votre installation.

{#reverse-proxy-and-ssl}
## Proxy inverse et SSL

Le conteneur `app` sert du HTTP. Un proxy inverse placé devant gère le HTTPS et transmet le trafic à `APP_PORT`.

Les clés d'accès exigent le HTTPS, et une clé d'accès est liée à l'hôte où elle a été enregistrée : `APP_PANEL_DOMAIN` s'il est défini, sinon l'hôte de `APP_URL`. Gardez ce nom d'hôte stable.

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

Les en-têtes `Upgrade` et `Connection` transportent le websocket du chat. Un proxy qui les supprime sert quand même l'application, et les réponses arrivent alors quelques secondes plus tard.

### Caddy

```
crm.example.com {
    reverse_proxy 127.0.0.1:80
}
```

Caddy obtient les certificats auprès de Let's Encrypt et relaie les websockets sans configuration supplémentaire.

### Traefik

Ajoutez ces labels au service `app` dans `compose.override.yml`, pour qu'un `compose.yml` plus récent les conserve :

```yaml
labels:
  - "traefik.enable=true"
  - "traefik.http.routers.relaticle.rule=Host(`crm.example.com`)"
  - "traefik.http.routers.relaticle.entrypoints=websecure"
  - "traefik.http.routers.relaticle.tls.certresolver=letsencrypt"
  - "traefik.http.services.relaticle.loadbalancer.server.port=8080"
```

### Ce que l'application attend d'un proxy

- Définissez `APP_URL` avec votre adresse HTTPS publique.
- Transmettez le vrai en-tête `Host`. L'application répond `400` à un hôte qui n'est ni celui de `APP_URL`, ni le même précédé de `www.`, ni un `*_DOMAIN`, ni une entrée de `TRUSTED_HOSTS`.
- Ne laissez jamais passer le `X-Forwarded-Host` d'un client. L'application l'ignore, comme `X-Forwarded-Prefix`.
- Une sonde qui appelle le conteneur par IP ou par un nom interne a besoin de ce nom dans `TRUSTED_HOSTS`, ou doit envoyer votre domaine comme `Host`.
- Ne publiez jamais le port de l'application directement sur un réseau non fiable.

## Déployer sur une plateforme d'hébergement

### Dokploy

::::steps
1. Dans le tableau de bord de [Dokploy](https://dokploy.com/), cliquez sur **Create Project** et nommez-le.
2. Dans le projet, cliquez sur **Create Service**, choisissez **Compose**, réglez la source sur **Raw**, collez le [compose.yml](https://raw.githubusercontent.com/Relaticle/relaticle/main/compose.yml) et cliquez sur **Create**.
3. Dans l'onglet **Environment** du service, ajoutez les variables. `APP_PORT=8080` tient la pile à l'écart du port 80 de Dokploy :

   ```bash
   APP_KEY=base64:your-generated-key-here
   DB_PASSWORD=your-secure-database-password
   APP_URL=https://crm.yourdomain.com
   APP_PORT=8080
   ```

4. Cliquez sur **Deploy** et attendez que les contrôles de santé passent.
5. Dans l'onglet **Domains** du service `app`, ajoutez votre domaine, réglez le port du conteneur sur `8080` et activez le HTTPS.
6. Ouvrez le terminal Dokploy du conteneur `app` et lancez `php artisan make:filament-user`.
::::

### Selfhost.dev

[Selfhost.dev](https://selfhost.dev/) déploie Relaticle depuis un modèle en un clic sur un serveur géré. Il génère `APP_KEY`, le mot de passe de la base et `APP_URL`, et crée votre compte administrateur : vous ne lancez aucune commande.

::::steps
1. Inscrivez-vous sur [console.selfhost.dev](https://console.selfhost.dev/).
2. Ouvrez la [page de déploiement de Relaticle](https://console.selfhost.dev/deploy/relaticle?src=relaticle_docs), ou cherchez **Relaticle** dans **Templates** sous **Projects**.
3. Vérifiez le serveur (type, région et taille) et l'e-mail de connexion. La région ne peut plus changer après le déploiement.
4. Cliquez sur **Deploy**. Votre compte administrateur est créé une fois les migrations terminées.
5. Facultatif : pour utiliser votre propre domaine, ouvrez le service et allez dans **Settings** → **Domain**. Saisissez-le sous **Your domain** et cliquez sur **Add domain**. Ajoutez à votre DNS l'enregistrement A affiché, puis cliquez sur **Check now**.
6. Cliquez sur **Open Relaticle** et connectez-vous avec l'e-mail et le mot de passe de la section **Credentials** du service.
::::

### Railway

[Railway](https://railway.com/) exécute Relaticle, PostgreSQL et Redis depuis le [modèle que nous maintenons](https://railway.com/deploy/relaticle-2). Il génère `APP_KEY` et les mots de passe, définit `APP_URL` et crée votre premier utilisateur : vous ne lancez aucune commande. Il faut l'offre Hobby ou une offre supérieure.

::::steps
1. Ouvrez le [modèle Relaticle](https://railway.com/deploy/relaticle-2) et cliquez sur **Deploy Now**.
2. Dans le service **Relaticle**, saisissez votre adresse e-mail dans `FIRST_USER_EMAIL` et cliquez sur **Save Config**. Cliquez ensuite sur **Deploy**.
3. Une fois le service démarré, copiez `FIRST_USER_PASSWORD` depuis son onglet **Variables**.
4. Ouvrez l'adresse publique du service et connectez-vous. Changez ensuite le mot de passe dans l'onglet **Sécurité** de vos paramètres.
5. Copiez `APP_KEY` depuis l'onglet **Variables** et gardez-la hors de Railway. Sans elle, les données chiffrées d'une sauvegarde sont illisibles.
6. Dans l'onglet **Backups** des services **Postgres** et **Relaticle**, activez une planification des sauvegardes.
::::

Railway bloque le SMTP sur l'offre Hobby. Pour envoyer des e-mails, définissez `MAIL_MAILER=postmark`, `POSTMARK_TOKEN` et `MAIL_FROM_ADDRESS` dans le service **Relaticle**. La page du modèle explique aussi les domaines personnalisés et les mises à jour.

### Coolify

::::steps
1. Dans le tableau de bord de [Coolify](https://coolify.io/), cliquez sur **New Project**, puis sur **Add Resource**, choisissez **Docker Compose** et **Empty**, et collez le [compose.yml](https://raw.githubusercontent.com/Relaticle/relaticle/main/compose.yml).
2. Dans **Environment Variables**, ajoutez `APP_KEY`, `DB_PASSWORD` et `APP_URL`.
3. Dans les **Settings** du service de l'application, définissez votre domaine. Coolify fournit le certificat.
4. Cliquez sur **Deploy**.
5. Dans le **Terminal** de Coolify pour le conteneur `app`, lancez `php artisan make:filament-user`.
::::

### Simafri

[Simafri](https://www.simafri.com/) exécute Relaticle avec la configuration Docker Compose de ce guide sur un VPS géré, où Simafri maintient le serveur à jour et sauvegardé. Son [guide pas à pas](https://www.simafri.com/en/guides/self-host-relaticle/) fixe l'image sur une version et couvre les sauvegardes et les restaurations.

::::steps
1. Commandez un VPS avec au moins 6 Go de mémoire et pointez votre domaine vers lui.
2. Téléchargez `compose.yml` et créez `.env` avec `APP_KEY`, `DB_PASSWORD`, `APP_URL` et `APP_PORT=127.0.0.1:8081`, pour que seul Caddy atteigne l'application.
3. Fixez `ghcr.io/relaticle/relaticle` sur une version dans `compose.override.yml`, puis lancez `docker compose up -d`.
4. Créez votre utilisateur avec `docker compose exec app php artisan make:filament-user --panel=app` et l'administrateur système avec `docker compose exec app php artisan sysadmin:create`.
5. Ajoutez votre domaine à Caddy avec `reverse_proxy 127.0.0.1:8081`, rechargez-le et connectez-vous sur `{APP_URL}/app`.
::::

### Laravel Cloud

Laravel Cloud exécute Relaticle sans Docker. Chaque réplique web et worker a son propre disque éphémère, donc chaque fichier que Relaticle conserve va dans le stockage objet.

::::steps
1. Créez une application à partir de votre fork du dépôt, et rattachez ces ressources à son environnement :

   | Ressource | Réglage |
   |---|---|
   | Base de données | Laravel Serverless Postgres |
   | Cache | Laravel Valkey, politique d'éviction **No eviction** |
   | WebSockets | Laravel Reverb |
   | Bucket | **Public**, nom de disque `public` |
   | Bucket | **Private**, nom de disque `s3` |

2. Laissez **default disk** décoché sur les deux buckets, et réglez l'origine autorisée de chaque bucket sur l'URL de votre application. Les navigateurs téléversent directement dans le bucket privé.
3. Ajoutez ces variables d'environnement. Cloud injecte les identifiants de la base, du cache, de Reverb et des buckets :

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

   Relaticle ne conserve que le chemin des pièces jointes. Docker utilise `local` par défaut. Avant de modifier `EMAIL_ATTACHMENTS_DISK`, suspendez les écritures et les workers. Copiez `email-attachments/` et `email-inline-attachments/` sur le nouveau disque privé et vérifiez les fichiers aux mêmes chemins. Redémarrez l'application et les workers avec le même réglage. Sinon, les téléchargements peuvent échouer et les e-mails en attente partir sans pièces jointes.

4. Définissez la commande de build. Cloud n'installe pas pnpm, donc le build installe la version que fixe `package.json` :

   ```bash
   composer install --no-dev --optimize-autoloader
   npm install -g "$(node -p 'require("./package.json").packageManager')"
   pnpm install --frozen-lockfile --ignore-scripts
   pnpm run build
   php artisan scribe:generate
   php artisan optimize
   php artisan filament:optimize
   ```

5. Définissez la commande de déploiement : `php artisan migrate --force`.
6. Activez le Scheduler sur le cluster App. Ajoutez un cluster de workers (offre Growth ou supérieure), gardez-le éveillé et donnez-lui un processus en arrière-plan : `php artisan horizon`.
7. Dans l'onglet Commands de l'environnement, créez votre utilisateur avec chaque valeur en option, car cet onglet ne peut pas répondre aux questions :

   ```bash
   php artisan make:filament-user --name="Your Name" --email=you@example.com --password=your-secure-password
   ```
::::

Générez une fois les clés Passport avec `php artisan passport:keys --force` sur votre machine, et collez le contenu de `storage/oauth-private.key` et `storage/oauth-public.key`. `FILAMENT_FILESYSTEM_DISK` doit valoir `s3`, sinon un export écrit sur une réplique ne peut pas être téléchargé depuis une autre. Ne le pointez jamais vers le bucket public, car les exports contiennent des données clients. Gardez **No eviction** : les tâches en file d'attente vivent dans Valkey à côté du cache, et une politique d'éviction peut en perdre une.

Laissez `RELATICLE_CLOUD` hors de l'environnement. Il charge `packages/Cloud`, le code propre à relaticle.com. Cloud redémarre Horizon à chaque déploiement, et `HORIZON_DEFAULT_MIN`, `HORIZON_DEFAULT_MAX`, `HORIZON_IMPORTS_MIN` et `HORIZON_IMPORTS_MAX` règlent le nombre de workers.

## Mettre à jour

::::steps
1. Avant de mettre à niveau, sauvegardez la base de données et le volume de stockage, comme le montre [Sauvegarder et restaurer](#sauvegarder-et-restaurer).
2. Lisez les [notes de version](https://github.com/Relaticle/relaticle/releases) pour repérer les changements incompatibles.
3. Téléchargez les nouvelles images et redémarrez :

   ```bash
   docker compose pull && docker compose up -d
   ```
::::

Le conteneur `app` applique les migrations en attente et reconstruit ses caches avant de servir le trafic : vous ne lancez aucune autre commande.

Les applications IA connectées gardent leur accès, car les clés qui le signent restent dans le volume de stockage. La version 3.22.0 et les précédentes les conservaient dans le conteneur. Avant de mettre à jour depuis l'une de ces versions, copiez les clés dans le volume. Sinon, chaque application connectée est refusée jusqu'à ce qu'elle renouvelle son accès :

```bash
docker compose exec app sh -c 'mkdir -p -m 700 storage/app/passport && cp -p storage/oauth-*.key storage/app/passport/'
```

Demandez aux membres d'enregistrer leur travail avant la mise à jour. Une page restée ouverte pendant celle-ci demande à être rechargée et n'enregistre rien d'ici là. Pour garder un texte non enregistré, choisissez **Annuler**, copiez le texte, puis rechargez la page. Une installation lancée depuis le code source, comme un [déploiement manuel](#déploiement-manuel), n'a pas de version définie, donc ses pages le demandent rarement. Dans ce cas, demandez aux membres de recharger chaque page ouverte. Un formulaire ouvert avant la mise à jour peut vider des valeurs d'attributs personnalisés lorsqu'il est enregistré.

Un `compose.yml` téléchargé avant octobre 2026 n'a pas de conteneur `reverb`, et ses réponses de chat apparaissent quelques secondes après leur enregistrement. Téléchargez à nouveau le fichier pour obtenir la diffusion en direct, puis lancez `docker compose up -d`. Reportez d'abord vos modifications de l'ancien fichier dans `compose.override.yml`. Le fichier récent transmet aussi les variables des fournisseurs d'IA. Ses conteneurs partagent un cache Redis, ce qui permet au bouton Arrêter du chat d'atteindre le worker.

### Adapter les scripts API antérieurs à 3.17.1

La version 3.17.1 a renommé `custom_fields` en `custom_attributes` dans l'API REST. Les jetons existants continuent de fonctionner. Modifiez ces parties d'un script lorsque vous dépassez cette version :

| Ancien nom | Nouveau nom | Ce que fait l'ancien nom désormais |
|---|---|---|
| `custom_fields` dans une création ou une mise à jour | `custom_attributes` | Renvoie `422` et n'enregistre rien |
| `custom_fields` dans un filtre | `custom_attributes` | Renvoie `422` |
| `custom_fields` dans une réponse | `custom_attributes` | La clé n'existe plus |
| `/api/v1/custom-fields` | `/api/v1/custom-attributes` | Renvoie `404` |

### Donner un espace de travail à chaque jeton d'accès

Les versions postérieures à 3.23.0 répondent `403` à un jeton d'accès sans espace de travail. Un jeton créé sur la page **Jetons d'accès** depuis la version 3.1.0 en a toujours un. Un jeton plus ancien, ou créé dans du code, peut ne pas en avoir.

La mise à jour donne à ce jeton l'espace de travail de son propriétaire lorsque celui-ci n'en a qu'un. Un propriétaire de plusieurs espaces de travail crée un nouveau jeton pour chacun, comme l'explique [Créer un jeton](/fr/developers/rest-api/authentication#créer-un-jeton). **Gérer les jetons d'accès** affiche un tiret dans la colonne **Espace de travail** d'un jeton qui n'en a pas.

L'en-tête `X-Workspace-Id` ne choisit plus d'espace de travail. Un script qui l'envoyait a besoin d'un jeton par espace de travail.

## Vérification des mises à jour

Une fois par jour, le conteneur `scheduler` envoie à relaticle.com un identifiant aléatoire créé pour cette installation et la version qu'elle exécute. Rien d'autre ne quitte le serveur : aucun enregistrement, aucune donnée de membre ou d'espace de travail, aucun nom d'hôte. La vérification des mises à jour n'enregistre aucune adresse IP.

La réponse indique la dernière version et la plus ancienne version sans faille connue. Quand votre installation n'est pas à jour, le tableau de bord **Instance** du panneau d'administration système affiche un avis avec un lien vers les [étapes de mise à jour](#mettre-à-jour). L'avis passe au rouge quand la version installée a une faille connue.

Pour désactiver la vérification, définissez `RELATICLE_UPDATE_CHECK=false` dans `.env`. Un `compose.yml` téléchargé avant décembre 2026 ne transmet pas cette variable au conteneur `scheduler`. Ajoutez `RELATICLE_UPDATE_CHECK: "false"` dans l'`environment` de ce service dans `compose.override.yml`, ou téléchargez à nouveau le fichier comme le montre le [Démarrage rapide](#démarrage-rapide).

Seules les images construites à partir d'une version publiée envoient la vérification. Une installation manuelle n'a pas de version définie et n'en envoie donc jamais.

## Sauvegarder et restaurer

Sauvegardez la base de données :

```bash
docker compose exec -T postgres pg_dump -U relaticle relaticle > backup-$(date +%Y%m%d).sql
```

Pour restaurer sur une installation existante, arrêtez les services de l'application, recréez la base, importez le dump avec `ON_ERROR_STOP=1`, puis redémarrez les services :

```bash
docker compose stop app horizon scheduler reverb
docker compose exec -T postgres psql -U relaticle -d postgres -c "DROP DATABASE IF EXISTS relaticle WITH (FORCE);"
docker compose exec -T postgres psql -U relaticle -d postgres -c "CREATE DATABASE relaticle OWNER relaticle;"
docker compose exec -T postgres psql -v ON_ERROR_STOP=1 -U relaticle -d relaticle < backup-20260320.sql
docker compose up -d
docker compose exec -T app php artisan cache:clear
```

Injecter un dump directement dans une base déjà migrée échoue sur les tables et clés existantes alors que `psql` renvoie quand même `0`. Recréer la base garantit une restauration propre, et `ON_ERROR_STOP=1` s'arrête à la première erreur SQL.

La dernière commande vide le cache Redis, que l'import de la base laisse tel quel. Sans elle, des pages peuvent renvoyer `500` après la restauration d'une sauvegarde d'une version antérieure.

Pour revenir à une version antérieure, indiquez le tag de son image, puis suivez ces étapes avec la sauvegarde faite avant la mise à jour. Le tag seul ne suffit pas : l'ancienne version ne peut pas lire la base mise à jour.

Sauvegardez les fichiers téléversés du volume de stockage :

```bash
docker compose cp app:/var/www/html/storage/app/. ./storage-backup
```

Pour les restaurer, démarrez les conteneurs, recopiez les fichiers et attribuez-les à `www-data`, l'utilisateur qui exécute l'application :

```bash
docker compose cp ./storage-backup/. app:/var/www/html/storage/app
docker compose exec -u root app chown -R www-data:www-data /var/www/html/storage/app
```

Gardez le `/.` dans les deux commandes de copie. Sans lui, les fichiers peuvent se retrouver dans un dossier imbriqué que l'application ne lit pas. Sans le `chown`, des images peuvent renvoyer `404` et des téléversements échouer, même si la copie indique un succès. Si vous avez redémarré l'application avant le `chown`, lancez aussi `docker compose up -d --force-recreate app`.

La restauration remplace les fichiers de même nom. Elle ne supprime pas les fichiers ajoutés après la sauvegarde.

Gardez une copie de `.env` en lieu sûr, hors du serveur. Les sauvegardes de la base et des fichiers ne le contiennent pas. Lors du passage à un nouveau serveur, utilisez la même `APP_KEY`. Sans elle, les données chiffrées de la sauvegarde, comme les jetons d'accès des boîtes mail connectées, sont illisibles.

La sauvegarde des fichiers contient la clé privée qui signe l'accès des applications IA connectées. Conservez-la avec autant de précautions que `.env`.

Sauvegardez la base chaque nuit à 03:00 avec une entrée cron :

```bash
0 3 * * * cd /path/to/relaticle && f=/backups/relaticle-$(date +\%Y\%m\%d).sql && docker compose exec -T postgres pg_dump -U relaticle relaticle > $f && gzip -f $f
```

## Déploiement manuel

Sans Docker, vous installez et mettez à jour chaque élément vous-même.

### Prérequis

- PHP 8.5 avec les extensions `pdo_pgsql`, `gd`, `bcmath`, `mbstring`, `xml` et `redis`
- PostgreSQL 17 et Redis 7
- Node.js 22.22 ou plus récent, et Composer 2
- Nginx ou Apache, et Supervisor pour les workers

### Installation

::::steps
1. Clonez le dépôt et installez les dépendances PHP :

   ```bash
   git clone https://github.com/Relaticle/relaticle.git /var/www/relaticle
   cd /var/www/relaticle
   composer install --no-dev --optimize-autoloader
   ```

2. Créez le fichier d'environnement et une clé :

   ```bash
   cp .env.example .env
   php artisan key:generate
   ```

3. Modifiez `.env` : votre base de données, l'e-mail et `APP_URL`, plus `APP_ENV=production` et `APP_DEBUG=false`. Le fichier d'exemple fournit `local` et `true`. Laissez `RELATICLE_CLOUD` non défini, pour que le code propre à relaticle.com dans `packages/Cloud` reste hors de l'application et du build.
4. Compilez le frontend :

   ```bash
   pnpm install --frozen-lockfile && pnpm run build
   ```

5. Préparez la base de données et le lien de stockage :

   ```bash
   php artisan migrate --force
   php artisan storage:link
   ```

6. Réglez les permissions :

   ```bash
   chown -R www-data:www-data storage bootstrap/cache
   chmod -R 775 storage bootstrap/cache
   ```

7. Créez votre utilisateur avec `php artisan make:filament-user`.
::::

### Mettre à jour une installation manuelle

Une installation manuelle n'a pas de conteneur qui applique les migrations pour vous, donc la mise à jour les lance à la main :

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

`php artisan optimize` reconstruit les caches de configuration et de routes. Si vous mettez les composants en cache avec `php artisan filament:optimize`, relancez-le après `php artisan up`. Si PHP-FPM tourne avec `opcache.validate_timestamps=0`, rechargez-le aussi. Supervisor redémarre Horizon après `horizon:terminate`.

### Configuration Nginx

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

Le bloc `/reverb/app/` transporte le websocket du chat. Dans `.env`, définissez `BROADCAST_CONNECTION=reverb`, `BROADCAST_REVERB_HOST=127.0.0.1` et `BROADCAST_REVERB_PORT=8080`, et laissez `REVERB_HOST` vide.

### Supervisor pour Horizon et Reverb

Créez `/etc/supervisor/conf.d/relaticle-horizon.conf` :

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

Créez `/etc/supervisor/conf.d/relaticle-reverb.conf` :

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

Chargez ensuite les deux :

```bash
sudo supervisorctl reread
sudo supervisorctl update
```

### Cron du scheduler

Ajoutez à la crontab de `www-data` :

```bash
* * * * * cd /var/www/relaticle && php artisan schedule:run >> /dev/null 2>&1
```

## Dépannage

### « APP_KEY is required » au démarrage

`docker compose up -d` s'arrête avec `required variable APP_KEY is missing a value: APP_KEY is required`. Ajoutez une clé à `.env` et redémarrez :

```bash
echo "APP_KEY=base64:$(openssl rand -base64 32)" >> .env
docker compose up -d
```

### Un réglage du .env n'a aucun effet

`compose.yml` ne transmet que les variables qu'il nomme. Ajoutez l'[override](#transmettre-les-réglages-aux-conteneurs), puis lancez `docker compose up -d`, qui recrée les conteneurs avec les nouvelles valeurs. Voyez ce que reçoit un conteneur avec `docker compose config`.

### Les conteneurs redémarrent en boucle

Lisez les dernières lignes du journal avec `docker compose logs app --tail 50`. Vérifiez si une configuration personnalisée démarre l'application avant que PostgreSQL soit prêt, et si le serveur a manqué de mémoire.

### Erreurs 500 après le déploiement

1. Lisez l'erreur avec `docker compose logs app --tail 100`.
2. Vérifiez que `APP_URL` correspond à votre adresse, schéma compris.
3. Pour la page d'erreur complète, définissez `APP_DEBUG=true`, lancez `docker compose up -d`, reproduisez l'erreur, puis remettez la valeur.

### Les e-mails ne partent pas

1. Vérifiez que `MAIL_MAILER` vaut `smtp` ou un autre vrai mailer, pas `log`, et que l'override le transmet à `horizon`.
2. Envoyez un e-mail de test depuis le conteneur :

   ```bash
   docker compose exec app php artisan tinker --execute "Mail::raw('Test', fn(\$m) => \$m->to('you@example.com')->subject('Test'))"
   ```

3. Lisez les lignes liées aux e-mails avec `docker compose logs app horizon | grep -i mail`.

### Le chat reste sur « Thinking... »

Depuis octobre 2026, une réponse apparaît quelques secondes après son enregistrement, même sans websocket. Si le chat attend toujours, rien n'a produit la réponse :

1. Vérifiez que la tâche a tourné : `docker compose logs horizon --tail 50` affiche `ProcessChatMessage` en `DONE`.
2. Testez le modèle : `docker compose exec horizon php artisan chat:models --probe=<id>`. Relaticle mémorise un test réussi, donc vérifiez aussi que le serveur du modèle répond toujours.
3. Vérifiez que tous les conteneurs partagent le cache : `docker compose exec horizon php artisan config:show cache.default` affiche `redis`.

Pour voir si les réponses sont diffusées en direct, ouvrez l'onglet Réseau du navigateur, filtrez sur WS et cherchez une requête `/reverb/app/...` au statut 101. Sans elle, le conteneur `reverb` manque ou votre proxy supprime l'en-tête `Upgrade`.

### La page d'accueil affiche le site marketing de Relaticle

Sur une installation manuelle, `RELATICLE_CLOUD` est défini dans `.env` ou dans l'environnement du serveur. Retirez-le, lancez `php artisan config:clear` (et `php artisan optimize` si vous mettez la configuration en cache), puis recompilez le frontend avec `pnpm run build`.

### Horizon ne traite pas les tâches

1. Vérifiez l'état : `docker compose exec app php artisan horizon:status`.
2. Vérifiez que le conteneur tourne : `docker compose ps`.
3. Lisez son journal : `docker compose logs horizon --tail 50`.
4. Redémarrez-le : `docker compose restart horizon`.

### Erreurs de permissions sur le stockage

```bash
docker compose exec -u root app chown -R www-data:www-data /var/www/html/storage
docker compose exec -u root app chmod -R u+rwX /var/www/html/storage
```

Une version antérieure de ce guide utilisait `chmod -R 775`. Cette commande ouvre aussi les fichiers de clés qui signent l'accès des applications IA connectées, et leurs requêtes échouent alors. Si vous l'avez lancée, refermez-les :

```bash
docker compose exec app chmod 600 storage/oauth-private.key storage/oauth-public.key
```

### Connexion à la base de données refusée

1. Vérifiez que PostgreSQL tourne : `docker compose ps postgres`.
2. Lisez son journal : `docker compose logs postgres --tail 20`.
3. Les deux conteneurs lisent `DB_PASSWORD` dans le même `.env`. PostgreSQL garde le mot de passe avec lequel son volume a été créé, donc remettez cette valeur dans `DB_PASSWORD`.

## Limites et ce qui n'est pas possible

| Limite | Détail |
|---|---|
| Crédits d'IA | Aucun. Vous payez directement votre fournisseur d'IA |
| Messages à Rela | `CHAT_RATE_LIMIT_PER_MINUTE` par espace de travail, 60 par minute par défaut. `0` la retire |
| Temps de réponse de Rela | Une réponse s'arrête après {{ fact:chat.reply_timeout }} secondes |
| API REST | {{ fact:api.workspace_limit }} requêtes par minute par espace de travail, {{ fact:api.read_limit }} lectures et {{ fact:api.write_limit }} écritures par jeton, identiques pour chaque espace de travail |
| MCP server | {{ fact:mcp.limits }} requêtes d'outils par minute et par utilisateur |
| Mises à jour | Télécharger les nouvelles images et redémarrer applique les migrations et reconstruit les caches, rien de plus |
| Réglages dans `.env` | Seules les variables que nomme `compose.yml` atteignent les conteneurs, tant que vous n'ajoutez pas l'override |
| HTTPS | La pile sert du HTTP non chiffré. Votre proxy termine le HTTPS |
| Facturation, blog, site marketing et cette documentation | Absents de l'image Docker |
| Spécification OpenAPI | Servie seulement après `php artisan scribe:generate` |
