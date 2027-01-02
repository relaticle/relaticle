---
title: Autoalojar Relaticle con Docker Compose
description: Ejecute Relaticle en su propio servidor con Docker Compose y un archivo .env. La guía también cubre actualizaciones, respaldos, proxies y plataformas.
order: 1
updated: "2026-12-25"
related: [docs/self-hosting/run-local-ai-with-ollama, docs/rest-api/overview, docs/mcp/overview]
source: e3cbb89b7720
---

Ponga `APP_KEY`, `DB_PASSWORD` y `APP_URL` en un archivo `.env` junto al `compose.yml` de Relaticle y ejecute `docker compose up -d` para iniciar sus seis contenedores. Luego cree su primer usuario con `make:filament-user` en el contenedor `app` e inicie sesión en `{APP_URL}/app`.

El autoalojamiento de Relaticle es gratis y no consume créditos de IA. Usted se encarga de las actualizaciones y los respaldos. Rela, el asistente de IA integrado, responde con su propia clave de proveedor o con un [modelo local](/es/developers/self-hosting/run-local-ai-with-ollama).

## Inicio rápido

::::steps
1. Descargue el archivo de Compose en un directorio vacío:

   ```bash
   curl -o compose.yml https://raw.githubusercontent.com/Relaticle/relaticle/main/compose.yml
   ```

2. Cree junto a él un archivo `.env` con una clave nueva, una contraseña de base de datos y su dirección:

   ```bash
   cat > .env <<EOF
   APP_KEY=base64:$(openssl rand -base64 32)
   DB_PASSWORD=$(openssl rand -hex 24)
   APP_URL=https://crm.example.com
   EOF
   ```

3. Inicie los contenedores:

   ```bash
   docker compose up -d
   ```

   Sin `APP_KEY` o `DB_PASSWORD`, Compose no arranca y muestra `required variable APP_KEY is missing a value`.

4. Cree su usuario. Elija el panel `app` cuando se le pregunte y luego escriba un nombre, un correo electrónico y una contraseña:

   ```bash
   docker compose exec app php artisan make:filament-user
   ```

5. Abra `{APP_URL}/app` e inicie sesión.
::::

El stack sirve HTTP sin cifrar en el puerto 80. Para HTTPS, ponga un [proxy inverso](#proxy-inverso-y-ssl) delante.

## Requisitos

- Docker Engine 20.10 o posterior. `compose.yml` usa su dirección `host-gateway`.
- Docker Compose v2, ejecutado como `docker compose`.
- Un dominio y un proxy inverso para HTTPS.

## Pasar la configuración a los contenedores

`compose.yml` entrega a los contenedores una lista fija de variables. Una configuración que no nombra, como el inicio de sesión con Google, la sincronización de correo o un feature flag, no tiene efecto solo desde `.env`. Para pasar el archivo completo, cree `compose.override.yml` junto a `compose.yml`:

```yaml
services:
  app:
    env_file: .env
  horizon:
    env_file: .env
  scheduler:
    env_file: .env
```

Docker Compose lee el override por sí solo, y un `compose.yml` más nuevo lo deja intacto. Los valores que `compose.yml` define por sí mismo, como `DB_HOST`, siguen teniendo prioridad. Ejecute `docker compose config` para ver qué recibe cada contenedor y luego `docker compose up -d` para aplicarlo.

El override también da al contenedor `horizon` su configuración de correo. `compose.yml` la pasa solo a `app`, pero `horizon` envía los correos que ponen en cola los trabajos en segundo plano.

## Variables de entorno

Cada sección indica si `compose.yml` ya pasa sus variables. Los valores predeterminados van entre paréntesis.

### Obligatorias

Compose no arranca sin estas dos.

- `APP_KEY`: la clave de cifrado. Genérela con `openssl rand -base64 32` y anteponga `base64:`.
- `DB_PASSWORD`: la contraseña de PostgreSQL. Use un valor aleatorio largo.

### Aplicación

Las pasa `compose.yml`, salvo `PASSKEYS_USER_HANDLE_SECRET`.

- `APP_NAME` (`Relaticle`): aparece en la pestaña del navegador y en los correos.
- `APP_ENV` (`production`): mantenga `production` en un servidor.
- `APP_DEBUG` (`false`): `true` solo mientras depura. Las páginas de depuración exponen su configuración.
- `APP_TIMEZONE` (`UTC`): la zona horaria de la aplicación. Mantenga `UTC`. `compose.yml` la pasa solo a `app`, así que otro valor hace que `app` y `horizon` escriban horas distintas. Para cambiarla, pásela a cada contenedor con el override.
- `APP_URL` (`http://localhost`): la dirección completa de su instalación, con el esquema.
- `APP_PORT` (`80`): el puerto del host al que se vincula el contenedor `app`. Dentro del contenedor escucha en el 8080.
- `APP_PANEL_DOMAIN` (vacío): un dominio como `app.example.com` para servir el panel en su propio host. Vacío lo sirve en `/app`.
- `TRUSTED_HOSTS` (`localhost`): otros nombres de host que la aplicación acepta, separados por comas. El host de `APP_URL` y cualquier host `*_DOMAIN` se aceptan siempre. Mantenga `localhost`, porque la verificación de salud del contenedor lo llama.
- `TRUSTED_PROXIES` (vacío): direcciones de proxy cuyos encabezados `X-Forwarded-For`, `-Proto` y `-Port` la aplicación cree, como IP o rangos CIDR. Vacío confía en todos los rangos privados y en loopback, lo que necesita un proxy en una red de Docker. Limítelo a su proxy para que ningún otro contenedor falsifique una IP de cliente. `*` confía en cualquier remitente y no es seguro.
- `SESSION_SECURE_COOKIE` (vacío): envía la cookie de sesión solo por HTTPS. Vacío sigue a `APP_URL`: segura con `https://`, no segura en otro caso. Un navegador descarta una cookie segura por HTTP sin cifrar. Defina `false` cuando también se inicie sesión por HTTP sin cifrar, por ejemplo por la IP de la red local.
- `HSTS_MAX_AGE` (`15552000`): segundos que un navegador sigue forzando HTTPS para su host. El encabezado solo se envía con `APP_ENV=production` y una solicitud HTTPS. `0` hace que los navegadores lo olviden.
- `HSTS_INCLUDE_SUBDOMAINS` (`false`): `true` extiende HSTS a todos los subdominios. Déjelo desactivado mientras algún subdominio vecino sirva HTTP sin cifrar.
- `CSP_MODE` (`enforce`): la Content-Security-Policy de las páginas HTML. `report-only` informa sin bloquear, y `off` quita el encabezado. `frame-ancestors`, `object-src` y `base-uri` se aplican en todos los modos.
- `CSP_SCRIPT_SRC`, `CSP_STYLE_SRC`, `CSP_IMG_SRC`, `CSP_FONT_SRC`, `CSP_CONNECT_SRC`, `CSP_FRAME_SRC` (vacío): orígenes adicionales para esa directiva, separados por comas. Defina `CSP_IMG_SRC` cuando los archivos multimedia carguen desde un bucket en otro host. El origen del websocket se agrega solo.
- `PASSKEYS_USER_HANDLE_SECRET` (`APP_KEY`): deriva el identificador de usuario de WebAuthn guardado en cada llave de acceso. Defina su propio valor aleatorio antes de que alguien registre una llave de acceso, para que un `APP_KEY` nuevo no cambie después todos los identificadores.
- `REQUIRE_EMAIL_VERIFICATION` (`true`): `false` permite iniciar sesión sin verificar el correo, para una instalación que aún no envía correo. `make:filament-user` verifica al usuario que crea. Sin verificación, cualquiera que llegue a la página de inicio de sesión puede crear una cuenta que funcione. Manténgala activa salvo que el panel esté en una red privada.
- `LOG_CHANNEL` (`stderr`): adónde van los registros. `stderr` es adecuado para Docker.
- `LOG_LEVEL` (`warning`): el nivel mínimo de registro. `debug` ayuda al investigar un problema.
- `RELATICLE_UPDATE_CHECK` (`true`): la comprobación diaria de actualizaciones, que se pasa al contenedor `scheduler`. `false` la desactiva, como explica [Comprobación de actualizaciones](#comprobación-de-actualizaciones).

### Correo

Solo se pasa al contenedor `app`. Agregue el [override](#pasar-la-configuración-a-los-contenedores) para que los trabajos en segundo plano también envíen correo.

- `MAIL_MAILER` (`log`): `smtp`, `ses`, `postmark` o `log`. `log` escribe cada correo en el registro y no envía nada. `ses` necesita `AWS_ACCESS_KEY_ID`, `AWS_SECRET_ACCESS_KEY` y `AWS_DEFAULT_REGION`, y `postmark` necesita `POSTMARK_TOKEN`. `compose.yml` no pasa ninguna de estas claves, así que agréguelas con el override.
- `MAIL_HOST`, `MAIL_PORT` (`587`), `MAIL_USERNAME`, `MAIL_PASSWORD`: su servidor SMTP.
- `MAIL_ENCRYPTION` (`tls`): `tls` o `ssl`.
- `MAIL_FROM_ADDRESS` (`hello@example.com`) y `MAIL_FROM_NAME` (`Relaticle`): el remitente.

### Base de datos y Redis

Las pasa `compose.yml`, ya configuradas.

- `DB_DATABASE` y `DB_USERNAME` (`relaticle`): la base de datos de PostgreSQL y su usuario.
- `REDIS_PASSWORD` (`null`): deje `null` para Redis sin contraseña.

### Actualizaciones en vivo

Rela transmite sus respuestas por un websocket. El contenedor `reverb` lo sirve, y el contenedor `app` lo redirige bajo `/reverb` en su dirección, así que no necesita otro puerto, dominio ni certificado.

- `REVERB_APP_SECRET` (`APP_KEY`): firma los mensajes entre la aplicación y `reverb`. Defínalo para rotarlo aparte de `APP_KEY`.
- `REVERB_HOST`, `REVERB_PORT`, `REVERB_SCHEME` (vacío): solo para un websocket con su propia dirección pública. Necesitan el override.

Sin el websocket el chat sigue funcionando. Cada respuesta aparece unos segundos después de guardarse, y los siguientes pasos sugeridos aparecen al recargar.

### Inicio de sesión y monitoreo

Estas necesitan el [override](#pasar-la-configuración-a-los-contenedores).

- `GOOGLE_CLIENT_ID`, `GOOGLE_CLIENT_SECRET`: el inicio de sesión con Google. El botón de Google aparece solo cuando el ID de cliente está definido.
- `GOOGLE_REDIRECT_URI`: el callback. Use la ruta `/auth/callback/google` en su host, o solo la ruta para tomar el host de la solicitud. Registre también `/auth/confirm/callback/google` y `/auth/link/callback/google`. Sirven para confirmar un cambio y para añadir una cuenta de inicio de sesión.
- `MICROSOFT_CLIENT_ID`, `MICROSOFT_CLIENT_SECRET`: el inicio de sesión con Microsoft mediante Entra ID. Registre `/auth/callback/microsoft` en su host como URI de redirección. Registre también `/auth/confirm/callback/microsoft` y `/auth/link/callback/microsoft`. Sirven para confirmar un cambio y para añadir una cuenta de inicio de sesión.
- `SENTRY_LARAVEL_DSN`: envía los errores a Sentry.
- `FATHOM_ANALYTICS_SITE_ID`: Fathom Analytics.

### Enlaces legales y de ayuda

Estas necesitan el [override](#pasar-la-configuración-a-los-contenedores). Una instalación autoalojada no incluye páginas legales, y las políticas de relaticle.com no la cubren. Un enlace sin definir no se muestra.

- `RELATICLE_PRIVACY_URL`: su política de privacidad, enlazada desde el pie de las páginas de inicio de sesión, las pantallas de incorporación, la página de eliminación programada y la página de buzones.
- `RELATICLE_TERMS_URL`: sus términos, enlazados desde el pie de las páginas de inicio de sesión, las pantallas de incorporación y la página de eliminación programada.
- `RELATICLE_CONTACT_URL`: su página de soporte, enlazada desde el pie de las páginas de inicio de sesión.
- `DOCUMENTATION_PUBLIC_URL` (`https://relaticle.com`): adónde apuntan los enlaces de ayuda de Rela y del panel. Defina su propio espejo si tiene uno.

### Correo y calendario

Estas necesitan el [override](#pasar-la-configuración-a-los-contenedores). La sincronización de correo y calendario está desactivada hasta que defina `RELATICLE_FEATURE_EMAIL_INTEGRATION=true`.

Los buzones de Google necesitan su propio cliente OAuth, distinto del de inicio de sesión, con la Gmail API y la Google Calendar API activadas. Agregue los alcances `gmail.readonly`, `gmail.send` y `calendar.events` a su pantalla de consentimiento. Mientras esa pantalla esté en modo de prueba, solo sus usuarios de prueba pueden conectarse.

- `GMAIL_CLIENT_ID`, `GMAIL_CLIENT_SECRET`: ese cliente.
- `GMAIL_REDIRECT_URI`: registre `/email-accounts/callback/gmail` en su host en Google Cloud.

Los buzones de Outlook y Microsoft 365 necesitan un registro de aplicación en Microsoft Entra ID con los permisos delegados de Graph `Mail.Read`, `Mail.Send`, `Calendars.ReadWrite`, `User.Read` y `offline_access`. El botón **Conectar cuenta de Microsoft** aparece solo cuando `AZURE_CLIENT_ID` está definido.

- `AZURE_CLIENT_ID`, `AZURE_CLIENT_SECRET`: ese registro de aplicación.
- `AZURE_REDIRECT_URI`: registre `/email-accounts/callback/azure` en su host como URI de redirección web.
- `AZURE_TENANT_ID` (`common`): el ID de su inquilino acepta cuentas de una sola organización.
- `EMAIL_SYNC_INITIAL_DAYS` (sin definir): limita la primera importación de un buzón a los últimos N días. Sin definir importa el buzón completo.

{#ai-assistant}
### Asistente de IA

Las pasa `compose.yml`. Rela ofrece un modelo solo cuando su proveedor está configurado, y sin ninguno no puede responder.

- `ANTHROPIC_API_KEY`: agrega los modelos Claude al selector de modelos de Rela.
- `OPENAI_API_KEY`: agrega los modelos GPT.
- `OLLAMA_BASE_URL`, `OLLAMA_MODEL`, `SELF_HOSTED_AI_URL`, `SELF_HOSTED_AI_KEY`, `SELF_HOSTED_AI_MODELS`: un modelo en su propio hardware, como describe [Ejecutar Rela con un modelo local en Ollama](/es/developers/self-hosting/run-local-ai-with-ollama).
- `CHAT_RATE_LIMIT_PER_MINUTE` (`60`): mensajes que un espacio de trabajo puede enviar a Rela por minuto. `0` quita el límite.

Una instalación autoalojada no consume créditos de IA, y usted paga directamente a su proveedor. `CHAT_RATE_LIMIT_PER_MINUTE` es el único límite de mensajes a Rela. Las secuencias escriben sus [textos de IA](/es/help/sequences/create-a-sequence#deje-que-la-ia-escriba-una-parte-del-correo) con el primer proveedor configurado: `ANTHROPIC_API_KEY`, después `GEMINI_API_KEY`, después `OLLAMA_MODEL`, después `OPENAI_API_KEY`. El siguiente proveedor escribe el texto cuando uno no responde, está saturado o se queda sin crédito. `SELF_HOSTED_AI_URL` por sí sola no basta para ellos.

### Feature flags

Estas necesitan el [override](#pasar-la-configuración-a-los-contenedores). Activan o desactivan funciones sin cambiar el código.

- `RELATICLE_FEATURE_ONBOARD_SEED` (`true`): agrega empresas, personas y tareas de ejemplo a cada espacio de trabajo nuevo. `false` empieza vacío.
- `RELATICLE_FEATURE_SOCIAL_AUTH` (`true`): el inicio de sesión con Google y Microsoft. `false` deja solo correo, contraseña y llave de acceso.
- `RELATICLE_FEATURE_DOCUMENTATION` (`true`): sirve la especificación OpenAPI en `/openapi.json` y `/openapi.yaml`, y el enlace a la guía de MCP en la página de tokens de acceso. Para servir la especificación, ejecute `php artisan scribe:generate` en el contenedor `app`. La especificación queda en el volumen `storage`, así que ejecútelo de nuevo después de una actualización para que coincida con la nueva API.
- `RELATICLE_FEATURE_EMAIL_INTEGRATION` (`false`): la sincronización de correo y calendario, el editor de correo y las páginas de ayuda de Correo y calendario. Necesita el cliente de Google de arriba, y la aplicación de Entra para las cuentas de Microsoft.
- `RELATICLE_FEATURE_SIGNUP_CHALLENGE` (`false`): pide a los nuevos registros superar una verificación de Cloudflare Turnstile, que necesita `TURNSTILE_SITE_KEY` y `TURNSTILE_SECRET_KEY`. También rechaza registros desde relays de salida de Tor, según una lista que actualiza cada hora. El registro por correo permite entonces 3 cuentas por día por dirección IP y 5 por hora en toda la instalación. Cambie los límites con `RELATICLE_SIGNUP_MAX_PER_IP_PER_DAY` y `RELATICLE_SIGNUP_MAX_PER_HOUR`, o ponga uno en `0` para desactivarlo. Relaticle guarda la dirección IP y el navegador de cada registro durante 90 días para los administradores del sistema.

Deje `RELATICLE_FEATURE_BILLING` sin definir. Una instalación autoalojada no tiene checkout, así que ningún espacio de trabajo puede suscribirse. Con la opción activa, el envío de correo y la sincronización de buzones y calendarios se detienen en cada espacio de trabajo creado después de que su instalación ejecutara la migración de facturación de julio de 2026. En una instalación nueva, eso es cada espacio de trabajo. El correo en cola falla cuando vence su envío, y desactivar la opción no lo reenvía. `RELATICLE_FEATURE_BLOG` no hace nada aquí: el blog, el sitio de marketing y estas páginas de documentación no están en la imagen de Docker.

## Arquitectura

El stack ejecuta seis contenedores. Los cuatro primeros usan `ghcr.io/relaticle/relaticle:latest`.

| Contenedor | Qué hace |
|---|---|
| `app` | Servidor web, en el puerto 8080 por dentro. Ejecuta las migraciones pendientes y reconstruye sus cachés cada vez que arranca |
| `horizon` | Ejecuta los trabajos en segundo plano, incluidas las respuestas de Rela |
| `scheduler` | Ejecuta las tareas recurrentes |
| `reverb` | Transmite las respuestas de Rela al navegador |
| `postgres` | PostgreSQL 17 |
| `redis` | Caché, sesiones y colas, guardados en disco |

| Volumen | Contiene |
|---|---|
| `postgres` | La base de datos. Respáldelo |
| `storage` | Los archivos subidos. Respáldelo |
| `redis` | Los datos de Redis |

Solo `app` publica un puerto, `APP_PORT` en el host. Los contenedores se comunican por la red interna de Docker, y el navegador llega al websocket a través de `app` en `/reverb`.

## Crear las cuentas de administrador

El inicio rápido crea un usuario del panel del CRM en `{APP_URL}/app`. Con `APP_PANEL_DOMAIN` definido, el panel está en ese host.

El panel `sysadmin` en `{APP_URL}/sysadmin` administra todos los espacios de trabajo y usuarios de su instalación. Cree su primera cuenta eligiendo `sysadmin` en la pregunta de `make:filament-user`, o con:

```bash
docker compose exec app php artisan sysadmin:create
```

Se abre en el panel **Instance**, que cuenta los usuarios, espacios de trabajo, empresas, personas y oportunidades de su instalación.

{#reverse-proxy-and-ssl}
## Proxy inverso y SSL

El contenedor `app` sirve HTTP. Un proxy inverso delante se encarga de HTTPS y reenvía el tráfico a `APP_PORT`.

Las llaves de acceso necesitan HTTPS, y cada llave queda vinculada al host donde se registró: `APP_PANEL_DOMAIN` si está definido, si no el host de `APP_URL`. Mantenga estable ese nombre de host.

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

Los encabezados `Upgrade` y `Connection` llevan el websocket del chat. Un proxy que los descarta sigue sirviendo la aplicación, y las respuestas aparecen entonces unos segundos tarde.

### Caddy

```
crm.example.com {
    reverse_proxy 127.0.0.1:80
}
```

Caddy obtiene los certificados de Let's Encrypt y reenvía los websockets sin más configuración.

### Traefik

Agregue estas etiquetas al servicio `app` en `compose.override.yml`, para que un `compose.yml` más nuevo las conserve:

```yaml
labels:
  - "traefik.enable=true"
  - "traefik.http.routers.relaticle.rule=Host(`crm.example.com`)"
  - "traefik.http.routers.relaticle.entrypoints=websecure"
  - "traefik.http.routers.relaticle.tls.certresolver=letsencrypt"
  - "traefik.http.services.relaticle.loadbalancer.server.port=8080"
```

### Qué espera la aplicación de un proxy

- Defina `APP_URL` con su dirección HTTPS pública.
- Reenvíe el encabezado `Host` real. La aplicación responde `400` a un host que no sea el de `APP_URL`, ese mismo con `www.`, un `*_DOMAIN` o una entrada de `TRUSTED_HOSTS`.
- Nunca deje pasar el `X-Forwarded-Host` de un cliente. La aplicación lo ignora, igual que `X-Forwarded-Prefix`.
- Una sonda que llama al contenedor por IP o por un nombre interno necesita ese nombre en `TRUSTED_HOSTS`, o debe enviar su dominio como `Host`.
- Nunca publique el puerto de la aplicación directamente en una red no confiable.

## Desplegar en una plataforma de hosting

### Dokploy

::::steps
1. En el panel de [Dokploy](https://dokploy.com/), haga clic en **Create Project** y póngale un nombre.
2. En el proyecto, haga clic en **Create Service**, elija **Compose**, ponga la fuente en **Raw**, pegue el [compose.yml](https://raw.githubusercontent.com/Relaticle/relaticle/main/compose.yml) y haga clic en **Create**.
3. En la pestaña **Environment** del servicio, agregue las variables. `APP_PORT=8080` mantiene el stack fuera del puerto 80 de Dokploy:

   ```bash
   APP_KEY=base64:your-generated-key-here
   DB_PASSWORD=your-secure-database-password
   APP_URL=https://crm.yourdomain.com
   APP_PORT=8080
   ```

4. Haga clic en **Deploy** y espere a que pasen las verificaciones de salud.
5. En la pestaña **Domains** del servicio `app`, agregue su dominio, ponga el puerto del contenedor en `8080` y active HTTPS.
6. Abra la terminal de Dokploy del contenedor `app` y ejecute `php artisan make:filament-user`.
::::

### Selfhost.dev

[Selfhost.dev](https://selfhost.dev/) despliega Relaticle desde una plantilla de un clic en un servidor administrado. Genera `APP_KEY`, la contraseña de la base de datos y `APP_URL`, y crea su cuenta de administrador, así que no ejecuta ningún comando.

::::steps
1. Regístrese en [console.selfhost.dev](https://console.selfhost.dev/).
2. Abra la [página de despliegue de Relaticle](https://console.selfhost.dev/deploy/relaticle?src=relaticle_docs), o busque **Relaticle** en **Templates** dentro de **Projects**.
3. Revise el servidor (tipo, región y tamaño) y el correo de inicio de sesión. La región no se puede cambiar después del despliegue.
4. Haga clic en **Deploy**. Su cuenta de administrador se crea cuando terminan las migraciones.
5. Opcional: para usar su propio dominio, abra el servicio y vaya a **Settings** → **Domain**. Escríbalo en **Your domain** y haga clic en **Add domain**. Agregue a su DNS el registro A que se muestra y luego haga clic en **Check now**.
6. Haga clic en **Open Relaticle** e inicie sesión con el correo y la contraseña de la sección **Credentials** del servicio.
::::

### Railway

[Railway](https://railway.com/) ejecuta Relaticle, PostgreSQL y Redis desde la [plantilla que mantenemos](https://railway.com/deploy/relaticle-2). Genera `APP_KEY` y las contraseñas, define `APP_URL` y crea su primer usuario, así que no ejecuta ningún comando. Necesita el plan Hobby o uno superior.

::::steps
1. Abra la [plantilla de Relaticle](https://railway.com/deploy/relaticle-2) y haga clic en **Deploy Now**.
2. En el servicio **Relaticle**, escriba su correo en `FIRST_USER_EMAIL` y haga clic en **Save Config**. Luego haga clic en **Deploy**.
3. Cuando el servicio esté en marcha, copie `FIRST_USER_PASSWORD` de su pestaña **Variables**.
4. Abra la dirección pública del servicio e inicie sesión. Luego cambie la contraseña en la pestaña **Seguridad** de su configuración.
5. Copie `APP_KEY` de la pestaña **Variables** y guárdela fuera de Railway. Sin ella no se pueden leer los datos cifrados de un respaldo.
6. En la pestaña **Backups** de los servicios **Postgres** y **Relaticle**, active una programación de respaldos.
::::

Railway bloquea SMTP en el plan Hobby. Para enviar correo, defina `MAIL_MAILER=postmark`, `POSTMARK_TOKEN` y `MAIL_FROM_ADDRESS` en el servicio **Relaticle**. La página de la plantilla también explica los dominios propios y las actualizaciones.

### Coolify

::::steps
1. En el panel de [Coolify](https://coolify.io/), haga clic en **New Project**, luego en **Add Resource**, elija **Docker Compose** y **Empty**, y pegue el [compose.yml](https://raw.githubusercontent.com/Relaticle/relaticle/main/compose.yml).
2. En **Environment Variables**, agregue `APP_KEY`, `DB_PASSWORD` y `APP_URL`.
3. En **Settings** del servicio de la aplicación, defina su dominio. Coolify emite el certificado.
4. Haga clic en **Deploy**.
5. En la **Terminal** de Coolify para el contenedor `app`, ejecute `php artisan make:filament-user`.
::::

### Simafri

[Simafri](https://www.simafri.com/) ejecuta Relaticle con la configuración de Docker Compose de esta guía en un VPS administrado, donde Simafri mantiene el servidor actualizado y respaldado. Su [guía paso a paso](https://www.simafri.com/en/guides/self-host-relaticle/) fija la imagen a una versión y cubre los respaldos y las restauraciones.

::::steps
1. Contrate un VPS con al menos 6 GB de memoria y apunte su dominio a él.
2. Descargue `compose.yml` y cree `.env` con `APP_KEY`, `DB_PASSWORD`, `APP_URL` y `APP_PORT=127.0.0.1:8081`, para que solo Caddy llegue a la aplicación.
3. Fije `ghcr.io/relaticle/relaticle` a una versión en `compose.override.yml` y luego ejecute `docker compose up -d`.
4. Cree su usuario con `docker compose exec app php artisan make:filament-user --panel=app` y el administrador del sistema con `docker compose exec app php artisan sysadmin:create`.
5. Agregue su dominio a Caddy con `reverse_proxy 127.0.0.1:8081`, recárguelo e inicie sesión en `{APP_URL}/app`.
::::

### Laravel Cloud

Laravel Cloud ejecuta Relaticle sin Docker. Cada réplica web y de workers tiene su propio disco efímero, así que cada archivo que Relaticle guarda va al almacenamiento de objetos.

::::steps
1. Cree una aplicación desde su fork del repositorio y conecte estos recursos a su entorno:

   | Recurso | Configuración |
   |---|---|
   | Base de datos | Laravel Serverless Postgres |
   | Caché | Laravel Valkey, política de desalojo **No eviction** |
   | WebSockets | Laravel Reverb |
   | Bucket | **Public**, nombre de disco `public` |
   | Bucket | **Private**, nombre de disco `s3` |

2. Deje **default disk** sin marcar en ambos buckets, y ponga como origen permitido de cada bucket la URL de su aplicación. Los navegadores suben directamente al bucket privado.
3. Agregue estas variables de entorno. Cloud inyecta las credenciales de la base de datos, la caché, Reverb y los buckets:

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

   Relaticle solo guarda la ruta de los archivos adjuntos. Docker usa `local` por defecto. Antes de cambiar `EMAIL_ATTACHMENTS_DISK`, pause las escrituras y los workers. Copie `email-attachments/` y `email-inline-attachments/` al nuevo disco privado y verifique los archivos en las mismas rutas. Reinicie la aplicación y los workers con el mismo ajuste. De lo contrario, las descargas pueden fallar y los correos en cola pueden enviarse sin adjuntos.

4. Defina el comando de build. Cloud no instala pnpm, así que el build instala la versión que fija `package.json`:

   ```bash
   composer install --no-dev --optimize-autoloader
   npm install -g "$(node -p 'require("./package.json").packageManager')"
   pnpm install --frozen-lockfile --ignore-scripts
   pnpm run build
   php artisan scribe:generate
   php artisan optimize
   php artisan filament:optimize
   ```

5. Defina el comando de deploy como `php artisan migrate --force`.
6. Active el Scheduler en el clúster App. Agregue un clúster de workers (plan Growth o superior), manténgalo despierto y dele un proceso en segundo plano: `php artisan horizon`.
7. En la pestaña Commands del entorno, cree su usuario con cada valor como opción, porque esa pestaña no puede responder preguntas:

   ```bash
   php artisan make:filament-user --name="Your Name" --email=you@example.com --password=your-secure-password
   ```
::::

Genere las claves de Passport una vez con `php artisan passport:keys --force` en su máquina y pegue el contenido de `storage/oauth-private.key` y `storage/oauth-public.key`. `FILAMENT_FILESYSTEM_DISK` debe ser `s3`, o una exportación escrita en una réplica no se podrá descargar desde otra. Nunca lo apunte al bucket público, porque las exportaciones contienen datos de clientes. Mantenga **No eviction**: los trabajos en cola viven en Valkey junto a la caché, y una política que desaloja puede perder uno.

Deje `RELATICLE_CLOUD` fuera del entorno. Carga `packages/Cloud`, el código propio de relaticle.com. Cloud reinicia Horizon en cada despliegue, y `HORIZON_DEFAULT_MIN`, `HORIZON_DEFAULT_MAX`, `HORIZON_IMPORTS_MIN` y `HORIZON_IMPORTS_MAX` ajustan la cantidad de workers.

## Actualizar

::::steps
1. Respalde la base de datos y el volumen de almacenamiento, como muestra [Respaldar y restaurar](#respaldar-y-restaurar).
2. Lea las [notas de la versión](https://github.com/Relaticle/relaticle/releases) para ver los cambios incompatibles.
3. Descargue las imágenes nuevas y reinicie:

   ```bash
   docker compose pull && docker compose up -d
   ```
::::

El contenedor `app` ejecuta las migraciones pendientes y reconstruye sus cachés antes de atender tráfico, así que usted no necesita ejecutar ningún otro comando.

Las aplicaciones de IA conectadas conservan su acceso, porque las claves que lo firman permanecen en el volumen de almacenamiento. La versión 3.22.0 y las anteriores las guardaban dentro del contenedor. Antes de actualizar desde una de esas versiones, copie las claves al volumen. De lo contrario, cada aplicación conectada será rechazada hasta que renueve su acceso:

```bash
docker compose exec app sh -c 'mkdir -p -m 700 storage/app/passport && cp -p storage/oauth-*.key storage/app/passport/'
```

Pida a los miembros que guarden su trabajo antes de actualizar. Una página que estaba abierta durante la actualización pide recargarse y no guarda nada hasta entonces. Para conservar el texto sin guardar, elija **Cancelar**, copie el texto y luego recargue la página. Una instalación que se ejecuta desde el código fuente, como un [despliegue manual](#despliegue-manual), no tiene una versión definida, así que sus páginas rara vez lo piden. En ese caso, pida a los miembros que recarguen todas las páginas abiertas. Un formulario abierto antes de la actualización puede vaciar valores de atributos personalizados al guardarse.

Un `compose.yml` descargado antes de octubre de 2026 no tiene contenedor `reverb`, y sus respuestas del chat aparecen unos segundos después de guardarse. Descargue de nuevo el archivo para tener transmisión en vivo y luego ejecute `docker compose up -d`. Antes, pase a `compose.override.yml` los cambios que hizo en el archivo anterior. El archivo nuevo también pasa las variables de los proveedores de IA. Sus contenedores comparten una caché de Redis, lo que permite que el botón Detener del chat llegue al worker.

### Actualizar scripts de la API anteriores a 3.17.1

La versión 3.17.1 cambió el nombre de `custom_fields` a `custom_attributes` en la API REST. Los tokens existentes siguen funcionando. Cambie estas partes de un script cuando actualice más allá de esa versión:

| Nombre anterior | Nombre nuevo | Qué hace ahora el nombre anterior |
|---|---|---|
| `custom_fields` al crear o actualizar | `custom_attributes` | Devuelve `422` y no guarda nada |
| `custom_fields` en un filtro | `custom_attributes` | Devuelve `422` |
| `custom_fields` en una respuesta | `custom_attributes` | La clave ya no aparece |
| `/api/v1/custom-fields` | `/api/v1/custom-attributes` | Devuelve `404` |

### Asignar un espacio de trabajo a cada token de acceso

Las versiones posteriores a 3.23.0 responden `403` a un token de acceso sin espacio de trabajo. Un token creado en la página **Tokens de acceso** desde la versión 3.1.0 siempre tiene uno. A un token más antiguo, o creado en código, puede faltarle.

La actualización asigna a ese token el espacio de trabajo de su propietario cuando este solo tiene uno. Un propietario con varios espacios de trabajo crea un token nuevo para cada uno, como describe [Crear un token](/es/developers/rest-api/authentication#crear-un-token). **Administrar tokens de acceso** muestra una raya en la columna **Espacio de trabajo** de un token que no tiene ninguno.

El encabezado `X-Workspace-Id` ya no elige un espacio de trabajo. Un script que lo enviaba necesita un token por espacio de trabajo.

## Comprobación de actualizaciones

Una vez al día, el contenedor `scheduler` envía a relaticle.com un ID aleatorio creado para esta instalación y la versión que ejecuta. Nada más sale del servidor: ni registros, ni datos de miembros o espacios de trabajo, ni el nombre del host. La comprobación de actualizaciones no guarda ninguna dirección IP.

La respuesta indica la versión más reciente y la más antigua sin vulnerabilidades conocidas. Cuando su instalación está desactualizada, el panel **Instance** de la administración del sistema muestra un aviso con un enlace a los [pasos de actualización](#actualizar). El aviso se vuelve rojo cuando la versión instalada tiene una vulnerabilidad conocida.

Para desactivar la comprobación, defina `RELATICLE_UPDATE_CHECK=false` en `.env`. Un `compose.yml` descargado antes de diciembre de 2026 no pasa esa variable al contenedor `scheduler`. Agregue `RELATICLE_UPDATE_CHECK: "false"` en el `environment` de ese servicio dentro de `compose.override.yml`, o vuelva a descargar el archivo como muestra el [Inicio rápido](#inicio-rápido).

Solo las imágenes creadas a partir de una versión publicada envían la comprobación. Una instalación manual no tiene versión definida, así que nunca la envía.

## Respaldar y restaurar

Respalde la base de datos:

```bash
docker compose exec -T postgres pg_dump -U relaticle relaticle > backup-$(date +%Y%m%d).sql
```

Para restaurar en una instalación existente, detenga los servicios de la aplicación, recree la base de datos, importe el volcado con `ON_ERROR_STOP=1` y vuelva a iniciar los servicios:

```bash
docker compose stop app horizon scheduler reverb
docker compose exec -T postgres psql -U relaticle -d postgres -c "DROP DATABASE IF EXISTS relaticle WITH (FORCE);"
docker compose exec -T postgres psql -U relaticle -d postgres -c "CREATE DATABASE relaticle OWNER relaticle;"
docker compose exec -T postgres psql -v ON_ERROR_STOP=1 -U relaticle -d relaticle < backup-20260320.sql
docker compose up -d
docker compose exec -T app php artisan cache:clear
```

Importar un volcado directamente sobre una base de datos ya migrada falla por las tablas y claves existentes, aunque `psql` salga con código `0`. Recrear la base de datos ofrece una restauración limpia, y `ON_ERROR_STOP=1` se detiene en el primer error SQL.

El último comando vacía la caché de Redis, que la importación de la base de datos deja como estaba. Sin él, las páginas pueden devolver `500` después de restaurar un respaldo de una versión anterior.

Para volver a una versión anterior, defina la etiqueta de su imagen y luego siga estos pasos con el respaldo que hizo antes de actualizar. La etiqueta sola no basta: la versión anterior no puede leer la base de datos actualizada.

Respalde los archivos subidos del volumen de almacenamiento:

```bash
docker compose cp app:/var/www/html/storage/app/. ./storage-backup
```

Para restaurarlos, inicie los contenedores, copie los archivos de vuelta y asigne como propietario a `www-data`, el usuario con el que se ejecuta la aplicación:

```bash
docker compose cp ./storage-backup/. app:/var/www/html/storage/app
docker compose exec -u root app chown -R www-data:www-data /var/www/html/storage/app
```

Conserve el `/.` en los dos comandos de copia. Sin él, los archivos pueden acabar en una carpeta anidada que la aplicación no lee. Sin el `chown`, las imágenes pueden devolver `404` y las subidas pueden fallar, aunque la copia indique que terminó bien. Si reinició la aplicación antes del `chown`, ejecute también `docker compose up -d --force-recreate app`.

La restauración reemplaza los archivos con el mismo nombre. No elimina los archivos añadidos después del respaldo.

Guarde una copia de `.env` en un lugar seguro fuera del servidor. Los respaldos de la base de datos y de los archivos no lo incluyen. Al pasar a un servidor nuevo, use la misma `APP_KEY`. Sin ella no se pueden leer los datos cifrados del respaldo, como los tokens de acceso de los buzones conectados.

El respaldo de los archivos contiene la clave privada que firma el acceso de las aplicaciones de IA conectadas. Guárdelo con la misma seguridad que `.env`.

Respalde la base de datos cada noche a las 03:00 con una entrada de cron:

```bash
0 3 * * * cd /path/to/relaticle && f=/backups/relaticle-$(date +\%Y\%m\%d).sql && docker compose exec -T postgres pg_dump -U relaticle relaticle > $f && gzip -f $f
```

## Despliegue manual

Sin Docker, usted instala y actualiza cada parte.

### Requisitos

- PHP 8.5 con las extensiones `pdo_pgsql`, `gd`, `bcmath`, `mbstring`, `xml` y `redis`
- PostgreSQL 17 y Redis 7
- Node.js 22.22 o posterior, y Composer 2
- Nginx o Apache, y Supervisor para los workers

### Instalación

::::steps
1. Clone el repositorio e instale las dependencias de PHP:

   ```bash
   git clone https://github.com/Relaticle/relaticle.git /var/www/relaticle
   cd /var/www/relaticle
   composer install --no-dev --optimize-autoloader
   ```

2. Cree el archivo de entorno y una clave:

   ```bash
   cp .env.example .env
   php artisan key:generate
   ```

3. Edite `.env`: su base de datos, el correo y `APP_URL`, además de `APP_ENV=production` y `APP_DEBUG=false`. El archivo de ejemplo trae `local` y `true`. Deje `RELATICLE_CLOUD` sin definir, para que el código propio de relaticle.com en `packages/Cloud` quede fuera de la aplicación y del build.
4. Compile el frontend:

   ```bash
   pnpm install --frozen-lockfile && pnpm run build
   ```

5. Prepare la base de datos y el enlace de almacenamiento:

   ```bash
   php artisan migrate --force
   php artisan storage:link
   ```

6. Defina los permisos:

   ```bash
   chown -R www-data:www-data storage bootstrap/cache
   chmod -R 775 storage bootstrap/cache
   ```

7. Cree su usuario con `php artisan make:filament-user`.
::::

### Actualizar una instalación manual

Una instalación manual no tiene un contenedor que ejecute las migraciones por usted, así que la actualización las ejecuta a mano:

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

`php artisan optimize` reconstruye las cachés de configuración y rutas. Si guarda en caché los componentes con `php artisan filament:optimize`, ejecútelo de nuevo después de `php artisan up`. Si PHP-FPM corre con `opcache.validate_timestamps=0`, recárguelo también. Supervisor reinicia Horizon después de `horizon:terminate`.

### Configuración de Nginx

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

El bloque `/reverb/app/` lleva el websocket del chat. En `.env`, defina `BROADCAST_CONNECTION=reverb`, `BROADCAST_REVERB_HOST=127.0.0.1` y `BROADCAST_REVERB_PORT=8080`, y deje `REVERB_HOST` vacío.

### Supervisor para Horizon y Reverb

Cree `/etc/supervisor/conf.d/relaticle-horizon.conf`:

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

Cree `/etc/supervisor/conf.d/relaticle-reverb.conf`:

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

Luego cargue ambos:

```bash
sudo supervisorctl reread
sudo supervisorctl update
```

### Cron del scheduler

Agregue al crontab de `www-data`:

```bash
* * * * * cd /var/www/relaticle && php artisan schedule:run >> /dev/null 2>&1
```

## Solución de problemas

### "APP_KEY is required" al arrancar

`docker compose up -d` se detiene con `required variable APP_KEY is missing a value: APP_KEY is required`. Agregue una clave a `.env` y arranque de nuevo:

```bash
echo "APP_KEY=base64:$(openssl rand -base64 32)" >> .env
docker compose up -d
```

### Una configuración de .env no tiene efecto

`compose.yml` pasa solo las variables que nombra. Agregue el [override](#pasar-la-configuración-a-los-contenedores) y luego ejecute `docker compose up -d`, que vuelve a crear los contenedores con los valores nuevos. Vea qué recibe un contenedor con `docker compose config`.

### Los contenedores se reinician en bucle

Lea las últimas líneas del registro con `docker compose logs app --tail 50`. Revise si una configuración propia arranca la aplicación antes de que PostgreSQL esté listo, y si el servidor se quedó sin memoria.

### Errores 500 después del despliegue

1. Lea el error con `docker compose logs app --tail 100`.
2. Compruebe que `APP_URL` coincide con su dirección, esquema incluido.
3. Para ver la página de error completa, defina `APP_DEBUG=true`, ejecute `docker compose up -d`, reproduzca el error y vuelva a dejar el valor anterior.

### El correo no se envía

1. Compruebe que `MAIL_MAILER` es `smtp` u otro mailer real, no `log`, y que el override lo pasa a `horizon`.
2. Envíe un correo de prueba desde el contenedor:

   ```bash
   docker compose exec app php artisan tinker --execute "Mail::raw('Test', fn(\$m) => \$m->to('you@example.com')->subject('Test'))"
   ```

3. Lea las líneas de correo con `docker compose logs app horizon | grep -i mail`.

### El chat se queda en "Thinking..."

Desde octubre de 2026 una respuesta aparece unos segundos después de guardarse, incluso sin websocket. Si el chat sigue esperando, nada generó la respuesta:

1. Compruebe que el trabajo corrió: `docker compose logs horizon --tail 50` muestra `ProcessChatMessage` como `DONE`.
2. Pruebe el modelo: `docker compose exec horizon php artisan chat:models --probe=<id>`. Relaticle recuerda una prueba superada, así que compruebe también que el servidor del modelo sigue respondiendo.
3. Compruebe que todos los contenedores comparten la caché: `docker compose exec horizon php artisan config:show cache.default` muestra `redis`.

Para ver si las respuestas se transmiten en vivo, abra la pestaña Red del navegador, filtre por WS y busque una solicitud `/reverb/app/...` con estado 101. Si no aparece, falta el contenedor `reverb` o su proxy descarta el encabezado `Upgrade`.

### La página de inicio muestra el sitio de marketing de Relaticle

En una instalación manual, `RELATICLE_CLOUD` está definido en `.env` o en el entorno del servidor. Quítelo, ejecute `php artisan config:clear` (y `php artisan optimize` si guarda la configuración en caché) y vuelva a compilar el frontend con `pnpm run build`.

### Horizon no procesa trabajos

1. Revise el estado: `docker compose exec app php artisan horizon:status`.
2. Compruebe que el contenedor corre: `docker compose ps`.
3. Lea su registro: `docker compose logs horizon --tail 50`.
4. Reinícielo: `docker compose restart horizon`.

### Errores de permisos en el almacenamiento

```bash
docker compose exec -u root app chown -R www-data:www-data /var/www/html/storage
docker compose exec -u root app chmod -R u+rwX /var/www/html/storage
```

Una versión anterior de esta guía usaba `chmod -R 775`. Ese comando también abre los archivos de claves que firman el acceso de las aplicaciones de IA conectadas, y sus solicitudes fallan. Si lo ejecutó, vuelva a cerrarlos:

```bash
docker compose exec app chmod 600 storage/oauth-private.key storage/oauth-public.key
```

### Conexión a la base de datos rechazada

1. Compruebe que PostgreSQL corre: `docker compose ps postgres`.
2. Lea su registro: `docker compose logs postgres --tail 20`.
3. Ambos contenedores leen `DB_PASSWORD` del mismo `.env`. PostgreSQL conserva la contraseña con la que se creó su volumen, así que vuelva a poner ese valor en `DB_PASSWORD`.

## Límites y lo que no puede hacer

| Límite | Detalle |
|---|---|
| Créditos de IA | Ninguno. Usted paga directamente a su proveedor de IA |
| Mensajes a Rela | `CHAT_RATE_LIMIT_PER_MINUTE` por espacio de trabajo, 60 por minuto de forma predeterminada. `0` lo quita |
| Tiempo de respuesta de Rela | Una respuesta se detiene a los {{ fact:chat.reply_timeout }} segundos |
| API REST | {{ fact:api.workspace_limit }} solicitudes por minuto por espacio de trabajo, {{ fact:api.read_limit }} lecturas y {{ fact:api.write_limit }} escrituras por token, igual para todos los espacios de trabajo |
| MCP server | {{ fact:mcp.limits }} solicitudes de herramientas por minuto por usuario |
| Actualizaciones | Descargar imágenes nuevas y reiniciar ejecuta las migraciones y reconstruye las cachés, y nada más |
| Configuración en `.env` | Solo las variables que nombra `compose.yml` llegan a los contenedores, hasta que agrega el override |
| HTTPS | El stack sirve HTTP sin cifrar. Su proxy termina HTTPS |
| Facturación, blog, sitio de marketing y esta documentación | No están en la imagen de Docker |
| Especificación OpenAPI | Disponible solo después de `php artisan scribe:generate` |
