#!/usr/bin/env bash
# Provisions a Git worktree of Relaticle on a Mac with Herd, such as the
# ~/Herd/relaticle-<name> worktrees Amp creates: Herd site, .env rewrites, a
# testing database, dependencies, a frontend build and the portal services.
# Run from the worktree root. Safe to re-run. Amp orbs use .agents/setup
# instead, and .amp/plugins/worktree-setup.ts runs this script in every new
# worktree.
#
# The dev database (relaticle_app) and Redis stay shared across worktrees, so
# never run `cache:clear` or `optimize:clear` on the Mac: both flush the Redis
# database every checkout uses.
#
# APP_URL and SESSION_DOMAIN point at `<site>.test`, and APP_PANEL_DOMAIN and
# SYSADMIN_DOMAIN are blanked so both panels serve at `<site>.test/app` and
# `/sysadmin`. The copied `*.relaticle.test` values would route to the root.
#
# Setup also records what it provisioned in a manifest outside the worktree
# and installs a LaunchAgent that runs bin/archive-workspace.sh --reap when a
# worktree folder disappears, because "Archive and Remove Worktree" only runs
# `git worktree remove`. A teardown step that fails keeps the manifest, and the
# agent retries it every hour; its log is reaper.log next to the manifests.

set -Eeuo pipefail
on_error() {
    echo "✗ setup failed at line $1: ${BASH_COMMAND%%$'\n'*}" >&2
}
trap 'on_error $LINENO' ERR

if [[ "$(uname -s)" != Darwin ]]; then
    echo "✗ this script provisions a Mac with Herd; orbs run .agents/setup" >&2
    exit 1
fi

if [[ ! -f artisan ]]; then
    echo "✗ run from the worktree root (artisan not found)" >&2
    exit 1
fi

# A login shell finds Homebrew PHP first, which has no Redis extension.
HERD_BIN="$HOME/Library/Application Support/Herd/bin"
export PATH="$HERD_BIN:$PATH"
if ! grep -qx redis <<<"$(php -m)"; then
    echo "✗ $(command -v php) has no Redis extension; Herd's PHP must come first on PATH" >&2
    exit 1
fi

STARTED=$SECONDS
step() {
    echo "→ $1 (${SECONDS}s)"
}

# herd-horizon restarts Horizon through watchexec when PHP changes (bin/workspace-queue.sh).
if ! command -v watchexec >/dev/null 2>&1; then
    step "Installing watchexec"
    /opt/homebrew/bin/brew install watchexec
fi

if ! command -v amp >/dev/null 2>&1; then
    echo "✗ the amp CLI is not on PATH; setup needs it to start the portal services" >&2
    exit 1
fi

# A portal belongs to the thread in AMP_THREAD_ID, and only that thread's Portal tab lists it.
if [[ -z "${AMP_THREAD_ID:-}" ]]; then
    echo "✗ AMP_THREAD_ID is not set: run setup from an Amp thread so its Portal tab gets the app" >&2
    exit 1
fi

FOLDER="$(basename "$PWD")"
ROOT="$(dirname "$(git rev-parse --path-format=absolute --git-common-dir)")"
STATE_DIR="${RELATICLE_STATE_DIR:-${XDG_STATE_HOME:-$HOME/.local/state}/relaticle-worktrees}"

echo "→ Provisioning worktree '${FOLDER}' (root: ${ROOT})"

# Setup and teardown share this lock until the site is claimed, so a reap never removes a site
# that setup is claiming and two setups never pick the same name.
mkdir -p "$STATE_DIR"
chmod 700 "$STATE_DIR"
exec 9>>"$STATE_DIR/lifecycle.lock"
lockf -s -t 900 9

if [[ ! -f .env ]]; then
    cp "$ROOT/.env" .env
fi

env_value() {
    sed -n "s/^$2=//p" "$1" | tail -1 | sed -e 's/^"//' -e 's/"$//'
}

HERD_SITES="$HOME/Library/Application Support/Herd/config/valet/Sites"

# The Sites symlinks are what `herd link` writes and `herd links` lists; reading them directly
# never mistakes a failed `herd` call for a free name.
site_is_linked() {
    [[ -L "$HERD_SITES/$1" ]]
}

site_points_here() {
    [[ "$HERD_SITES/$1" -ef "$PWD" ]]
}

# A worktree deleted without teardown leaves its site symlink dangling.
for candidate in "$(env_value .env WORKSPACE_SITE_NAME)" "$FOLDER" "$(basename "$ROOT")-$FOLDER"; do
    if [[ -n "$candidate" && -L "$HERD_SITES/$candidate" && ! -e "$HERD_SITES/$candidate" ]]; then
        echo "→ Removing stale site link '${candidate}'"
        rm "$HERD_SITES/$candidate"
    fi
done

# Herd writes no certificate for a name past 64 characters, and nginx then
# refuses to start for every site, so a long worktree name is shortened.
shorten() {
    if ((${#1} > 55)); then
        echo "${1:0:48}-$(printf '%s' "$1" | shasum | cut -c1-6)"
    else
        echo "$1"
    fi
}

lower() {
    tr '[:upper:]' '[:lower:]' <<<"$1"
}

SITE_NAME="$(env_value .env WORKSPACE_SITE_NAME)"
if [[ -z "$SITE_NAME" ]] || ! site_points_here "$SITE_NAME"; then
    SITE_NAME="$(shorten "$(lower "$FOLDER")")"
    if site_is_linked "$SITE_NAME" && ! site_points_here "$SITE_NAME"; then
        SITE_NAME="$(shorten "$(lower "$(basename "$ROOT")-$FOLDER")")"
    fi
fi

# The name becomes a hostname, a file name, a database name and a Redis key pattern.
if [[ ! "$SITE_NAME" =~ ^[a-z0-9]([a-z0-9-]*[a-z0-9])?$ ]]; then
    echo "✗ '${SITE_NAME}' is not a valid site name: use lowercase letters, digits and hyphens" >&2
    exit 1
fi

if site_is_linked "$SITE_NAME" && ! site_points_here "$SITE_NAME"; then
    echo "✗ Herd site '${SITE_NAME}' already belongs to another directory" >&2
    exit 1
fi

MANIFEST="$STATE_DIR/${SITE_NAME}.env"
if [[ -f "$MANIFEST" ]]; then
    OWNER="$(source "$MANIFEST" && echo "$WORKTREE")"
    if [[ ! "$OWNER" -ef "$PWD" ]]; then
        if [[ -e "$OWNER/.git" ]]; then
            echo "✗ ${MANIFEST} belongs to ${OWNER}" >&2
            exit 1
        fi
        step "Tearing down ${OWNER}, which left the name ${SITE_NAME} behind"
        REAP_LOCKED=1 RELATICLE_STATE_DIR="$STATE_DIR" bash bin/archive-workspace.sh --reap
    fi
fi

sed -i '' "/^WORKSPACE_SITE_NAME=/d" .env
echo "WORKSPACE_SITE_NAME=${SITE_NAME}" >>.env

# An earlier setup's name stays, so a rerun never strands a database. A new name keeps a path hash
# that starts with a letter: no other worktree's name can then look like this one's `_test_N` clone,
# and Laravel's clone suffix still fits PostgreSQL's 63 bytes.
TEST_DB="$(env_value .env.testing DB_DATABASE)"
if [[ ! "$TEST_DB" =~ ^relaticle_testing_[a-z0-9_]+$ ]]; then
    TEST_DB="relaticle_testing_$(tr '-' '_' <<<"${SITE_NAME:0:29}")_h$(printf '%s' "$PWD" | shasum | cut -c1-6)"
fi

step "Teardown manifest in ${STATE_DIR}"
REDIS_DB_VALUE="$(env_value .env REDIS_DB)"
REDIS_CACHE_DB_VALUE="$(env_value .env REDIS_CACHE_DB)"
(
    umask 077
    {
        printf 'WORKTREE=%q\nSITE_NAME=%q\nTEST_DB=%q\n' "$PWD" "$SITE_NAME" "$TEST_DB"
        for key in DB_HOST DB_PORT DB_USERNAME DB_PASSWORD; do
            printf '%s=%q\n' "$key" "$(env_value .env.testing "$key")"
        done
        for key in REDIS_HOST REDIS_PORT REDIS_PASSWORD; do
            printf '%s=%q\n' "$key" "$(env_value .env "$key")"
        done
        # config/database.php defaults: 0 for the default connection, 1 for the cache.
        printf 'REDIS_DBS=%q\n' "$(printf '%s\n' "${REDIS_DB_VALUE:-0}" "${REDIS_CACHE_DB_VALUE:-1}" | sort -u | xargs)"
    } >"$MANIFEST.tmp"
)
mv "$MANIFEST.tmp" "$MANIFEST"
chmod 600 "$STATE_DIR"/*.env
cp bin/archive-workspace.sh "$STATE_DIR/archive-workspace.sh.tmp"
mv "$STATE_DIR/archive-workspace.sh.tmp" "$STATE_DIR/archive-workspace.sh"

step "Worktree reaper LaunchAgent"
REAPER_LABEL=com.relaticle.worktree-reaper
REAPER_PLIST="$HOME/Library/LaunchAgents/${REAPER_LABEL}.plist"
WATCHED="$(for manifest in "$STATE_DIR"/*.env; do (source "$manifest" && dirname "$WORKTREE"); done | sort -u)"
xml() {
    sed -e 's/&/\&amp;/g' -e 's/</\&lt;/g' -e 's/>/\&gt;/g' <<<"$1"
}
mkdir -p "$(dirname "$REAPER_PLIST")"
REAPER_TMP="$(mktemp "$REAPER_PLIST.XXXXXX")"
{
    cat <<PLIST
<?xml version="1.0" encoding="UTF-8"?>
<!DOCTYPE plist PUBLIC "-//Apple//DTD PLIST 1.0//EN" "http://www.apple.com/DTDs/PropertyList-1.0.dtd">
<plist version="1.0">
<dict>
	<key>Label</key>
	<string>${REAPER_LABEL}</string>
	<key>ProgramArguments</key>
	<array>
		<string>/bin/bash</string>
		<string>$(xml "$STATE_DIR")/archive-workspace.sh</string>
		<string>--reap</string>
	</array>
	<key>EnvironmentVariables</key>
	<dict>
		<key>PATH</key>
		<string>$(xml "${HERD_BIN}:${HOME}/.local/bin"):/opt/homebrew/bin:/usr/bin:/bin:/usr/sbin:/sbin</string>
		<key>RELATICLE_STATE_DIR</key>
		<string>$(xml "$STATE_DIR")</string>
	</dict>
	<key>WatchPaths</key>
	<array>
PLIST
    while IFS= read -r folder; do
        echo "		<string>$(xml "$folder")</string>"
    done <<<"$WATCHED"
    cat <<PLIST
	</array>
	<key>StartInterval</key>
	<integer>3600</integer>
	<key>RunAtLoad</key>
	<true/>
	<key>ProcessType</key>
	<string>Background</string>
	<key>StandardOutPath</key>
	<string>$(xml "$STATE_DIR")/reaper.log</string>
	<key>StandardErrorPath</key>
	<string>$(xml "$STATE_DIR")/reaper.log</string>
</dict>
</plist>
PLIST
} >"$REAPER_TMP"
plutil -lint -s "$REAPER_TMP"
# Holding the lock here means a bootout never interrupts a reap in progress.
if ! cmp -s "$REAPER_TMP" "$REAPER_PLIST" || ! launchctl print "gui/$(id -u)/${REAPER_LABEL}" >/dev/null 2>&1; then
    mv "$REAPER_TMP" "$REAPER_PLIST"
    launchctl bootout "gui/$(id -u)/${REAPER_LABEL}" 9>&- 2>/dev/null || true
    # A bootstrap right after a bootout can race launchd; an agent that is loaded is what counts.
    launchctl bootstrap "gui/$(id -u)" "$REAPER_PLIST" 9>&- 2>/dev/null ||
        launchctl print "gui/$(id -u)/${REAPER_LABEL}" >/dev/null
else
    rm "$REAPER_TMP"
fi

# `herd link` only adds this symlink, then runs `artisan boost:update` whenever vendor/ exists,
# which rewrites tracked guideline files and blocks "Archive and Remove Worktree".
step "Herd site ${SITE_NAME}.test"
if ! site_points_here "$SITE_NAME"; then
    ln -s "$PWD" "$HERD_SITES/$SITE_NAME"
fi
# `herd secure` restarts nginx through the Herd app over AppleScript, which can wait forever on a prompt.
if ! perl -e 'alarm shift; exec @ARGV' 120 herd secure "$SITE_NAME" 9>&-; then
    echo "✗ herd secure ${SITE_NAME} failed or hung for 120s; open Herd and check for a permission prompt" >&2
    exit 1
fi
exec 9>&-

step "Pointing .env at ${SITE_NAME}.test"
sed -i '' "s|^APP_URL=.*|APP_URL=https://${SITE_NAME}.test|" .env
sed -i '' "s|^SESSION_DOMAIN=.*|SESSION_DOMAIN=.${SITE_NAME}.test|" .env
sed -i '' "s|^APP_PANEL_DOMAIN=.*|APP_PANEL_DOMAIN=|" .env
sed -i '' "s|^SYSADMIN_DOMAIN=.*|SYSADMIN_DOMAIN=|" .env

# All checkouts share one local Redis. Without per-worktree prefixes, another
# worktree's Horizon runs this worktree's jobs with its own code, and cache
# entries leak across branches.
step "Isolating Redis keys for ${SITE_NAME}"
sed -i '' "/^REDIS_PREFIX=/d; /^CACHE_PREFIX=/d; /^HORIZON_PREFIX=/d" .env
{
    echo "REDIS_PREFIX=${SITE_NAME}_database_"
    echo "CACHE_PREFIX=${SITE_NAME}_cache_"
    echo "HORIZON_PREFIX=${SITE_NAME}_horizon:"
} >>.env

# Each worktree gets its own testing database: two suites sharing one database
# deadlock, and a migration on one branch breaks the other's schema mid-run.
# phpunit.xml omits DB_DATABASE so this .env.testing value wins; skip-worktree
# keeps the tracked file's rewrite out of every diff.
step "Testing database ${TEST_DB}"
sed -i '' "s|^DB_DATABASE=.*|DB_DATABASE=${TEST_DB}|" .env.testing
git update-index --skip-worktree .env.testing
create_database() {
    local env_file="$1"
    SETUP_DB="$(env_value "$env_file" DB_DATABASE)" \
        SETUP_DB_HOST="$(env_value "$env_file" DB_HOST)" \
        SETUP_DB_PORT="$(env_value "$env_file" DB_PORT)" \
        SETUP_DB_USER="$(env_value "$env_file" DB_USERNAME)" \
        SETUP_DB_PASSWORD="$(env_value "$env_file" DB_PASSWORD)" \
        php <<'PHP'
<?php

declare(strict_types=1);

set_exception_handler(function (Throwable $e): void {
    fwrite(STDERR, '✗ '.$e->getMessage()."\n");
    exit(1);
});

$db = getenv('SETUP_DB');
if ($db === false || $db === '' || preg_match('/[^A-Za-z0-9_]/', $db) === 1) {
    fwrite(STDERR, "✗ invalid database name\n");
    exit(1);
}

$pdo = new PDO(
    sprintf(
        'pgsql:host=%s;port=%s;dbname=postgres',
        getenv('SETUP_DB_HOST') ?: '127.0.0.1',
        getenv('SETUP_DB_PORT') ?: '5432',
    ),
    getenv('SETUP_DB_USER') ?: 'postgres',
    (string) getenv('SETUP_DB_PASSWORD'),
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION],
);

$exists = $pdo->query('SELECT 1 FROM pg_database WHERE datname = '.$pdo->quote($db))->fetchColumn();
if ($exists !== false) {
    exit(0);
}

$pdo->exec(sprintf('CREATE DATABASE "%s"', $db));
echo 'created';
PHP
}

create_database .env.testing >/dev/null

# DB_URL overrides DB_DATABASE (config/database.php), so the database below would not be the app's.
if [[ -n "$(env_value .env DB_URL)" ]]; then
    echo "✗ .env sets DB_URL; setup checks and builds the dev database from DB_DATABASE only" >&2
    exit 1
fi
DEV_DB_CREATED="$(create_database .env)"

step "PHP dependencies (vendor cloned from the root checkout)"
if [[ ! -e vendor && -d "$ROOT/vendor" ]] && [[ ! "$ROOT" -ef "$PWD" ]]; then
    cp -Rc "$ROOT/vendor" vendor 2>/dev/null || cp -R "$ROOT/vendor" vendor
fi
composer install --no-interaction --prefer-dist

step "JS dependencies"
PNPM_VERSION="$(node -p "require('./package.json').packageManager.split('@').pop()")"
CI=true npx --yes "pnpm@${PNPM_VERSION}" install --frozen-lockfile --prefer-offline

# Tokens must verify across every checkout because the dev database is shared:
# copy the root's keys instead of minting fresh ones.
if [[ ! -f storage/oauth-private.key ]]; then
    cp "$ROOT/storage/oauth-private.key" "$ROOT/storage/oauth-public.key" storage/ 2>/dev/null ||
        php artisan passport:keys --no-interaction
fi

[[ -e public/storage ]] || php artisan storage:link

# Branch migrations never run against the shared dev database: they would break every other
# checkout. A dev database that did not exist yet is this checkout's to build.
if [[ "$DEV_DB_CREATED" == created ]]; then
    step "Created $(env_value .env DB_DATABASE): migrating and seeding"
    php artisan migrate --force --no-interaction
    php artisan db:seed --force --no-interaction
fi

step "Building frontend assets"
npx --yes "pnpm@${PNPM_VERSION}" run build

# Runners never run .agents/setup and start no service on their own, and the Portal tab lists only
# services that have started once, so a new worktree's tab stays "Portal unavailable" without this.
step "Portal services (herd-web, herd-horizon)"
amp orb services ensure

echo "✓ Worktree ready in $((SECONDS - STARTED))s: https://${SITE_NAME}.test (app panel at /app, sysadmin at /sysadmin)"
