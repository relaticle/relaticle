#!/usr/bin/env bash
# Deploys the in-place Forge site. The deploy script in Forge is these two lines:
#
#   export PATH="$HOME/.local/bin:$PATH" COREPACK_ENABLE_DOWNLOAD_PROMPT=0
#   cd $FORGE_SITE_PATH && PHP=$FORGE_PHP PHP_FPM=$FORGE_PHP_FPM COMPOSER_BIN="$FORGE_COMPOSER" BRANCH=$FORGE_SITE_BRANCH bash bin/deploy.sh
#
# `bash bin/deploy.sh force` redeploys the live commit.
# `bash bin/deploy.sh maintenance` leaves the site down and Horizon stopped for the final copy.

set -euo pipefail

PHP="${PHP:-php}"
PHP_FPM="${PHP_FPM:-}"
# Composer reads an exported COMPOSER as the path to composer.json.
COMPOSER_BIN="${COMPOSER_BIN:-composer}"
PNPM="${PNPM:-pnpm}"
BRANCH="${BRANCH:-main}"

DEPLOYED_COMMIT_FILE="storage/framework/deployed-commit"
LOCK_FILE="storage/framework/deploy.lock"
DEPLOY_WINDOW_FILE="storage/framework/deploy.window"
DEPLOY_WINDOWS_LOG="storage/framework/deploy.windows"
BUILD_DIR="storage/framework/deploy-build"
ASSETS_STAGED_DIR="storage/framework/cache/vite-next"
ASSETS_PUBLISHED_DIR="storage/framework/cache/vite-published"
SCHEDULE_PAUSED_FILE="storage/framework/deploy.schedule-paused"
PAYMENTS_READY_FILE="storage/framework/subscription-payments-ready"
COMPILED_VIEWS_ROOT="storage/framework/views"
LOCK_WAIT_SECONDS=60

# The audit scan ignores secret reads inside a window. It reads the finished ones from the log, because it runs every 5 minutes.
open_deploy_window() {
    if [[ "${1:-}" == "fresh" || ! -f "$DEPLOY_WINDOW_FILE" ]]; then
        date +%s > "$DEPLOY_WINDOW_FILE"
    fi

    trap 'close_deploy_window' EXIT
}

# shellcheck disable=SC2329
close_deploy_window() {
    rm -f "$BUILD_DIR/.env"
    local start
    start="$(cat "$DEPLOY_WINDOW_FILE" 2>/dev/null || true)"

    if [[ -n "$start" ]]; then
        echo "$start $(date +%s)" >> "$DEPLOY_WINDOWS_LOG"
        tail -n 50 "$DEPLOY_WINDOWS_LOG" > "$DEPLOY_WINDOWS_LOG.tmp" && mv "$DEPLOY_WINDOWS_LOG.tmp" "$DEPLOY_WINDOWS_LOG"
    fi

    rm -f "$DEPLOY_WINDOW_FILE"
}

lock_site() {
    exec 9>"$LOCK_FILE"

    if ! flock -w "$LOCK_WAIT_SECONDS" 9; then
        echo "✗ another deploy held the lock for ${LOCK_WAIT_SECONDS}s" >&2
        exit 1
    fi
}

check() {
    local output status deadline=$((SECONDS + 360))
    while :; do
        status=0
        output=$(timeout -k 3 20 "$PHP" artisan deploy:check "$@" --no-ansi) || status=$?
        echo "$output"
        # Only a draining queue or a pending heartbeat can request another check.
        if (( status != 75 || SECONDS >= deadline )); then break; fi
        sleep 2
    done
    if (( status != 0 )) || ! grep -q '^Ready: .' <<< "$output"; then
        echo "Deployment check failed ($status): $*" >&2
        return 1
    fi
}

processes() {
    timeout -k 3 10 ps -eww -o pid,ppid,args | awk '
        $4 ~ /(^|\/)artisan$/ && $5 ~ /^(horizon(:work|:supervisor)?|schedule:run)$/ { print $1, $2, $5 }
        END { if (NR < 2) exit 1 }'
}

master_pid() {
    awk '$3 == "horizon" { pid = $1; count++; if ($2 == 1) orphan = 1 }
        $3 == "horizon:supervisor" { supervisors[$1] = $2 }
        $3 == "horizon:work" { workers[$1] = $2 }
        END {
            for (s in supervisors) if (supervisors[s] != pid) orphan = 1
            for (w in workers) if (!(workers[w] in supervisors)) orphan = 1
            if (orphan || count != 1) { print "Expected one Horizon master and no orphans" > "/dev/stderr"; exit 1 }
            print pid
        }'
}

restart_horizon() {
    local snapshot old pid deadline=$((SECONDS + 360))
    snapshot=$(processes)
    old=$(master_pid <<< "$snapshot")
    timeout -k 3 20 "$PHP" artisan horizon:terminate --wait
    # The command only sends TERM. Supervisor starts the replacement after the old master exits.
    while :; do
        snapshot=$(processes)
        pid=$(awk '$3 == "horizon" {print $1}' <<< "$snapshot")
        if [[ -n $pid && $pid != "$old" ]] && grep -q ' horizon:work$' <<< "$snapshot"; then break; fi
        (( SECONDS < deadline )) || { echo 'Horizon did not restart' >&2; exit 1; }
        sleep 2
    done
    master_pid <<< "$snapshot" > /dev/null
    # Allow the new supervisors to publish their process counts to Redis.
    sleep 3
    check --release="$1"
}

maintenance() {
    lock_site
    check
    local snapshot pid deadline
    local -a ctl=(supervisorctl -c /etc/relaticle-horizon.conf)
    snapshot=$(processes)
    pid=$(master_pid <<< "$snapshot")
    if [[ $(timeout -k 3 10 "${ctl[@]}" pid horizon) != "$pid" ]]; then
        echo 'The dedicated Supervisor does not own this Horizon master' >&2
        exit 1
    fi

    trap 'resume_schedule' EXIT
    pause_schedule
    deadline=$((SECONDS + 360))
    while :; do
        snapshot=$(processes)
        if ! grep -q ' schedule:run$' <<< "$snapshot"; then break; fi
        (( SECONDS < deadline )) || { echo 'Scheduler still running' >&2; exit 1; }
        sleep 2
    done
    check --draining
    trap 'timeout -k 3 15 "$PHP" artisan horizon:continue && resume_schedule' EXIT
    timeout -k 3 15 "$PHP" artisan horizon:pause
    # Horizon publishes the pause on the next master and supervisor loops.
    sleep 3
    check --paused

    # A timeout after this point can mean the site is already down. Never restart producers on an unknown outcome.
    trap - EXIT
    timeout -k 3 20 "$PHP" artisan down
    timeout -k 3 420 "${ctl[@]}" stop horizon
    # supervisorctl returns 3 for a stopped program, including other non-running states.
    local status=0 response
    response=$(timeout -k 3 10 "${ctl[@]}" status horizon) || status=$?
    if (( status != 3 )) || ! awk '$1 == "horizon" && $2 == "STOPPED" {ok=1} END {exit !ok}' <<< "$response"; then
        echo "Cannot confirm Horizon stopped: $response" >&2
        exit 1
    fi
    snapshot=$(processes)
    [[ -z $snapshot ]] || { echo "Processes still running: $snapshot" >&2; exit 1; }
    check --stopped
    echo 'Stopped Horizon. Keep it stopped until rollback or retirement.'
}

fetch() {
    lock_site
    processes | master_pid > /dev/null
    check
    open_deploy_window fresh

    # A changed .env changes deployed_state, so a settings-only change still releases.
    bash bin/fetch-production-secrets.sh

    git fetch --quiet origin "$BRANCH"

    local target
    target="$(git rev-parse FETCH_HEAD)"

    # A merge and its release each trigger a deploy, so the second usually finds its commit live.
    if [[ "$1" != force && -f "$DEPLOYED_COMMIT_FILE" && "$(cat "$DEPLOYED_COMMIT_FILE")" == "$(deployed_state "$target")" ]]; then
        echo "✓ ${target:0:9} is already live"
        exit 0
    fi

    echo "→ Deploying ${target:0:9}"

    prepare_build "$target"
    check
    pause_schedule
    rm -f "$DEPLOYED_COMMIT_FILE"
    publish_assets

    # scribe:generate rewrites a tracked view on every deploy, which a pull refuses to overwrite.
    git reset --quiet --hard "$target"
    swap_vendor "$target"

    # Re-executed so the release phase comes from the commit being deployed.
    VENDOR_PREPARED=1 exec bash bin/deploy.sh release
}

prepare_build() {
    rm -rf "$BUILD_DIR"
    mkdir -p "$BUILD_DIR/vendor"
    git archive "$1" | tar -x -C "$BUILD_DIR"
    cp -a vendor/. "$BUILD_DIR/vendor/"

    $COMPOSER_BIN install --working-dir="$BUILD_DIR" --no-dev --no-interaction --prefer-dist --optimize-autoloader --no-scripts
    ln -s "$PWD/.env" "$BUILD_DIR/.env"
    stage_assets "$BUILD_DIR"
}

# Composer resolves app paths from the real vendor parent. Keep every build beside vendor, even on a retry.
swap_vendor() {
    local release_dir
    release_dir=$(mktemp -d "vendor-release-${1:0:12}.XXXXXXXX")
    mv -T "$BUILD_DIR/vendor" "$release_dir"
    touch vendor "$release_dir"
    ln -sfn "$release_dir" vendor.next
    if [[ -L vendor ]]; then
        local previous
        previous=$(readlink vendor)
        touch -c "$COMPILED_VIEWS_ROOT/${previous#vendor-}"
        mv -T vendor.next vendor
    else
        # Only the first conversion needs two renames. Restore the directory if the second fails.
        touch -c "$COMPILED_VIEWS_ROOT"/release-*
        mv -T vendor vendor-release-legacy
        mv -T vendor.next vendor || { mv vendor-release-legacy vendor; return 1; }
    fi
}

pause_schedule() {
    touch "$SCHEDULE_PAUSED_FILE"
    timeout -k 3 15 "$PHP" artisan schedule:pause
}

resume_schedule() {
    if [[ ! -f "$SCHEDULE_PAUSED_FILE" ]]; then
        return
    fi

    if timeout -k 3 15 "$PHP" artisan schedule:resume; then
        rm -f "$SCHEDULE_PAUSED_FILE"
    else
        echo "✗ the scheduler is still paused: run php artisan schedule:resume" >&2
        return 1
    fi
}

release() {
    local commit release asset_tree

    # fetch re-executes into this phase, which drops its trap, so the window carries over and closes here.
    open_deploy_window
    commit="$(git rev-parse HEAD)"

    if [[ -L vendor ]]; then
        release=$(readlink vendor)
        asset_tree="$BUILD_DIR"
    else
        # The old fetch phase installs a real directory and leaves the assets to this phase.
        release="release-${commit:0:12}"
        asset_tree=.
        stage_assets .
        publish_assets
        touch -c "$COMPILED_VIEWS_ROOT"/release-*
    fi

    # Filament runs view:clear during post-autoload-dump. Point it away from workers' compiled views first.
    export VIEW_COMPILED_PATH="$PWD/$COMPILED_VIEWS_ROOT/${release#vendor-}"
    mkdir -p "$VIEW_COMPILED_PATH"
    $COMPOSER_BIN run-script post-autoload-dump --no-interaction
    $PHP artisan migrate --force

    # Only the first release needs Stripe history. The live config cache predates complimentary grants.
    if [[ ! -f "$PAYMENTS_READY_FILE" ]]; then
        APP_CONFIG_CACHE=storage/framework/deploy-config-uncached.php \
            $PHP artisan billing:reconcile-subscription-payments --prepare --force --no-interaction
    fi

    # config:cache stores the release and the views folder. Until PHP-FPM reloads, it keeps the old classes in
    # opcache, so it must keep the old compiled views too instead of recompiling templates the checkout changed.
    ( umask 077; SENTRY_RELEASE="$commit" VIEW_CHECK_CACHE_TIMESTAMPS=false $PHP artisan optimize )
    chmod 600 bootstrap/cache/config.php

    # PHP-FPM serves the previous code from opcache until this reload.
    reload_fpm
    touch "$PAYMENTS_READY_FILE"
    retain_assets

    restart_horizon "$commit"
    $PHP artisan reverb:restart
    local since
    since=$(date +%s)
    resume_schedule
    timeout -k 3 15 "$PHP" artisan health:queue-check-heartbeat

    generate_api_docs
    build_docs_search "$asset_tree"
    $PHP artisan app:generate-sitemap

    check --since="$since"
    prune_previous_release

    deployed_state "$commit" > "$DEPLOYED_COMMIT_FILE"

    echo "✓ Deployed ${commit:0:9}"
    [[ -z "${search_failed:-}" ]] || { echo "✗ deployed, but the docs search index is stale: rerun with bash bin/deploy.sh force" >&2; exit 1; }
}

# Retirement starts at the swap, not the build. Horizon jobs can outlive several rapid deploys.
prune_previous_release() {
    rm -rf vendor-previous "$BUILD_DIR"
    find . -maxdepth 1 -type d -name 'vendor-release-*' ! -samefile vendor/ -mmin +10 -exec rm -rf {} +
    find "$COMPILED_VIEWS_ROOT" -maxdepth 1 -type d -name 'release-*' ! -samefile "$VIEW_COMPILED_PATH" -mmin +10 -exec rm -rf {} +
}

deployed_state() {
    echo "$1 $(cksum < .env)"
}

reload_fpm() {
    if [[ -z "$PHP_FPM" ]]; then
        return
    fi

    (
        flock -w 10 8 || exit 1
        sudo -S service "$PHP_FPM" reload
    ) 8>/tmp/fpmlock
}

generate_api_docs() {
    # Scribe cannot read cached routes, so it is pointed at a cache file that does not exist.
    APP_ROUTES_CACHE=storage/framework/routes-uncached.php $PHP artisan scribe:generate --force
}

stage_assets() {
    local staged="$PWD/$ASSETS_STAGED_DIR"

    rm -rf "$staged"
    ( cd "$1" && $PNPM install --frozen-lockfile && $PNPM exec vite build --outDir "$staged" --emptyOutDir )
    test -s "$staged/manifest.json"
}

# Old views still need renamed entries until PHP-FPM reloads. Merge only the last distinct build.
publish_assets() {
    local staged="$ASSETS_STAGED_DIR" published="$ASSETS_PUBLISHED_DIR"
    local previous="$published/manifest.json"

    mkdir -p public/build
    rsync -a --exclude=/manifest.json "$staged/" public/build/
    if [[ ! -s "$previous" ]] || cmp -s "$staged/manifest.json" "$previous"; then
        previous=public/build/manifest.json
    fi

    node -e '
        const fs = require("fs");
        const [previous, next, out] = process.argv.slice(1);
        const read = (file) => JSON.parse(fs.readFileSync(file, "utf8"));
        const old = fs.existsSync(previous) ? read(previous) : {};
        fs.writeFileSync(out, JSON.stringify({...old, ...read(next)}));
    ' "$previous" "$staged/manifest.json" public/build/manifest.json.next
    mv public/build/manifest.json.next public/build/manifest.json
}

# A failed release or a retry must not age out the last good build.
retain_assets() {
    local staged="$ASSETS_STAGED_DIR" published="$ASSETS_PUBLISHED_DIR"
    if [[ -s "$published/manifest.json" ]] && ! cmp -s "$staged/manifest.json" "$published/manifest.json"; then
        rsync -a --delete-after "$staged/assets/" "$published/assets/" public/build/assets/
    fi
    rm -rf "$published"
    mv "$staged" "$published"
}

# The release is already live here, so a failed index keeps the previous one and the deploy finishes, then exits 1.
build_docs_search() {
    local staged=storage/framework/cache/pagefind-next published=storage/framework/cache/pagefind-published

    rm -rf "$staged"

    if ! { $PHP artisan docs:search-records \
        && ( cd "$1" && $PNPM exec node packages/Cloud/bin/build-docs-search.mjs "$OLDPWD/$staged" "$OLDPWD/storage/app/docs-search" ) \
        && test -s "$staged/pagefind.js"; }; then
        echo "✗ the docs search index did not build: public/pagefind keeps the previous one" >&2
        search_failed=1
        rm -rf "$staged"
        return 0
    fi

    # Keep the last build's chunks for open tabs, then let the new files win.
    mkdir -p public/pagefind "$published"
    rsync -a --delete-after "$staged/" "$published/" public/pagefind/
    rsync -a "$staged/" public/pagefind/
    rm -rf "$published"
    mv "$staged" "$published"
}

if [[ ! -f artisan ]]; then
    echo "✗ run from the site root (artisan not found)" >&2
    exit 1
fi

case "${1:-fetch}" in
    fetch|force) fetch "${1:-fetch}" ;;
    maintenance) maintenance ;;
    release) : "${VENDOR_PREPARED:?Run the fetch phase first}"; release ;;
    *)
        echo "✗ unknown phase '${1}'" >&2
        exit 1
        ;;
esac

exit 0
