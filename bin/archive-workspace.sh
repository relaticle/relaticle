#!/usr/bin/env bash
# Tears down what bin/setup-workspace.sh provisioned for a worktree: its Amp
# services, Herd site and certificate, private development and testing databases
# (with the parallel _test_N clones) and Redis keys.
#
#   bin/archive-workspace.sh           tear down the worktree you are in
#   bin/archive-workspace.sh --reap    tear down every worktree whose folder is gone
#
# Setup copies this script next to the manifests it writes, and a LaunchAgent
# runs `--reap` from there when a worktree folder disappears, because
# "Archive and Remove Worktree" only runs `git worktree remove`. A step that
# fails keeps the manifest, so the hourly run tries again.

set -uo pipefail

unset PGSERVICE PGHOSTADDR
export PATH="$HOME/Library/Application Support/Herd/bin:$HOME/.local/bin:/opt/homebrew/bin:$PATH"
STATE_DIR="${RELATICLE_STATE_DIR:-${XDG_STATE_HOME:-$HOME/.local/state}/relaticle-worktrees}"
SERVICES_DIR="$HOME/.local/share/amp/orb-services"
HERD_CONFIG="$HOME/Library/Application Support/Herd/config/valet"
FAILED=0

# Setup holds the same lock while it claims a site, so neither side sees the other half done.
if [[ -z "${REAP_LOCKED:-}" ]]; then
    mkdir -p "$STATE_DIR"
    REAP_LOCKED=1 exec lockf -k -t 900 "$STATE_DIR/lifecycle.lock" /bin/bash "$0" "$@"
fi

warn() {
    echo "✗ $1" >&2
    FAILED=1
}

# A worktree counts as present only while Git's link file is there: the stop below recreates an
# empty folder for a moment, and an interrupted run must not hide the worktree from later reaps.
worktree_present() {
    [[ -e "$1/.git" ]]
}

stop_services() {
    local worktree="$1" spec dir name home
    # herd-web goes first: in its first 10 seconds it can still ensure herd-horizon back up.
    for spec in "$SERVICES_DIR"/herd-web*/spec.json "$SERVICES_DIR"/*/spec.json; do
        [[ -f "$spec" ]] || continue
        dir="$(dirname "$spec")"
        [[ -d "$dir" ]] || continue
        if ! name="$(plutil -extract name raw -o - "$spec" 2>/dev/null)"; then
            warn "cannot read ${spec}; Amp may have changed its service format"
            continue
        fi
        # Amp's own portal proxies have no home, only the working directory of the thread.
        home="$(plutil -extract home raw -o - "$spec" 2>/dev/null || plutil -extract workingDirectory raw -o - "$spec" 2>/dev/null)"
        if [[ "$home" != "$worktree" && "$home" != "$worktree"/* ]]; then
            continue
        fi
        echo "→ Stopping Amp service ${name}"
        # Git can finish deleting the folder during the scan. Amp needs its original working directory.
        (mkdir -p "$worktree" && cd "$worktree" && amp orb service stop "$name" >/dev/null 2>&1) || true
        # Amp keeps listing a stopped service, and a dead one as running, until its folder goes.
        if [[ -f "$dir/supervisor.pid" ]] && kill -0 "$(cat "$dir/supervisor.pid")" 2>/dev/null; then
            warn "Amp service ${name} did not stop"
        else
            rm -rf "$dir"
        fi
    done
    worktree_present "$worktree" || rmdir "$worktree" 2>/dev/null || true
}

# Horizon workers outlive a killed supervisor, so nothing a service owns can be trusted to be gone.
# Only the processes the services start are matched, never a test run or an editor in the folder.
kill_leftovers() {
    local worktree="$1" pid='' cwd line ancestors=" $$ " up=$$ signal
    local services='artisan (serve|horizon|reverb)|php[^ ]* -S |bin/portal-proxy\.mjs|watchexec|bin/workspace-queue\.sh'
    while up="$(ps -o ppid= -p "$up" | tr -d ' ')" && [[ -n "$up" && "$up" != 0 ]]; do
        ancestors+="$up "
    done
    for signal in TERM KILL; do
        local -a found=()
        while IFS= read -r line; do
            case "$line" in
                p*) pid="${line#p}" ;;
                n*)
                    cwd="${line#n}"
                    if [[ ("$cwd" == "$worktree" || "$cwd" == "$worktree"/*) && "$ancestors" != *" $pid "* ]] &&
                        grep -qE "$services" <<<"$(ps -o command= -p "$pid")"; then
                        found+=("$pid")
                    fi
                    ;;
            esac
        done < <(lsof -d cwd -Fpn 2>/dev/null)
        ((${#found[@]})) || return 0
        echo "→ ${signal} ${#found[@]} leftover processes in ${worktree}"
        kill "-$signal" "${found[@]}" 2>/dev/null
        # Jobs of a removed worktree have nothing left to finish, so this waits less than Horizon would.
        for _ in $(seq 1 25); do
            local alive=0 each
            for each in "${found[@]}"; do
                kill -0 "$each" 2>/dev/null && alive=1
            done
            ((alive)) || break
            sleep 1
        done
    done
}

# `herd unsecure` asks the Herd app to restart nginx over AppleScript, which never returns from
# a LaunchAgent. It only deletes these files, so delete them here; nginx drops the site on its next reload.
remove_site() {
    local site="$1" worktree="$2" link="$HERD_CONFIG/Sites/$1"
    if [[ -L "$link" && -e "$link" ]] && ! [[ "$link" -ef "$worktree" ]]; then
        echo "→ Herd site ${site} belongs to another folder, leaving it"
        return
    fi
    echo "→ Removing Herd site ${site}.test and its certificate"
    rm -f "$link" "$HERD_CONFIG/Nginx/${site}.test" "$HERD_CONFIG/Certificates/${site}.test".{conf,key,csr,crt}
    if [[ -L "$link" ]] || compgen -G "$HERD_CONFIG/Certificates/${site}.test.*" >/dev/null ||
        [[ -e "$HERD_CONFIG/Nginx/${site}.test" ]]; then
        warn "Herd still has a link, certificate or nginx config for ${site}.test"
    fi
}

# Other worktrees' databases, so a name that merely looks like one of this worktree's clones survives.
other_databases() {
    local manifest="$1" other
    for other in "$STATE_DIR"/*.env; do
        [[ -f "$other" && "$other" != "$manifest" ]] || continue
        (DEV_DB=''; source "$other" && echo "$TEST_DB $DEV_DB")
    done | xargs
}

drop_databases() {
    echo "→ Dropping ${TEST_DB} and its parallel clones"
    TEARDOWN_DEV="$DEV_DB" TEARDOWN_DB="$TEST_DB" TEARDOWN_KEEP="$1" TEARDOWN_HOST="$DB_HOST" TEARDOWN_PORT="$DB_PORT" \
        TEARDOWN_USER="$DB_USERNAME" TEARDOWN_PASSWORD="$DB_PASSWORD" php <<'PHP' || warn "could not drop ${TEST_DB}"
<?php

declare(strict_types=1);

set_exception_handler(function (Throwable $e): void {
    fwrite(STDERR, '✗ '.$e->getMessage()."\n");
    exit(1);
});

$db = (string) getenv('TEARDOWN_DB');
if (preg_match('/^relaticle_testing_[A-Za-z0-9_]+$/', $db) !== 1) {
    fwrite(STDERR, "refusing to drop {$db}\n");
    exit(1);
}
$keep = array_filter(explode(' ', (string) getenv('TEARDOWN_KEEP')));
$dev = (string) getenv('TEARDOWN_DEV');
if ($dev !== '' && preg_match('/^relaticle_dev_[a-f0-9]{24}$/D', $dev) !== 1) {
    throw new RuntimeException('Invalid development database name');
}

$pdo = new PDO(
    sprintf('pgsql:host=%s;port=%s;dbname=postgres', getenv('TEARDOWN_HOST') ?: '127.0.0.1', getenv('TEARDOWN_PORT') ?: '5432'),
    getenv('TEARDOWN_USER') ?: 'postgres',
    (string) getenv('TEARDOWN_PASSWORD'),
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION],
);

$names = $pdo->prepare("SELECT datname FROM pg_database WHERE datname IN (:db, :dev) OR datname ~ ('^' || :db || '_test_[0-9]+$')");
$names->execute(['db' => $db, 'dev' => $dev]);
foreach ($names->fetchAll(PDO::FETCH_COLUMN) as $name) {
    foreach ($keep as $other) {
        if ($name === $other || preg_match('/^'.preg_quote($other, '/').'_test_[0-9]+$/', $name) === 1) {
            echo "  kept {$name}, it belongs to another worktree\n";

            continue 2;
        }
    }
    $pdo->exec(sprintf('DROP DATABASE IF EXISTS "%s" WITH (FORCE)', $name));
    echo "  dropped {$name}\n";
}
PHP
}

# phpredis keeps key names intact, where redis-cli output would split a name that holds a newline.
delete_redis_keys() {
    echo "→ Deleting Redis keys of ${SITE_NAME}"
    TEARDOWN_SITE="$SITE_NAME" TEARDOWN_DBS="$REDIS_DBS" TEARDOWN_HOST="${REDIS_HOST:-127.0.0.1}" \
        TEARDOWN_PORT="${REDIS_PORT:-6379}" TEARDOWN_PASSWORD="${REDIS_PASSWORD:-}" php <<'PHP' ||
<?php

declare(strict_types=1);

set_exception_handler(function (Throwable $e): void {
    fwrite(STDERR, '✗ '.$e->getMessage()."\n");
    exit(1);
});

$site = (string) getenv('TEARDOWN_SITE');
$databases = array_filter(explode(' ', (string) getenv('TEARDOWN_DBS')), fn (string $db): bool => $db !== '');
if (preg_match('/^[a-z0-9-]+$/', $site) !== 1 || $databases === [] || array_filter($databases, fn (string $db): bool => ! ctype_digit($db)) !== []) {
    fwrite(STDERR, "refusing to delete keys for '{$site}' in databases '".getenv('TEARDOWN_DBS')."'\n");
    exit(1);
}

$redis = new Redis();
$redis->connect((string) getenv('TEARDOWN_HOST'), (int) getenv('TEARDOWN_PORT'), 5.0);
$password = (string) getenv('TEARDOWN_PASSWORD');
if ($password !== '' && $password !== 'null') {
    $redis->auth($password);
}
$redis->setOption(Redis::OPT_SCAN, Redis::SCAN_RETRY);

$deleted = 0;
foreach ($databases as $database) {
    $redis->select((int) $database);
    foreach (["{$site}_database_*", "{$site}_cache_*", "{$site}_horizon:*"] as $pattern) {
        $cursor = null;
        while (($keys = $redis->scan($cursor, $pattern, 1000)) !== false) {
            if ($keys !== []) {
                $deleted += $redis->unlink($keys);
            }
        }
    }
}
echo "  deleted {$deleted} keys\n";
PHP
        warn "could not delete ${SITE_NAME}'s Redis keys"
}

teardown() {
    local manifest="$1"
    local DEV_DB=''
    local WORKTREE SITE_NAME TEST_DB DB_HOST DB_PORT DB_USERNAME DB_PASSWORD REDIS_HOST REDIS_PORT REDIS_PASSWORD REDIS_DBS
    # shellcheck source=/dev/null
    source "$manifest"
    echo "→ Tearing down ${SITE_NAME} (${WORKTREE})"
    local failed_before=$FAILED
    FAILED=0
    # The name becomes a path, a database name and a Redis pattern, so a damaged manifest stops here.
    if [[ ! "$SITE_NAME" =~ ^[a-z0-9]([a-z0-9-]*[a-z0-9])?$ || "$WORKTREE" != /* ]]; then
        warn "${manifest} has an invalid site name or folder; remove it by hand"
        FAILED=$((FAILED | failed_before))
        return
    fi
    stop_services "$WORKTREE"
    kill_leftovers "$WORKTREE"
    remove_site "$SITE_NAME" "$WORKTREE"
    drop_databases "$(other_databases "$manifest")"
    delete_redis_keys
    if ((FAILED == 0)); then
        rm -f "$manifest"
    fi
    FAILED=$((FAILED | failed_before))
}

if [[ "${1:-}" == --reap ]]; then
    for manifest in "$STATE_DIR"/*.env; do
        [[ -f "$manifest" ]] || continue
        worktree="$(source "$manifest" && echo "$WORKTREE")"
        worktree_present "$worktree" && continue
        # Git can remove .git before finishing the directory. A move updates the backlink instead.
        link=$(source "$manifest" && echo "${GIT_LINK:-}")
        if [[ -f "$link" ]]; then
            [[ -d "$worktree" ]] && continue
            target=$(cat "$link") || continue
            [[ -n "$target" ]] || continue
            [[ "$target" == /* ]] || target="${link%/*}/$target"
            if [[ -f "$target" ]]; then
                echo "→ ${worktree} moved, keeping its databases"
                continue
            fi
        fi
        echo "$(date -u +%Y-%m-%dT%H:%M:%SZ) ${worktree} is gone"
        teardown "$manifest"
    done
    exit "$FAILED"
fi

if [[ ! -f artisan ]]; then
    echo "✗ run from the worktree root (artisan not found)" >&2
    exit 1
fi

SITE_NAME="$(sed -n 's/^WORKSPACE_SITE_NAME=//p' .env 2>/dev/null | tail -1)"
SITE_NAME="${SITE_NAME:-$(basename "$PWD")}"
MANIFEST="$STATE_DIR/${SITE_NAME}.env"
if [[ ! -f "$MANIFEST" ]]; then
    echo "✗ no manifest for ${SITE_NAME} in ${STATE_DIR}: run bin/setup-workspace.sh first" >&2
    exit 1
fi
# A .env copied from another checkout names that checkout's site.
OWNER="$(source "$MANIFEST" && echo "$WORKTREE")"
if [[ ! "$OWNER" -ef "$PWD" ]]; then
    echo "✗ ${MANIFEST} belongs to ${OWNER}, not this folder; leaving it" >&2
    exit 1
fi
dev=$(source "$MANIFEST" && echo "${DEV_DB:-}")
if [[ -n "$dev" ]] && ! grep -Fxq "DB_DATABASE=$dev" .env; then
    echo "✗ ${MANIFEST} names another development database; leaving it" >&2
    exit 1
fi

teardown "$MANIFEST"
if ((FAILED)); then
    exit 1
fi
echo "✓ Worktree '$(basename "$PWD")' torn down"
