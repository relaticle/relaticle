# Local development with Amp

Every Amp thread gets its own checkout that sets itself up and serves the app on the thread's
Portal tab. A thread runs on one of two machines, and each has its own files.

| Machine | Sets up | Serves | Teardown |
|---|---|---|---|
| Orb (Linux sandbox) | `.agents/setup` once, `.agents/resume` on wake | `web`, `app`, `horizon`, `reverb` in `.amp/services.yaml` | Amp deletes the orb |
| Mac runner (Herd) | `.amp/plugins/worktree-setup.ts` runs `bin/setup-workspace.sh` | Herd at `https://<worktree>.test`, plus `herd-web` and `herd-horizon` on the portal | `bin/archive-workspace.sh` |

The two halves of `.amp/services.yaml` are split with `platforms: [linux]` and
`platforms: [darwin]`, so each machine starts only its own services.

## A new worktree on the Mac

1. "New Worktree" in Amp creates `~/Herd/relaticle-<name>`.
2. When the thread starts, the plugin runs `bin/setup-workspace.sh` in the background. It links
   and secures the Herd site, points `.env` at it, gives the worktree its own Redis prefixes and
   testing database, installs dependencies, builds assets, and starts the portal services. It
   needs the `amp` CLI and fails without it.
3. While setup runs, the plugin holds back composer, pnpm, artisan, tests and requests to the
   `.test` site, and tells the agent how to wait. When setup fails, the agent sees the log on
   every turn until a rerun succeeds.

The log and status sit in the worktree's Git directory: `amp-workspace-setup.log` and
`amp-workspace-setup.status`. Rerun setup by hand with `bash bin/setup-workspace.sh`; a rerun
keeps the site and database names.

Setup and teardown share a lock in `~/.local/state/relaticle-worktrees/lifecycle.lock` while setup
claims the site, so two new worktrees never take the same name and a reap never removes a site
mid-claim.

All worktrees share the `relaticle_app` dev database and one Redis. Setup never migrates
`relaticle_app`, because a branch migration there breaks every other checkout. Never run
`cache:clear` or `optimize:clear` on the Mac: both flush the Redis database every checkout uses.

## Removing a worktree

"Archive and Remove Worktree" only runs `git worktree remove`, and plugins get no archive event.
Setup therefore writes a manifest to `~/.local/state/relaticle-worktrees/` and installs the
`com.relaticle.worktree-reaper` LaunchAgent. When a worktree folder disappears, the agent runs
`archive-workspace.sh --reap`, which stops the worktree's services and leftover processes, removes
the Herd site and certificate, drops the testing databases and deletes the Redis keys. A step that
fails keeps the manifest, and the agent retries it every hour. Its log is
`~/.local/state/relaticle-worktrees/reaper.log`.

To tear down a worktree you keep, run `bash bin/archive-workspace.sh` from its root.

## Services

- `amp orb services ensure` starts whatever is missing. `amp orb service list`, `logs <name>` and
  `restart <name>` manage the rest.
- `herd-web` listens on loopback only, where Amp's portal reaches it.
- After a runner restart nothing runs until someone opens the portal. `herd-web` then starts
  `herd-horizon` again.
- Horizon restarts on PHP edits through watchexec (`bin/workspace-queue.sh`).
