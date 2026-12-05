---
title: Contribuer au code de Relaticle
description: Installez Relaticle sur votre machine avec PostgreSQL et Redis. Lancez ensuite les vérifications utiles et ouvrez une pull request que la CI teste en entier.
order: 4
updated: "2026-12-04"
related: [docs/self-hosting/overview, docs/rest-api/overview, docs/mcp/overview]
source: ed7d1218fe66
---

Clonez le dépôt, lancez `composer app-install` et choisissez PostgreSQL, puis démarrez l'application avec `composer dev` sur `http://localhost:8000/app`. Avant de pousser, lancez `composer test:affected` pour les tests que votre modification touche, et laissez la CI exécuter la suite complète sur votre pull request.

Relaticle est une application Laravel 13 sur PHP 8.5, avec Filament 5, Livewire 4 et PostgreSQL. `AGENTS.md`, à la racine du dépôt, contient les règles du projet. Les tests d'architecture de `tests/Arch` et PHPStan en font respecter une grande partie.

## Prérequis

- PHP 8.5 avec les extensions `intl`, `pdo_pgsql`, `redis`, `gd`, `bcmath`, `mbstring` et `xml`. L'installateur s'arrête aussi si `pdo_sqlite` manque.
- PostgreSQL 17 ou plus récent.
- Redis. Le cache et le worker de file d'attente Horizon l'utilisent.
- Node.js 22.22 ou plus récent, avec pnpm.
- Composer 2.
- La CLI GitHub, connectée avec `gh auth login`. `composer test:affected` s'en sert pour télécharger la référence de tests.

## Préparer une copie locale

::::steps
1. Faites un fork de Relaticle sur GitHub. Clonez ensuite le dépôt principal et ajoutez votre fork comme second remote :

   ```bash
   git clone https://github.com/Relaticle/relaticle.git
   cd relaticle
   git remote add fork https://github.com/YOUR-USERNAME/relaticle.git
   ```

   Gardez `origin` sur `relaticle/relaticle`. `composer test:affected` lit la référence de tests du dépôt vers lequel pointe `origin`.

2. Créez une base de données pour l'application et une pour les tests :

   ```bash
   createdb relaticle
   createdb relaticle_testing
   ```

3. Copiez le fichier d'environnement :

   ```bash
   cp .env.example .env
   ```

   Il se connecte à la base `relaticle` en tant que `postgres` sur `127.0.0.1:5432`. Modifiez `DB_USERNAME` et `DB_PASSWORD` si vos identifiants PostgreSQL sont différents. Définissez ensuite `QUEUE_CONNECTION=redis`, car `composer dev` lance Horizon, qui ne lit que les files Redis. Avec `database`, les jobs en file d'attente, comme les imports et les notifications, restent dans la table `jobs` et ne s'exécutent jamais.

4. Lancez l'installateur et choisissez **PostgreSQL** quand il demande quelle base de données utiliser :

   ```bash
   composer app-install
   ```

   Il installe les paquets Composer et pnpm, génère la clé de l'application, exécute les migrations, compile le frontend et crée le lien vers le stockage. Répondez oui à **Install demo data?** pour obtenir des enregistrements d'exemple et des comptes de test. SQLite est le choix par défaut de l'installateur, et les migrations échouent avec lui.

5. Démarrez l'application :

   ```bash
   composer dev
   ```

   Cette commande lance ensemble le serveur web, le worker de file d'attente Horizon, le suivi des logs et Vite. Quand l'un d'eux s'arrête, les quatre s'arrêtent.

6. Ouvrez `http://localhost:8000/app`. Avec les données de démonstration, connectez-vous en tant que `owner@relaticle.test` avec le mot de passe `password`.
::::

Les tests lisent `.env.testing`, qui se connecte à `relaticle_testing` en tant que `root` sans mot de passe. Si vos identifiants PostgreSQL sont différents, exportez `DB_USERNAME` et `DB_PASSWORD` dans votre shell avant de lancer les tests. Les valeurs du shell priment sur le fichier.

## Où se trouve le code

Relaticle est un monolithe modulaire. Le CRM se trouve dans `app/`, et chaque sous-système autonome est un paquet sous `packages/` avec l'espace de noms `Relaticle\<Name>`.

| Chemin | Contient |
|---|---|
| `app/` | Le CRM : modèles, actions, queries, le panneau de l'application, l'API REST et le MCP server |
| `packages/Chat` | Rela, l'assistant IA intégré |
| `packages/EmailIntegration` | La synchronisation des e-mails et de l'agenda |
| `packages/ImportWizard` | Les imports CSV |
| `packages/Documentation` | Ces guides pour développeurs et le centre d'aide |
| `packages/SystemAdmin` | Le panneau d'administration interne |
| `packages/OnboardSeed` | Les données d'exemple des nouveaux espaces de travail |
| `packages/Cloud` | L'activité hébergée derrière relaticle.com, sous sa propre licence |

Les opérations métier sont des classes action dans `app/Actions/<Domain>/`, et chacune a une méthode `execute()`. Les lectures réutilisables sont des classes query dans `app/Queries/`. Les contrôleurs, les classes Filament, les composants Livewire et les outils MCP les appellent et ne contiennent aucune logique métier. Un simple formulaire Filament de création ou de modification sans effet de bord fait exception. PHPStan échoue sur toute autre écriture Eloquent dans ces classes, sauf dans les anciens fichiers que liste `phpstan.neon`.

`packages/Cloud` ne se charge qu'avec `RELATICLE_CLOUD=true`, et les tests l'activent. Les attributs personnalisés viennent du paquet séparé `relaticle/custom-fields`.

## Vérifier votre modification

Pendant le travail, formatez les fichiers modifiés et lancez les tests que votre modification touche :

```bash
vendor/bin/pint --dirty
composer test:affected
```

`composer test:affected` choisit les tests à partir de la référence que la CI enregistre sur `main`. `composer test:affected -- --plan` les liste sans rien exécuter. La commande nomme aussi les fichiers modifiés que les données de couverture ne permettent pas de relier à des tests, comme ceux de `config/` et `routes/`. Choisissez leurs tests à la main. Elle refuse de s'exécuter quand la modification touche plus de 60 fichiers de test ou qu'aucune référence ne correspond à votre checkout. Lancez alors les fichiers de test que vous avez modifiés et les tests qui utilisent les classes modifiées (`grep -rl 'ClassName' tests` les trouve) :

```bash
php artisan test --compact tests/Feature/Path/To/YourTest.php
```

Une fois, avant de pousser :

```bash
composer test:refactor
vendor/bin/phpstan analyse
composer test:lint
composer test:arch
```

La CI exécute le lint, Rector, PHPStan, la couverture des types, la suite de tests complète et les tests navigateur à chaque push sur une pull request. Son workflow `Tests` décide si une pull request peut être fusionnée. Ne lancez pas `composer test`, `composer test:pest`, `composer test:pest:full`, `composer test:type-coverage` ni `composer test:browser` pour confirmer un push. La CI les exécute sur le commit que vous avez poussé.

Quand votre modification touche une page, lancez les tests navigateur qui la couvrent dans Chromium, puis dans WebKit :

```bash
pnpm exec playwright install chromium webkit
php artisan test --compact tests/Browser/Path/To/PageTest.php
php artisan test --compact tests/Browser/Path/To/PageTest.php --browser safari
```

## Écrire des tests

- Les tests se trouvent dans les suites que déclare `phpunit.xml` : surtout `tests/Feature`, plus `tests/Browser`, `tests/Smoke`, `tests/Arch`, `tests/PHPStan` et `packages/Cloud/tests`. `tests/Evals` fait tourner Rela sur de vrais modèles et coûte de l'argent, donc le workflow `Tests` ne l'exécute jamais. Il n'y a pas de suite unitaire, et `tests/Arch/TestSuiteIntegrityTest.php` échoue sur un fichier de test hors d'une suite déclarée.
- Testez une action, un service ou un enum par son vrai point d'entrée : un endpoint de l'API, une ressource Filament ou un composant Livewire.
- Une correction de bug s'accompagne d'un test qui échoue sans la correction.
- Étendez le fichier de test qui couvre déjà la classe avant d'en créer un.
- Déclarez chaque type de paramètre et de retour. La CI échoue sous 100 % de couverture des types.
- Les migrations n'ont pas de tests. Elles n'ont qu'une méthode `up()` et ne ciblent que PostgreSQL.

## Ouvrir une pull request

::::steps
1. Créez une branche depuis `main` et nommez-la d'après la modification, par exemple `feat/opportunity-stages` ou `fix/import-encoding`.
2. Écrivez des messages de commit au format Conventional Commits, par exemple `fix: keep the stage when an import updates an opportunity`.
3. Poussez la branche vers votre fork :

   ```bash
   git push fork feat/opportunity-stages
   ```

4. Ouvrez une pull request vers `main` sur `relaticle/relaticle`. Remplissez le modèle : ce qui a changé, pourquoi, comment vous l'avez vérifié, et sa liste de contrôle. Ajoutez des captures avant et après pour tout ce qui est visuel.
5. Lors de votre première pull request, acceptez le Contributor License Agreement. Publiez ce commentaire sur la pull request :

   ```text
   I have read the Relaticle CLA version 1.0 and I agree to it
   ```

6. Corrigez ce que signale la CI et poussez de nouveau. Une personne qui maintient le projet relit chaque pull request.
::::

Une pull request suit aussi ces règles, et la CI vérifie la plupart d'entre elles :

- Placez chaque texte visible par l'utilisateur dans `__()`. Lancez `php artisan lang:extract`, puis ajoutez les valeurs en allemand, en espagnol et en français. PHPStan échoue sur un libellé codé en dur, et `tests/Arch/TranslationsTest.php` sur une traduction manquante.
- Aucun tiret cadratin dans le code, les textes, les commentaires ou les messages de commit. `tests/Arch/ConventionsTest.php` échoue sur un tiret de ce type dans les fichiers de code et de contenu.
- Limitez une pull request à une seule modification.

## Dépannage

### `composer dev` s'arrête tout de suite

`composer dev` arrête les quatre processus quand l'un d'eux échoue. Remontez jusqu'à la première erreur et vérifiez que PostgreSQL et Redis tournent.

### La file d'attente exécute du code ancien

Horizon garde les classes en mémoire jusqu'au redémarrage de son worker. Installez `watchexec`, et `composer dev` redémarre le worker après chaque modification PHP dans `app`, `packages`, `config` ou `routes`. Sans cet outil, arrêtez `composer dev` puis relancez-le.

### Unable to locate file in Vite manifest

Lancez `pnpm run build`, ou gardez `composer dev` en marche pour que Vite serve les assets.

### `composer test:affected` vous demande de vous connecter

Lancez `gh auth login`. La commande télécharge la référence de tests avec la CLI GitHub.

## Limites et ce qui n'est pas possible

| Limite | Détail |
|---|---|
| Base de données | PostgreSQL uniquement. L'installateur propose SQLite par défaut, et les migrations échouent avec lui |
| Suite de tests complète | S'exécute dans la CI à chaque push sur une pull request, jamais en local pour confirmer un push |
| `composer test:affected` | Demande la CLI GitHub connectée et `origin` sur `relaticle/relaticle`. Refuse de s'exécuter au-delà de 60 fichiers de test |
| Tests navigateur WebKit | La CI les saute sur les pull requests, lancez-les donc vous-même pour une page modifiée |
| Données de démonstration | Les comptes de test payants n'obtiennent un abonnement que si `STRIPE_SECRET` dans `.env` est une clé de test Stripe. Sans elle, ils n'ont pas d'abonnement |
| `packages/Cloud` | Sa licence permet de le copier et de le modifier pour le développement et les tests. L'usage en production demande un accord avec Relaticle |
| Fusion | Demande un CLA accepté et des vérifications réussies. Une personne qui maintient le projet fusionne |
