---
title: Contribuir código a Relaticle
description: Prepare Relaticle en su equipo con PostgreSQL y Redis. Luego ejecute las comprobaciones de su cambio y abra un pull request que CI prueba por completo.
order: 4
updated: "2026-12-04"
related: [docs/self-hosting/overview, docs/rest-api/overview, docs/mcp/overview]
source: ed7d1218fe66
---

Clone el repositorio, ejecute `composer app-install` y elija PostgreSQL, luego inicie la app con `composer dev` en `http://localhost:8000/app`. Antes de hacer push, ejecute `composer test:affected` para las pruebas afectadas por su cambio, y deje que CI ejecute la suite completa en su pull request.

Relaticle es una app de Laravel 13 sobre PHP 8.5, con Filament 5, Livewire 4 y PostgreSQL. `AGENTS.md`, en la raíz del repositorio, contiene las reglas del proyecto. Las pruebas de arquitectura de `tests/Arch` y PHPStan hacen cumplir muchas de ellas.

## Requisitos

- PHP 8.5 con las extensiones `intl`, `pdo_pgsql`, `redis`, `gd`, `bcmath`, `mbstring` y `xml`. El instalador también se detiene si falta `pdo_sqlite`.
- PostgreSQL 17 o posterior.
- Redis. Lo usan la caché y el worker de colas de Horizon.
- Node.js 22.22 o posterior, con pnpm.
- Composer 2.
- La CLI de GitHub, con la sesión iniciada mediante `gh auth login`. `composer test:affected` la usa para descargar la línea base de pruebas.

## Preparar una copia local

::::steps
1. Haga un fork de Relaticle en GitHub. Luego clone el repositorio principal y agregue su fork como segundo remoto:

   ```bash
   git clone https://github.com/Relaticle/relaticle.git
   cd relaticle
   git remote add fork https://github.com/YOUR-USERNAME/relaticle.git
   ```

   Mantenga `origin` en `relaticle/relaticle`. `composer test:affected` lee la línea base de pruebas del repositorio al que apunta `origin`.

2. Cree una base de datos para la app y otra para las pruebas:

   ```bash
   createdb relaticle
   createdb relaticle_testing
   ```

3. Copie el archivo de entorno:

   ```bash
   cp .env.example .env
   ```

   Se conecta a la base de datos `relaticle` como `postgres` en `127.0.0.1:5432`. Cambie `DB_USERNAME` y `DB_PASSWORD` si sus credenciales de PostgreSQL son otras. Luego defina `QUEUE_CONNECTION=redis`, porque `composer dev` ejecuta Horizon, que solo lee colas de Redis. Con `database`, los trabajos en cola, como las importaciones y las notificaciones, quedan en la tabla `jobs` y nunca se ejecutan.

4. Ejecute el instalador y elija **PostgreSQL** cuando pregunte qué base de datos usar:

   ```bash
   composer app-install
   ```

   Instala los paquetes de Composer y pnpm, genera la clave de la app, ejecuta las migraciones, compila el frontend y enlaza el almacenamiento. Responda que sí a **Install demo data?** para obtener registros de ejemplo y accesos de prueba. SQLite es la opción predeterminada del instalador, y las migraciones fallan con ella.

5. Inicie la app:

   ```bash
   composer dev
   ```

   Esto inicia juntos el servidor web, el worker de colas de Horizon, el registro en vivo y Vite. Cuando uno de ellos se detiene, se detienen los cuatro.

6. Abra `http://localhost:8000/app`. Con los datos de ejemplo, inicie sesión como `owner@relaticle.test` con la contraseña `password`.
::::

Las pruebas leen `.env.testing`, que se conecta a `relaticle_testing` como `root` sin contraseña. Si sus credenciales de PostgreSQL son otras, exporte `DB_USERNAME` y `DB_PASSWORD` en su shell antes de ejecutar pruebas. Los valores de la shell tienen prioridad sobre el archivo.

## Dónde está el código

Relaticle es un monolito modular. El CRM está en `app/`, y cada subsistema independiente es un paquete en `packages/` con el namespace `Relaticle\<Name>`.

| Ruta | Contiene |
|---|---|
| `app/` | El CRM: modelos, actions, queries, el panel de la app, la REST API y el MCP server |
| `packages/Chat` | Rela, el asistente de IA integrado |
| `packages/EmailIntegration` | La sincronización de correo y calendario |
| `packages/ImportWizard` | Las importaciones de CSV |
| `packages/Documentation` | Estas guías para desarrolladores y el centro de ayuda |
| `packages/SystemAdmin` | El panel de administración interno |
| `packages/OnboardSeed` | Los datos de ejemplo de los espacios de trabajo nuevos |
| `packages/Cloud` | El negocio del servicio alojado de relaticle.com, con su propia licencia |

Las operaciones de negocio son clases action en `app/Actions/<Domain>/`, y cada una tiene un método `execute()`. Las lecturas reutilizables son clases query en `app/Queries/`. Los controladores, las clases de Filament, los componentes de Livewire y las herramientas MCP las llaman y no contienen lógica de negocio. Un formulario simple de Filament para crear o editar sin efectos secundarios es la excepción. PHPStan falla con cualquier otra escritura de Eloquent en esas clases, salvo los archivos antiguos que enumera `phpstan.neon`.

`packages/Cloud` se carga solo con `RELATICLE_CLOUD=true`, y las pruebas lo activan. Los atributos personalizados vienen del paquete independiente `relaticle/custom-fields`.

## Comprobar su cambio

Mientras trabaja, formatee los archivos que cambió y ejecute las pruebas afectadas por su cambio:

```bash
vendor/bin/pint --dirty
composer test:affected
```

`composer test:affected` elige las pruebas de la línea base que CI registra en `main`. `composer test:affected -- --plan` las enumera y no ejecuta nada. También nombra los archivos cambiados que la cobertura no puede ubicar, como los de `config/` y `routes/`. Elija sus pruebas a mano. Se niega a ejecutarse cuando el cambio afecta a más de 60 archivos de prueba o cuando ninguna línea base coincide con su checkout. En ese caso, ejecute los archivos de prueba que tocó y las pruebas que usan las clases que cambió (`grep -rl 'ClassName' tests` las encuentra):

```bash
php artisan test --compact tests/Feature/Path/To/YourTest.php
```

Una vez, antes de hacer push:

```bash
composer test:refactor
vendor/bin/phpstan analyse
composer test:lint
composer test:arch
```

CI ejecuta lint, Rector, PHPStan, la cobertura de tipos, la suite de pruebas completa y las pruebas de navegador en cada push a un pull request. Su workflow `Tests` decide si un pull request se puede fusionar. No ejecute `composer test`, `composer test:pest`, `composer test:pest:full`, `composer test:type-coverage` ni `composer test:browser` para confirmar un push. CI los ejecuta sobre el commit que usted subió.

Cuando su cambio afecta una página, ejecute las pruebas de navegador que la cubren en Chromium y luego en WebKit:

```bash
pnpm exec playwright install chromium webkit
php artisan test --compact tests/Browser/Path/To/PageTest.php
php artisan test --compact tests/Browser/Path/To/PageTest.php --browser safari
```

## Escribir pruebas

- Las pruebas viven en las suites que declara `phpunit.xml`: sobre todo `tests/Feature`, además de `tests/Browser`, `tests/Smoke`, `tests/Arch`, `tests/PHPStan` y `packages/Cloud/tests`. `tests/Evals` ejecuta a Rela con modelos reales y cuesta dinero, por eso el workflow `Tests` nunca lo ejecuta. No hay suite unitaria, y `tests/Arch/TestSuiteIntegrityTest.php` falla con un archivo de prueba fuera de una suite declarada.
- Pruebe una action, un servicio o un enum a través de su punto de entrada real: un endpoint de la API, un resource de Filament o un componente de Livewire.
- Una corrección de error incluye una prueba que falla sin la corrección.
- Amplíe el archivo de prueba que ya cubre la clase antes de crear uno nuevo.
- Declare cada tipo de parámetro y de retorno. CI falla por debajo del 100 % de cobertura de tipos.
- Las migraciones no llevan pruebas. Solo tienen un método `up()` y solo apuntan a PostgreSQL.

## Abrir un pull request

::::steps
1. Cree una rama desde `main` y nómbrela según el cambio, por ejemplo `feat/opportunity-stages` o `fix/import-encoding`.
2. Escriba mensajes de commit con el formato de Conventional Commits, por ejemplo `fix: keep the stage when an import updates an opportunity`.
3. Suba la rama a su fork:

   ```bash
   git push fork feat/opportunity-stages
   ```

4. Abra un pull request contra `main` en `relaticle/relaticle`. Complete la plantilla: qué cambió, por qué, cómo lo verificó y su lista de verificación. Agregue capturas de antes y después para todo lo visual.
5. En su primer pull request, acepte el Contributor License Agreement. Publique este comentario en el pull request:

   ```text
   I have read the Relaticle CLA version 1.0 and I agree to it
   ```

6. Corrija lo que reporte CI y vuelva a hacer push. Una persona que mantiene el proyecto revisa cada pull request.
::::

Un pull request también sigue estas reglas, y CI comprueba la mayoría:

- Envuelva cada texto visible para el usuario en `__()`. Ejecute `php artisan lang:extract` y luego agregue los valores en alemán, español y francés. PHPStan falla si una etiqueta está escrita directamente en el código sin `__()`, y `tests/Arch/TranslationsTest.php` con una traducción que falta.
- Ninguna raya larga en el código, los textos, los comentarios o los mensajes de commit. `tests/Arch/ConventionsTest.php` falla con una en los archivos de código y de contenido.
- Limite un pull request a un solo cambio.

## Solución de problemas

### `composer dev` se detiene de inmediato

`composer dev` detiene los cuatro procesos cuando uno falla. Desplácese hasta el primer error y compruebe que PostgreSQL y Redis estén en ejecución.

### La cola ejecuta código antiguo

Horizon mantiene las clases en memoria hasta que su worker se reinicia. Instale `watchexec`, y `composer dev` reiniciará el worker tras cada cambio de PHP en `app`, `packages`, `config` o `routes`. Sin esa herramienta, detenga `composer dev` y vuelva a iniciarlo.

### Unable to locate file in Vite manifest

Ejecute `pnpm run build`, o mantenga `composer dev` en ejecución para que Vite sirva los recursos.

### `composer test:affected` le pide iniciar sesión

Ejecute `gh auth login`. El comando descarga la línea base de pruebas con la CLI de GitHub.

## Límites y lo que no puede hacer

| Límite | Detalle |
|---|---|
| Base de datos | Solo PostgreSQL. El instalador ofrece SQLite de forma predeterminada, y las migraciones fallan con ella |
| Suite de pruebas completa | Se ejecuta en CI en cada push a un pull request, nunca en local para confirmar un push |
| `composer test:affected` | Necesita la CLI de GitHub con la sesión iniciada y `origin` en `relaticle/relaticle`. Se niega a ejecutarse con más de 60 archivos de prueba |
| Pruebas de navegador en WebKit | CI las omite en los pull requests, así que ejecútelas usted para una página que cambió |
| Datos de ejemplo | Los accesos de prueba de pago reciben una suscripción solo si `STRIPE_SECRET` en `.env` es una clave de prueba de Stripe. Sin ella, no tienen suscripción |
| `packages/Cloud` | Su licencia permite copiarlo y modificarlo para desarrollo y pruebas. El uso en producción requiere un acuerdo con Relaticle |
| Fusión | Requiere un CLA aceptado y comprobaciones superadas. Una persona que mantiene el proyecto fusiona |
