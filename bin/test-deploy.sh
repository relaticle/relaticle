#!/usr/bin/env bash
set -euo pipefail

site=$(mktemp -d)
trap 'rm -rf "$site"' EXIT
mkdir -p "$site"/{bin,storage/framework/cache,bootstrap/cache,public/build/assets,vendor}
cp bin/deploy.sh "$site/bin/"
cd "$site"
touch artisan bin/fetch-production-secrets.sh .env
cat > composer.json <<'JSON'
{
    "autoload": {"files": ["boot.php"]},
    "scripts": {"post-autoload-dump": ["@php vendor/autoload.php", "test -d \"$VIEW_COMPILED_PATH\""]}
}
JSON
echo '<?php' > boot.php
echo '{"old":{"file":"assets/old.js"}}' > public/build/manifest.json
touch public/build/assets/old.js
git init -q -b main
git add bin artisan composer.json boot.php
git -c user.name=Test -c user.email=test@example.org commit -qm fixture
git remote add origin .

artisan() {
    case "$2" in
        migrate) grep -Fq "$ASSET.js" public/build/manifest.json && touch migrated ;;
        billing:reconcile-subscription-payments)
            [[ -f migrated && ! -e prepared && -n ${APP_CONFIG_CACHE:-} && ! -e $APP_CONFIG_CACHE ]] || return 1
            [[ $3 == --prepare && $4 == --force && -z ${FAIL_PAYMENTS:-} ]] || return 1
            touch prepared
            ;;
        optimize) test -f prepared && echo "$VIEW_COMPILED_PATH" > bootstrap/cache/config.php ;;
    esac
}

frontend() {
    case "$2" in
        --frozen-lockfile) touch installed ;;
        vite)
            [[ -z ${FAIL_BUILD:-} ]] || return 1
            mkdir -p "$5/assets"
            printf '{"%s":{"file":"assets/%s.js"}}' "$ASSET" "$ASSET" > "$5/manifest.json"
            touch "$5/assets/$ASSET.js"
            ;;
        node)
            test -f installed || return 1
            mkdir -p "$4"
            echo index > "$4/pagefind.js"
            ;;
    esac
}
export -f artisan frontend
export PHP=artisan PNPM=frontend PHP_FPM='' BRANCH=main COMPOSER_BIN=composer ASSET=new

if FAIL_BUILD=1 bash bin/deploy.sh; then exit 1; fi
test ! -L vendor
test ! -e storage/framework/deploy-build/.env
grep -q old.js public/build/manifest.json

composer dump-autoload --no-scripts
if VENDOR_PREPARED=1 FAIL_PAYMENTS=1 bash bin/deploy.sh release; then exit 1; fi
test ! -e bootstrap/cache/config.php
test ! -e prepared
VENDOR_PREPARED=1 bash bin/deploy.sh release
test ! -L vendor
rm installed

bash bin/deploy.sh force
first=$(readlink vendor)
views=$(cat bootstrap/cache/config.php)
touch "$first/worker" "$views/worker"
touch -d '1 day ago' "$first" "$views"
bash bin/deploy.sh
test "$(readlink vendor)" = "$first"
bash bin/deploy.sh force
test "$(readlink vendor)" != "$first"
test "$(cat bootstrap/cache/config.php)" != "$views"
test -f public/build/assets/old.js
grep -q old.js public/build/manifest.json

echo 'VITE_VERSION=next' > .env
ASSET=next bash bin/deploy.sh
test -f "$first/worker"
test -f "$views/worker"
test ! -e public/build/assets/old.js
test -f public/build/assets/new.js
test -f public/build/assets/next.js
grep -q new.js public/build/manifest.json
test -s public/pagefind/pagefind.js
test ! -e storage/framework/deploy.schedule-paused

touch -d '1 day ago' "$first" "$views"
ASSET=next bash bin/deploy.sh force
test ! -e "$first"
test ! -e "$views"
test -s vendor/autoload.php
