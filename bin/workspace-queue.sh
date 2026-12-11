#!/usr/bin/env bash
# Runs this workspace's queue worker (Horizon) and restarts it when PHP changes.
#
# Horizon holds every class in memory for the life of a worker, so a worker
# started before an edit keeps executing the old code until it is terminated,
# chat prompts and job logic silently run a version you already changed.
# watchexec sends SIGTERM on a PHP change, which Horizon's master handles as a
# graceful shutdown, then relaunches. Boot is the entire cost (~6 CPU-seconds,
# workers serving again after ~3s), so the debounce matters more than the
# watch list: one restart per burst of edits, not one per keystroke.
#
# watchexec never relaunches a command that exits on its own, which Horizon
# does when Redis restarts, so --loop relaunches it until it is told to stop.
#
# Run from anywhere; the script resolves the workspace root itself.

set -uo pipefail

cd "$(dirname "$0")/.." || exit 1

if [[ "${1:-}" == --loop ]]; then
    horizon=''
    trap '[[ -n "$horizon" ]] && kill -TERM "$horizon" 2>/dev/null && wait "$horizon"; exit 0' TERM INT
    # A killed watchexec or loop would otherwise leave a Horizon running beside the next one.
    parent=$PPID loop=$$
    (while kill -0 "$parent" && kill -0 "$loop"; do sleep 2; done 2>/dev/null; kill -TERM "$loop" 2>/dev/null) &
    while true; do
        php artisan horizon &
        horizon=$!
        (
            while kill -0 "$loop" && kill -0 "$horizon"; do sleep 2; done 2>/dev/null
            kill -TERM "$horizon" 2>/dev/null
            # watchexec never relaunches a dead loop; stopping it lets the service supervisor do it.
            kill -0 "$loop" 2>/dev/null || kill -TERM "$parent" 2>/dev/null
        ) &
        wait "$horizon"
        echo "[queue] Horizon exited with status $?; relaunching in 2s" >&2
        horizon=''
        sleep 2
    done
fi

if ! command -v watchexec >/dev/null 2>&1; then
    echo "[queue] watchexec not found: workers will hold stale code until you restart them." >&2
    exec bash "$0" --loop
fi

# The stop timeout matches the longest worker timeout in config/horizon.php, so a reload lets a
# running job finish; an idle Horizon still restarts within seconds.
exec watchexec --restart --debounce 3s --exts php \
    --watch app --watch packages --watch config --watch routes \
    --stop-signal SIGTERM --stop-timeout 330s \
    -- bash bin/workspace-queue.sh --loop
