#!/usr/bin/env bash
# Deploys the in-place Forge site. The deploy script in Forge is these two lines:
#
#   export PATH="$HOME/.local/bin:$PATH" COREPACK_ENABLE_DOWNLOAD_PROMPT=0
#   cd $FORGE_SITE_PATH && PHP=$FORGE_PHP PHP_FPM=$FORGE_PHP_FPM COMPOSER_BIN="$FORGE_COMPOSER" BRANCH=$FORGE_SITE_BRANCH bash bin/deploy.sh
#
# `bash bin/deploy.sh force` redeploys the live commit.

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
VENDOR_BUILD_DIR="storage/framework/deploy-build"
VENDOR_RELEASES_DIR="vendor-releases"
ASSETS_STAGED_DIR="storage/framework/cache/vite-next"
ASSETS_PUBLISHED_DIR="storage/framework/cache/vite-published"
SCHEDULE_PAUSED_FILE="storage/framework/deploy.schedule-paused"
COMPILED_VIEWS_ROOT="storage/framework/views"
LOCK_WAIT_SECONDS=900

# The audit scan ignores secret reads inside a window. It reads the finished ones from the log, because it runs every 5 minutes.
open_deploy_window() {
    if [[ "${1:-}" == "fresh" || ! -f "$DEPLOY_WINDOW_FILE" ]]; then
        date +%s > "$DEPLOY_WINDOW_FILE"
    fi

    trap 'close_deploy_window' EXIT
}

# shellcheck disable=SC2329
close_deploy_window() {
    local start
    start="$(cat "$DEPLOY_WINDOW_FILE" 2>/dev/null || true)"

    if [[ -n "$start" ]]; then
        echo "$start $(date +%s)" >> "$DEPLOY_WINDOWS_LOG"
        tail -n 50 "$DEPLOY_WINDOWS_LOG" > "$DEPLOY_WINDOWS_LOG.tmp" && mv "$DEPLOY_WINDOWS_LOG.tmp" "$DEPLOY_WINDOWS_LOG"
    fi

    rm -f "$DEPLOY_WINDOW_FILE"

    resume_schedule
}

fetch() {
    exec 9>"$LOCK_FILE"

    if ! flock -w "$LOCK_WAIT_SECONDS" 9; then
        echo "✗ another deploy held the lock for ${LOCK_WAIT_SECONDS}s" >&2
        exit 1
    fi

    open_deploy_window fresh

    # A changed .env changes deployed_state, so a settings-only change still releases.
    bash bin/fetch-production-secrets.sh

    git fetch --quiet origin "$BRANCH"

    local target
    target="$(git rev-parse FETCH_HEAD)"

    # A merge and its release each trigger a deploy, so the second usually finds its commit live.
    if [[ -f "$DEPLOYED_COMMIT_FILE" && "$(cat "$DEPLOYED_COMMIT_FILE")" == "$(deployed_state "$target")" ]]; then
        echo "✓ ${target:0:9} is already live"
        exit 0
    fi

    echo "→ Deploying ${target:0:9}"

    build_vendor "$target"
    # Assets build from the same tree before the checkout, so new views never meet the old manifest.
    stage_assets "$VENDOR_BUILD_DIR" "$target"
    pause_schedule

    # scribe:generate rewrites a tracked view on every deploy, which a pull refuses to overwrite.
    git reset --quiet --hard "$target"
    swap_vendor "$target"

    # Re-executed so the release phase comes from the commit being deployed.
    VENDOR_PREPARED=1 exec bash bin/deploy.sh release
}

# Requests and scheduled commands load vendor while composer rewrites it in place, so the next one is built beside it.
build_vendor() {
    rm -rf "$VENDOR_BUILD_DIR"
    mkdir -p "$VENDOR_BUILD_DIR/vendor"
    git archive "$1" | tar -x -C "$VENDOR_BUILD_DIR"
    # The trailing /. copies what vendor points at, not the symlink itself.
    cp -a vendor/. "$VENDOR_BUILD_DIR/vendor/"

    $COMPOSER_BIN install --working-dir="$VENDOR_BUILD_DIR" --no-dev --no-interaction --prefer-dist --optimize-autoloader --no-scripts
}

# vendor is a symlink to one folder per release, swapped in a single rename, so there is never a moment
# without a vendor folder. PHP resolves symlinks in __DIR__, so a worker that booted on the previous
# release keeps loading from its own folder until horizon:terminate replaces it.
swap_vendor() {
    local release_dir="$VENDOR_RELEASES_DIR/${1:0:12}"

    mkdir -p "$VENDOR_RELEASES_DIR"
    rm -rf "$release_dir"
    mv "$VENDOR_BUILD_DIR/vendor" "$release_dir"

    # The first deploy with this script finds a real folder, which a rename cannot replace with a symlink.
    if [[ -d vendor && ! -L vendor ]]; then
        rm -rf "$VENDOR_RELEASES_DIR/legacy"
        mv vendor "$VENDOR_RELEASES_DIR/legacy"
    fi

    ln -sfn "$release_dir" vendor.next
    mv -T vendor.next vendor
}

pause_schedule() {
    touch "$SCHEDULE_PAUSED_FILE"
    $PHP artisan schedule:pause
}

resume_schedule() {
    if [[ ! -f "$SCHEDULE_PAUSED_FILE" ]]; then
        return
    fi

    if $PHP artisan schedule:resume; then
        rm -f "$SCHEDULE_PAUSED_FILE"
    else
        echo "✗ the scheduler is still paused: run php artisan schedule:resume" >&2
    fi
}

release() {
    local commit

    # fetch re-executes into this phase, which drops its trap, so the window carries over and closes here.
    open_deploy_window
    commit="$(git rev-parse HEAD)"

    # A deploy started by a script from before the vendor build has no prepared vendor.
    if [[ "${VENDOR_PREPARED:-}" == "1" ]]; then
        $COMPOSER_BIN run-script post-autoload-dump --no-interaction
    else
        $COMPOSER_BIN install --no-dev --no-interaction --prefer-dist --optimize-autoloader
    fi

    $PHP artisan migrate --force

    # Each release compiles into its own folder: view:cache empties the folder it compiles into, and the
    # running workers still render from the previous one. A fresh folder also avoids laravel/framework#62153.
    local compiled_views="$PWD/$COMPILED_VIEWS_ROOT/release-${commit:0:12}"
    mkdir -p "$compiled_views"

    # config:cache stores the release and the views folder. Until PHP-FPM reloads, it keeps the old classes in
    # opcache, so it must keep the old compiled views too instead of recompiling templates the checkout changed.
    ( umask 077; SENTRY_RELEASE="$commit" VIEW_COMPILED_PATH="$compiled_views" VIEW_CHECK_CACHE_TIMESTAMPS=false $PHP artisan optimize )
    chmod 600 bootstrap/cache/config.php

    # The new views go live at the reload below, so their assets and manifest must already be published.
    # A deploy started by a script from before staged assets builds them after the reload, as it used to.
    local assets_staged=false
    # The commit check keeps a staging folder left by a failed deploy from going live.
    if [[ -s "$ASSETS_STAGED_DIR/manifest.json" && "$(cat "$ASSETS_STAGED_DIR/.commit" 2> /dev/null)" == "$commit" ]]; then
        publish_assets
        assets_staged=true
    fi

    # PHP-FPM serves the previous code from opcache until this reload. Nothing slow may run
    # between the checkout and here, because until then old classes meet new views.
    reload_fpm
    resume_schedule

    $PHP artisan horizon:terminate
    $PHP artisan reverb:restart

    generate_api_docs
    if ! "$assets_staged"; then
        stage_assets . "$commit"
        publish_assets
    fi
    build_docs_search
    $PHP artisan app:generate-sitemap

    prune_previous_release

    deployed_state "$commit" > "$DEPLOYED_COMMIT_FILE"

    echo "✓ Deployed ${commit:0:9}"
    [[ -z "${search_failed:-}" ]] || { echo "✗ deployed, but the docs search index is stale: rerun with bash bin/deploy.sh force" >&2; exit 1; }
}

# Keeps the previous release's compiled views and vendor for workers still finishing a job under the old config.
prune_previous_release() {
    rm -rf vendor-previous "$VENDOR_BUILD_DIR"
    ls -1dt "$COMPILED_VIEWS_ROOT"/release-* 2> /dev/null | tail -n +3 | while read -r folder; do rm -rf "$folder"; done || true

    local live
    live="$(readlink vendor || true)"
    ls -1dt "$VENDOR_RELEASES_DIR"/* 2> /dev/null | tail -n +3 | while read -r folder; do
        [[ "$folder" == "$live" ]] || rm -rf "$folder"
    done || true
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

# Builds commit $2 into the staging folder from the tree in $1. Vite reads .env (RELATICLE_CLOUD, VITE_*), which a git archive lacks.
stage_assets() {
    local tree="$1" commit="$2" staged="$PWD/$ASSETS_STAGED_DIR"

    rm -rf "$staged"
    if [[ "$tree" != "." ]]; then
        ( umask 077; cp .env "$tree/.env" )
    fi

    ( cd "$tree" && $PNPM install --frozen-lockfile && $PNPM exec vite build --outDir "$staged" --emptyOutDir )
    test -s "$staged/manifest.json"
    echo "$commit" > "$staged/.commit"

    if [[ "$tree" != "." ]]; then
        rm -f "$tree/.env"
    fi
}

# Publishes the staged build. The live manifest keeps the last build's entries beside the new ones, so a
# request still on the old code finds its renamed or removed assets until PHP-FPM finishes reloading.
publish_assets() {
    local staged="$ASSETS_STAGED_DIR" published="$ASSETS_PUBLISHED_DIR"
    local last_build=public/build/.last-build-manifest.json
    local prune=false

    [[ -s "$last_build" ]] || cp public/build/manifest.json "$last_build" 2> /dev/null || echo '{}' > "$last_build"

    # Keep the last build's chunks for open tabs. Retry an identical build without aging them out.
    if cmp -s "$published/manifest.json" "$last_build" && ! cmp -s "$staged/manifest.json" "$last_build"; then
        prune=true
    fi

    rsync -a --exclude=/manifest.json --exclude=/.commit "$staged/" public/build/
    node -e '
        const fs = require("fs");
        const [previous, next, out] = process.argv.slice(1);
        const read = (file) => JSON.parse(fs.readFileSync(file, "utf8"));
        fs.writeFileSync(out, JSON.stringify({...read(previous), ...read(next)}));
    ' "$last_build" "$staged/manifest.json" public/build/manifest.json.next
    mv public/build/manifest.json.next public/build/manifest.json
    cp "$staged/manifest.json" "$last_build"

    if "$prune"; then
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
        && $PNPM exec node packages/Cloud/bin/build-docs-search.mjs "$staged" \
        && test -s "$staged/pagefind.js"; }; then
        echo "✗ the docs search index did not build: public/pagefind keeps the previous one" >&2
        search_failed=1
        rm -rf "$staged"
        return 0
    fi

    # Keep the last build's chunks for open tabs, as build_assets does, then let the new files win.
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
    fetch) fetch ;;
    force)
        rm -f "$DEPLOYED_COMMIT_FILE"
        fetch
        ;;
    release) release ;;
    *)
        echo "✗ unknown phase '${1}'" >&2
        exit 1
        ;;
esac

exit 0
