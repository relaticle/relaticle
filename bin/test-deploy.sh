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
    echo "${*:2}" >> calls
    case "$2" in
        deploy:check)
            case "${FAIL_CHECK:-}" in
                empty) return 0 ;;
                timeout) return 124 ;;
                error) echo 'Ready: invalid'; return 1 ;;
                paused) [[ ${3:-} != --paused ]] || return 1 ;;
                restart) [[ ${3:-} != --release=* ]] || return 1 ;;
                recovery) [[ ${3:-} != --since=* ]] || return 1 ;;
                draining) if [[ ${3:-} == --draining && ! -e retry ]]; then touch retry; return 75; fi ;;
            esac
            echo 'Ready: 12 workers, 2048 MiB available'
            ;;
        schedule:pause) touch paused ;;
        schedule:resume) rm -f paused ;;
        horizon:terminate) echo $(( $(cat pid) + 1 )) > pid ;;
        horizon:pause) touch held ;;
        horizon:continue) rm -f held ;;
        down) test -f held && test -f paused && touch down ;;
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
printf '#!/bin/bash\nartisan "$@"\n' > bin/fake-php
printf '#!/bin/bash\nexit 0\n' > bin/sleep
echo 123 > pid
cat > bin/ps <<'SH'
#!/bin/bash
echo '1 0 init'
echo '2 1 other'
if [[ ! -f stopped ]]; then
    echo "$(cat pid) ${MASTER_PARENT:-2} php artisan horizon"
    echo "231 $(cat pid) php artisan horizon:supervisor"
    echo '232 231 php artisan horizon:work redis'
fi
if [[ -n ${ORPHAN:-} ]]; then echo '234 1 php artisan horizon:work redis'; fi
SH
cat > bin/supervisorctl <<'SH'
#!/bin/bash
[[ $1 == -c && $2 == /etc/relaticle-horizon.conf ]] || exit 1
shift 2
case "$*" in
    'pid horizon') cat pid ;;
    'stop horizon') test -f down && touch stopped ;;
    'status horizon')
        test -f stopped && test -z "${NO_STOP_STATUS:-}" && echo 'horizon STOPPED'
        exit 3 ;;
    *) exit 1 ;;
esac
SH
chmod +x bin/fake-php bin/ps bin/supervisorctl bin/sleep
export PATH="$site/bin:$PATH" PHP=fake-php PNPM=frontend PHP_FPM='' BRANCH=main COMPOSER_BIN=composer ASSET=new

for failure in empty timeout error; do
    if FAIL_CHECK=$failure bash bin/deploy.sh force; then exit 1; fi
    test ! -e migrated
    test ! -e storage/framework/deploy-build
done
if MASTER_PARENT=1 bash bin/deploy.sh maintenance; then exit 1; fi
test ! -e down
test ! -e paused
if FAIL_CHECK=paused bash bin/deploy.sh maintenance; then exit 1; fi
test ! -e down
test ! -e paused
test ! -e held
test ! -e stopped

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

if ASSET=next FAIL_CHECK=restart bash bin/deploy.sh force; then exit 1; fi
test -f paused
test ! -e storage/framework/deployed-commit
if ASSET=next FAIL_CHECK=recovery bash bin/deploy.sh force; then exit 1; fi
test ! -e storage/framework/deployed-commit
test ! -e paused

if ORPHAN=1 bash bin/deploy.sh maintenance; then exit 1; fi
test ! -e down
if NO_STOP_STATUS=1 bash bin/deploy.sh maintenance; then exit 1; fi
test -f down
test -f paused
rm stopped down paused held
: > calls
FAIL_CHECK=draining bash bin/deploy.sh maintenance
test -f retry
test -f stopped
test -f paused
test -f down
grep -E '^(schedule:pause|horizon:pause|deploy:check --|down)' calls | cut -d' ' -f1,2 | diff -u - <(printf '%s\n' \
    'deploy:check --no-ansi' \
    'schedule:pause' 'deploy:check --draining' 'deploy:check --draining' 'horizon:pause' 'deploy:check --paused' 'down' 'deploy:check --stopped')
