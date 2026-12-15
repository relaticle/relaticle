#!/usr/bin/env bash
# Provisions a Git worktree of Relaticle on a Mac with Herd, such as the
# ~/Herd/relaticle-<name> worktrees Amp creates: Herd site, .env rewrites,
# development and testing databases, dependencies, a frontend build and the portal services.
# Run from the worktree root. Safe to re-run. Amp orbs use .agents/setup
# instead, and .amp/plugins/worktree-setup.ts runs this script in every new
# worktree.
#
# Redis stays shared across worktrees, so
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
COMMON_DIR="$(git rev-parse --path-format=absolute --git-common-dir)"
ROOT="$(dirname "$COMMON_DIR")"
STATE_DIR="${RELATICLE_STATE_DIR:-${XDG_STATE_HOME:-$HOME/.local/state}/relaticle-worktrees}"

if [[ "$ROOT" -ef "$PWD" || ! -f .git ]]; then
    echo "✗ setup requires a linked Git worktree" >&2
    exit 1
fi

# Git can discard the worktree metadata even when a concurrent install prevents folder removal.
git worktree lock --reason "Relaticle setup (PID $$)" .
trap 'wait; git worktree unlock .' EXIT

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

if [[ -n "${DB_URL:-}$(env_value .env DB_URL)$(env_value .env.testing DB_URL)" || "$(env_value .env APP_ENV)" != local ]]; then
    echo "✗ setup needs a local .env without DB_URL" >&2
    exit 1
fi
for key in DB_CONNECTION DB_HOST DB_PORT DB_USERNAME DB_PASSWORD; do
    if [[ "$(env_value .env "$key")" != "$(env_value .env.testing "$key")" ]]; then
        echo "✗ .env and .env.testing must use the same local PostgreSQL server and credentials ($key differs)" >&2
        exit 1
    fi
done
if [[ "$(env_value .env DB_CONNECTION)" != pgsql || ! "$(env_value .env DB_HOST)" =~ ^(127\.0\.0\.1|localhost)$ ]]; then
    echo "✗ setup requires local PostgreSQL" >&2
    exit 1
fi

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
        step "Tearing down ${OWNER}, which left the name ${SITE_NAME} behind"
        REAP_LOCKED=1 RELATICLE_STATE_DIR="$STATE_DIR" bash bin/archive-workspace.sh --reap
        if [[ -f "$MANIFEST" ]]; then
            echo "✗ ${MANIFEST} still belongs to ${OWNER}" >&2
            exit 1
        fi
    fi
fi

# An earlier setup's name stays, so a rerun never strands a database. A new name keeps a path hash
# that starts with a letter: no other worktree's name can then look like this one's `_test_N` clone,
# and Laravel's clone suffix still fits PostgreSQL's 63 bytes.
TEST_DB=''
DEV_DB=''
if [[ -f "$MANIFEST" ]]; then
    TEST_DB="$(source "$MANIFEST" && echo "$TEST_DB")"
    DEV_DB="$(source "$MANIFEST" && echo "$DEV_DB")"
    if [[ -n "$DEV_DB" && "$(env_value .env DB_DATABASE)" != "$DEV_DB" ]]; then
        echo "✗ ${MANIFEST} names another development database. Check the previous worktree before reusing this path." >&2
        exit 1
    fi
    if [[ -z "$DEV_DB" ]]; then
        # Long-lived services still have the shared database and its queues open.
        services=$(amp orb service list | sed 's/^.* name=/name=/')
        for service in herd-web herd-horizon; do
            if grep -Fxq "name=$service home=$PWD" <<<"$services"; then
                amp orb service stop "$service" 9>&-
            fi
        done
    fi
fi
if [[ ! "$TEST_DB" =~ ^relaticle_testing_[a-z0-9_]+$ ]]; then
    TEST_DB="relaticle_testing_$(tr '-' '_' <<<"${SITE_NAME:0:29}")_h$(printf '%s' "$PWD" | shasum | cut -c1-6)"
fi
if [[ -z "$DEV_DB" ]]; then
    DEV_DB="relaticle_dev_$(openssl rand -hex 12)"
fi
if [[ ! "$DEV_DB" =~ ^relaticle_dev_[a-f0-9]{24}$ ]]; then
    echo "✗ invalid development database in ${MANIFEST}" >&2
    exit 1
fi

step "Isolating databases and Redis keys for ${SITE_NAME}"
sed -E -i '' -e '/^(WORKSPACE_SITE_NAME|DB_DATABASE|REDIS_PREFIX|CACHE_PREFIX|HORIZON_PREFIX|SETTINGS_CACHE_ENABLED)=/d' \
    -e "s|^APP_URL=.*|APP_URL=https://${SITE_NAME}.test|" \
    -e "s|^SESSION_DOMAIN=.*|SESSION_DOMAIN=.${SITE_NAME}.test|" \
    -e 's|^APP_PANEL_DOMAIN=.*|APP_PANEL_DOMAIN=|' -e 's|^SYSADMIN_DOMAIN=.*|SYSADMIN_DOMAIN=|' .env
{
    echo "WORKSPACE_SITE_NAME=${SITE_NAME}"
    echo "DB_DATABASE=${DEV_DB}"
    echo "REDIS_PREFIX=${SITE_NAME}_database_${DEV_DB}_"
    echo "CACHE_PREFIX=${SITE_NAME}_cache_${DEV_DB}_"
    echo "HORIZON_PREFIX=${SITE_NAME}_horizon:${DEV_DB}:"
    # Each idle Horizon process otherwise holds a PostgreSQL connection after loading chat settings.
    echo "SETTINGS_CACHE_ENABLED=true"
} >>.env

# phpunit.xml omits DB_DATABASE so this value wins. Keep the local rewrite out of Git diffs.
sed -i '' "s|^DB_DATABASE=.*|DB_DATABASE=${TEST_DB}|" .env.testing
git update-index --skip-worktree .env.testing

step "Teardown manifest in ${STATE_DIR}"
REDIS_DB_VALUE="$(env_value .env REDIS_DB)"
REDIS_CACHE_DB_VALUE="$(env_value .env REDIS_CACHE_DB)"
(
    umask 077
    {
        printf 'WORKTREE=%q\nSITE_NAME=%q\nTEST_DB=%q\n' "$PWD" "$SITE_NAME" "$TEST_DB"
        printf 'GIT_LINK=%q\n' "$(git rev-parse --absolute-git-dir)/gitdir"
        printf 'DEV_DB=%q\n' "$DEV_DB"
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

# cp -Rc walks every file. APFS can clone the whole directory in one call, with independent writes.
clone_dependencies() {
    local dir="$1" input
    shift
    [[ ! -e "$dir" && -d "$ROOT/$dir" && ! -L "$ROOT/$dir" ]] || return 0
    for input in "$@"; do
        cmp -s "$input" "$ROOT/$input" || return 0
    done
    /usr/bin/python3 - "$ROOT/$dir" "$dir" <<'PY' || echo "→ Cannot clone $dir; installing from lockfile"
import ctypes, os, sys
libc = ctypes.CDLL(None, use_errno=True)
if libc.clonefile(os.fsencode(sys.argv[1]), os.fsencode(sys.argv[2]), 0):
    sys.exit(os.strerror(ctypes.get_errno()))
PY
}

unset PGSERVICE PGHOSTADDR
source bin/workspace-php.sh
step "Installing dependencies"
(
    clone_dependencies vendor composer.json composer.lock
    install_workspace_php
) 9>&- &
vendor=$!
(
    clone_dependencies node_modules package.json pnpm-lock.yaml pnpm-workspace.yaml
    CI=true pnpm install --frozen-lockfile --prefer-offline
) 9>&- &
js=$!

# Create both databases before releasing the reaper lock. PostgreSQL's OpenSSL breaks Herd TLS.
pg_bin=$(dirname "$(realpath "$(command -v psql)")")
export PGHOST PGPORT PGUSER PGPASSWORD
PGHOST=$(env_value .env DB_HOST)
PGPORT=$(env_value .env DB_PORT)
PGUSER=$(env_value .env DB_USERNAME)
PGPASSWORD=$(env_value .env DB_PASSWORD)
for db in "$TEST_DB" "$DEV_DB"; do
    exists=$(psql -XAt -d postgres -c "SELECT 1 FROM pg_database WHERE datname = '$db'")
    if [[ -z "$exists" ]]; then
        "$pg_bin/createdb" "$db"
    fi
done

# `herd link` only adds this symlink, then runs `artisan boost:update` whenever vendor/ exists,
# which rewrites tracked guideline files and blocks "Archive and Remove Worktree".
step "Herd site ${SITE_NAME}.test"
if ! site_points_here "$SITE_NAME"; then
    ln -s "$PWD" "$HERD_SITES/$SITE_NAME"
fi
# Herd can exit successfully with a missing certificate, which breaks nginx for every site.
cert="$HERD_SITES/../Certificates/$SITE_NAME.test.crt"
nginx="$HERD_SITES/../Nginx/$SITE_NAME.test"
if [[ ! -s "$cert" || ! -s "$nginx" ]]; then
    if ! perl -e 'alarm shift; exec @ARGV' 120 herd secure "$SITE_NAME" 9>&- || [[ ! -s "$cert" || ! -s "$nginx" ]]; then
        [[ -s "$cert" ]] || rm -f "$nginx"
        echo "✗ herd secure ${SITE_NAME} failed; open Herd and check for a permission prompt" >&2
        exit 1
    fi
fi
exec 9>&-

wait "$vendor"
step "Migrating development database"
PGDATABASE="$DEV_DB" migrate_workspace_database &
databases=$!

if [[ ! -f storage/oauth-private.key ]]; then
    php artisan passport:keys --no-interaction
fi
wait "$js"
step "Building frontend assets"
pnpm run build
wait "$databases"
[[ -e public/storage ]] || php artisan storage:link --no-interaction

# Runners never run .agents/setup and start no service on their own, and the Portal tab lists only
# services that have started once, so a new worktree's tab stays "Portal unavailable" without this.
step "Portal services (herd-web, herd-horizon)"
amp orb services ensure

echo "✓ Worktree ready in $((SECONDS - STARTED))s: https://${SITE_NAME}.test (app panel at /app, sysadmin at /sysadmin)"
