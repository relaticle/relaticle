#!/usr/bin/env bash
# Tears down what bin/setup-workspace.sh provisioned for a worktree: its Amp
# services, Herd site and certificate, testing databases (with the parallel
# _test_N clones) and Redis keys. The shared dev database is never touched.
#
#   bin/archive-workspace.sh           tear down the worktree you are in
#   bin/archive-workspace.sh --reap    tear down every worktree whose folder is gone
#
# Setup copies this script next to the manifests it writes, and a LaunchAgent
# runs `--reap` from there when a worktree folder disappears, because
# "Archive and Remove Worktree" only runs `git worktree remove`.

set -uo pipefail

export PATH="$HOME/Library/Application Support/Herd/bin:$HOME/.local/bin:/opt/homebrew/bin:$PATH"
STATE_DIR="${XDG_STATE_HOME:-$HOME/.local/state}/relaticle-worktrees"
SERVICES_DIR="$HOME/.local/share/amp/orb-services"
HERD_CONFIG="$HOME/Library/Application Support/Herd/config/valet"
FAILED=0

warn() {
    echo "✗ $1" >&2
    FAILED=1
}

stop_services() {
    local worktree="$1" spec dir name made=''
    # `amp orb service stop` only acts from the service's own folder, which a removed worktree lacks.
    if [[ ! -d "$worktree" ]]; then
        mkdir -p "$worktree" && made=1
    fi
    # herd-web goes first: in its first 10 seconds it can still ensure herd-horizon back up.
    for spec in "$SERVICES_DIR"/herd-web*/spec.json "$SERVICES_DIR"/*/spec.json; do
        [[ -f "$spec" ]] || continue
        if [[ "$(plutil -extract home raw -o - "$spec" 2>/dev/null)" != "$worktree" ]]; then
            continue
        fi
        dir="$(dirname "$spec")"
        name="$(plutil -extract name raw -o - "$spec")"
        echo "→ Stopping Amp service ${name}"
        (cd "$worktree" && amp orb service stop "$name" >/dev/null 2>&1) || true
        # Amp keeps listing a stopped service, and a dead one as running, until its folder goes.
        if [[ ! -f "$dir/supervisor.pid" ]]; then
            rm -rf "$dir"
        else
            warn "Amp service ${name} did not stop"
        fi
    done
    if [[ -n "$made" ]]; then
        rmdir "$worktree"
    fi
}

# Horizon workers outlive a killed supervisor, so nothing a service owns can be trusted to be gone.
kill_leftovers() {
    local worktree="$1" pid='' cwd line ancestors=" $$ " up=$$ signal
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
                        grep -qE 'php|node|watchexec|workspace-queue' <<<"$(ps -o command= -p "$pid")"; then
                        found+=("$pid")
                    fi
                    ;;
            esac
        done < <(lsof -d cwd -Fpn 2>/dev/null)
        ((${#found[@]})) || return 0
        echo "→ ${signal} ${#found[@]} leftover processes in ${worktree}"
        kill "-$signal" "${found[@]}" 2>/dev/null
        # Horizon waits up to 20 seconds for running jobs before it exits.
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

drop_databases() {
    echo "→ Dropping ${TEST_DB} and its parallel clones"
    TEARDOWN_DB="$TEST_DB" TEARDOWN_HOST="$DB_HOST" TEARDOWN_PORT="$DB_PORT" \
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

$pdo = new PDO(
    sprintf('pgsql:host=%s;port=%s;dbname=postgres', getenv('TEARDOWN_HOST') ?: '127.0.0.1', getenv('TEARDOWN_PORT') ?: '5432'),
    getenv('TEARDOWN_USER') ?: 'postgres',
    (string) getenv('TEARDOWN_PASSWORD'),
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION],
);

$names = $pdo->prepare("SELECT datname FROM pg_database WHERE datname = :db OR datname ~ ('^' || :db || '_test_[0-9]+$')");
$names->execute(['db' => $db]);
foreach ($names->fetchAll(PDO::FETCH_COLUMN) as $name) {
    $pdo->exec(sprintf('DROP DATABASE IF EXISTS "%s" WITH (FORCE)', $name));
    echo "  dropped {$name}\n";
}
PHP
}

delete_redis_keys() {
    local db pattern
    local -a cli=(redis-cli -h "${REDIS_HOST:-127.0.0.1}" -p "${REDIS_PORT:-6379}")
    if [[ -n "${REDIS_PASSWORD:-}" && "$REDIS_PASSWORD" != null ]]; then
        cli+=(--no-auth-warning -a "$REDIS_PASSWORD")
    fi
    if ! "${cli[@]}" ping >/dev/null 2>&1; then
        warn "Redis is not answering, ${SITE_NAME}'s keys stay"
        return
    fi
    echo "→ Deleting Redis keys of ${SITE_NAME}"
    for db in $REDIS_DBS; do
        for pattern in "${SITE_NAME}_database_*" "${SITE_NAME}_cache_*" "${SITE_NAME}_horizon:*"; do
            # Horizon key names hold backslashes (job class names), which plain xargs would unescape.
            "${cli[@]}" -n "$db" --scan --pattern "$pattern" | tr '\n' '\0' |
                xargs -0 -n 100 "${cli[@]}" -n "$db" unlink >/dev/null
        done
    done
}

teardown() {
    local manifest="$1"
    local WORKTREE SITE_NAME TEST_DB DB_HOST DB_PORT DB_USERNAME DB_PASSWORD REDIS_HOST REDIS_PORT REDIS_PASSWORD REDIS_DBS
    # shellcheck source=/dev/null
    source "$manifest"
    echo "→ Tearing down ${SITE_NAME} (${WORKTREE})"
    local failed_before=$FAILED
    FAILED=0
    stop_services "$WORKTREE"
    kill_leftovers "$WORKTREE"
    remove_site "$SITE_NAME" "$WORKTREE"
    drop_databases
    delete_redis_keys
    # A failed step keeps the manifest, so the next hourly reap tries again.
    if ((FAILED == 0)); then
        rm -f "$manifest"
    fi
    FAILED=$((FAILED | failed_before))
}

if [[ "${1:-}" == --reap ]]; then
    # The LaunchAgent and a manual reap can start together; the second waits, then finds nothing left.
    if [[ -z "${REAP_LOCKED:-}" ]]; then
        mkdir -p "$STATE_DIR"
        REAP_LOCKED=1 exec lockf -t 900 "$STATE_DIR/reap.lock" /bin/bash "$0" "$@"
    fi
    for manifest in "$STATE_DIR"/*.env; do
        [[ -f "$manifest" ]] || continue
        worktree="$(source "$manifest" && echo "$WORKTREE")"
        [[ -d "$worktree" ]] && continue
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
if [[ ! -f "$STATE_DIR/${SITE_NAME}.env" ]]; then
    echo "✗ no manifest for ${SITE_NAME} in ${STATE_DIR}: run bin/setup-workspace.sh first" >&2
    exit 1
fi

teardown "$STATE_DIR/${SITE_NAME}.env"
if ((FAILED)); then
    exit 1
fi
echo "✓ Worktree '$(basename "$PWD")' torn down"
