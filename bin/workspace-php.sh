#!/usr/bin/env bash

# A copied optimized classmap points at files the new branch can have moved or deleted.
# Composer has no --no-optimize flag, so use PSR-4 for this install without editing the project.
install_workspace_php() (
    local manifest
    manifest=$(mktemp -d storage/framework/composer.XXXXXX)
    trap 'rm -rf "$manifest"' EXIT
    cp composer.json composer.lock "$manifest/"
    composer config --file="$manifest/composer.json" optimize-autoloader false
    COMPOSER="$manifest/composer.json" composer install --no-interaction --no-progress --prefer-dist
)

migrate_workspace_database() (
    # A libpq service can send the empty-database check to a different database than Artisan seeds.
    unset PGSERVICE PGHOSTADDR
    export PGHOST PGPORT PGUSER PGPASSWORD PGDATABASE
    export DB_CONNECTION=pgsql DB_URL='' DB_HOST="$PGHOST" DB_PORT="$PGPORT" DB_DATABASE="$PGDATABASE"
    export DB_USERNAME="$PGUSER" DB_PASSWORD="$PGPASSWORD" APP_CONFIG_CACHE=/nonexistent/relaticle-setup.php
    export APP_ENV=local CACHE_STORE=array QUEUE_CONNECTION=sync BROADCAST_CONNECTION=null MAIL_MAILER=log STRIPE_SECRET=''

    # The showcase seeder deletes existing records. Only seed a pristine database, with its own
    # conversation IDs: every Mac checkout uses the same Reverb server.
    local pristine has_users pending="storage/framework/$PGDATABASE.seeding"
    pristine=$(psql -XAtc "SELECT NOT EXISTS (SELECT FROM pg_tables WHERE schemaname = 'public')")
    php artisan migrate --force --no-interaction
    if [[ "$pristine" == t ]]; then
        touch "$pending"
        BCRYPT_ROUNDS=4 LOGO_FINDER_KEY='' php artisan db:seed --force --no-interaction
        rm "$pending"
    elif [[ -f "$pending" ]]; then
        echo "✗ Seeding $PGDATABASE was interrupted. Check the data and finish seeding manually before removing $pending." >&2
        exit 1
    fi
    has_users=$(psql -XAtc 'SELECT EXISTS (SELECT FROM users)')
    if [[ "$has_users" != t ]]; then
        echo '✗ Existing database has no users. Check your data before running php artisan db:seed manually.' >&2
        exit 1
    fi
)
