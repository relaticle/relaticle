import type { PluginAPI, PluginUI, StatusItem, ThreadID } from '@ampcode/plugin'
import { execFileSync, spawn } from 'node:child_process'
import { existsSync, readFileSync, statSync, writeFileSync } from 'node:fs'
import { join } from 'node:path'

export const description =
	'Sets up new Relaticle worktrees on a Mac in the background. Commands that need the app wait for setup, while other work can start immediately.'

type Worktree = { root: string; status: string; log: string }

function linkedWorktree(dir: string): Worktree | null {
	try {
		const [root, gitDir, common] = execFileSync(
			'git',
			['-C', dir, 'rev-parse', '--path-format=absolute', '--show-toplevel', '--git-dir', '--git-common-dir'],
			{ encoding: 'utf8', timeout: 3000, stdio: ['ignore', 'pipe', 'ignore'] },
		)
			.trim()
			.split('\n')
		return gitDir === common ? null : { root, status: join(gitDir, 'amp-workspace-setup.status'), log: join(gitDir, 'amp-workspace-setup.log') }
	} catch {
		return null
	}
}

function isAlive(pid: number): boolean {
	try {
		process.kill(pid, 0)
		return true
	} catch {
		return false
	}
}

// null when setup never ran here or succeeded, 'running' while it runs, otherwise the failure status.
function setupState(worktree: Worktree): string | null {
	let status: string
	try {
		status = readFileSync(worktree.status, 'utf8').trim()
	} catch {
		return null
	}
	if (status === '0') {
		return null
	}
	const pid = Number(status.match(/^running (\d+)$/)?.[1])
	if (pid) {
		if (isAlive(pid)) {
			return 'running'
		}
		return readFileSync(worktree.status, 'utf8').trim() === '0' ? null : 'interrupted'
	}
	// The login shell writes its PID within a second or two; a bare marker older than that never started.
	if (status === 'running') {
		return Date.now() - statSync(worktree.status).mtimeMs < 60_000 ? 'running' : 'interrupted'
	}
	return status
}

function shellQuote(value: string): string {
	return `'${value.replace(/'/g, `'\\''`)}'`
}

// Stops when setup ends, when its shell dies, or after ten minutes.
function waitCommand(worktree: Worktree): string {
	const status = shellQuote(worktree.status)
	return `(
		for n in {1..600}; do
			s=$(cat ${status}) || break
			case "$s" in
				0) exit 0 ;;
				running) [ "$n" -lt 60 ] || break ;;
				"running "*) kill -0 "\${s#running }" 2>/dev/null || break ;;
				*) break ;;
			esac
			sleep 1
		done
		[ "$(cat ${status})" = 0 ] && exit 0
		echo 'Worktree setup did not finish successfully. Check' ${shellQuote(worktree.log)} >&2
		exit 1
	) || exit 1`
}

function startSetup(worktree: Worktree, thread: ThreadID): void {
	if (['.env', 'vendor/autoload.php', 'node_modules/.bin/vite', 'public/build/manifest.json'].every(file => existsSync(join(worktree.root, file)))) {
		return
	}
	// Two threads can start in one new worktree together; only the one that creates the file runs setup.
	try {
		writeFileSync(worktree.status, 'running\n', { flag: 'wx' })
	} catch {
		return
	}
	const status = shellQuote(worktree.status)
	writeFileSync(worktree.log, '$ bash bin/setup-workspace.sh\n\n')
	// A login shell puts nvm's node and composer on PATH; the script puts Herd's PHP first itself.
	const script = `echo "running $$" > ${status}.tmp && mv ${status}.tmp ${status}; bash bin/setup-workspace.sh >> ${shellQuote(worktree.log)} 2>&1; echo $? > ${status}.tmp && mv ${status}.tmp ${status}`
	// The portal services belong to the thread in AMP_THREAD_ID; without it no Portal tab lists them.
	const child = spawn(process.env.SHELL || '/bin/zsh', ['-ilc', script], {
		cwd: worktree.root,
		detached: true,
		stdio: 'ignore',
		env: { ...process.env, AMP_THREAD_ID: thread },
	})
	child.on('error', (error) => writeFileSync(worktree.status, `could not start the setup shell: ${error.message}\n`))
	child.unref()
}

function notice(worktree: Worktree): string | null {
	const status = setupState(worktree)
	if (!status) {
		return null
	}
	if (status === 'running') {
		return 'Worktree setup runs in the background. App commands wait automatically. If Laravel Boost is unavailable after setup, call amp.reload_configuration once.'
	}
	// A failure is repeated on every turn until setup succeeds, so it cannot scroll out of sight.
	return [
		'<workspace-setup>',
		`bin/setup-workspace.sh FAILED in this worktree (status ${status}). Read ${worktree.log}, fix the cause, and rerun \`bash bin/setup-workspace.sh\` from the worktree root before you run tests or the app. Tell the user it failed if you cannot fix it.`,
		`When it succeeds, write 0 to ${worktree.status}.`,
		'</workspace-setup>',
	].join('\n')
}

// A second composer or pnpm install races setup's own, so they wait too; after a failure they pass, to fix it.
// Only a program in command position counts, so `rg artisan` or `cat composer.json` still runs. A new
// line, a loop body and wrappers such as `env` or `time` still lead to a command.
function runs(names: string, rest = String.raw`(\s|$|;|&|\|)`): string {
	return String.raw`(^|[;&|(\x60\n])\s*((if|elif|while|until|do|then|else|herd|env|exec|time|nice|command|xargs)(\s+-\S+)*\s+|\w+=\S*\s+)*(\S*php[\d.]*(\s+-d\s+\S+|\s+-\S+)*\s+)?(\S*/)?(${names})${rest}`
}
const INSTALL_COMMAND = new RegExp(runs('composer|pnpm|npm|npx'))
// A second setup while one runs would race its composer and pnpm installs.
const SETUP_COMMAND = new RegExp(runs(String.raw`(bash|sh|zsh)\s+(\S*/)?setup-workspace\.sh|setup-workspace\.sh`))
const APP_COMMAND = new RegExp(
	[
		runs(String.raw`artisan|pest|phpunit|phpstan|pint|rector|vite|vendor/bin/[^\s;&|]+`),
		runs(String.raw`((bash|sh|zsh)\s+(\S*/)?)?test-affected\.sh`),
		runs(String.raw`php[\d.]*`, String.raw`\s+[^\n]*vendor/autoload\.php`),
		runs('composer|pnpm|npm|npx', String.raw`(\s+-\S+)*\s+(test|run|build|dev|lint|exec|vite|playwright|app-install)\b`),
		runs('amp', String.raw`\s+orb\s+(services\s+ensure|service\s+(start|restart))\b`),
		runs('agent-browser|curl|wget', String.raw`\s[^|;&]*(\.(test|onamp\.dev)|\b\w*URL)\b`),
	].join('|'),
)

function tail(path: string, lines: number): string {
	try {
		return readFileSync(path, 'utf8').trimEnd().split('\n').slice(-lines).join('\n')
	} catch {
		return ''
	}
}

function gate(worktree: Worktree, command: string, input: Record<string, unknown>) {
	const status = setupState(worktree)
	if (!status) {
		return { action: 'allow' } as const
	}
	// Quoted search patterns such as 'foo|artisan test' are not pipelines.
	const programs = command.replace(/'[^']*'|"(?:\\.|[^"\\])*"/g, value => value.replace(/[|;&\n]/g, ' '))
	if (status === 'running' && SETUP_COMMAND.test(programs)) {
		return { action: 'reject-and-continue', message: 'Worktree setup is already running.' } as const
	}
	const needsApp = APP_COMMAND.test(programs)
	if (status === 'running' && (INSTALL_COMMAND.test(programs) || needsApp)) {
		const field = 'cmd' in input ? 'cmd' : 'command'
		return { action: 'modify', input: { ...input, [field]: `${waitCommand(worktree)}\n${command}` } } as const
	}
	if (needsApp) {
		return { action: 'reject-and-continue', message: `${notice(worktree)}\n${tail(worktree.log, 15)}` } as const
	}
	return { action: 'allow' } as const
}

// The script prints `→ <step> (<elapsed>s)` before each step and `✗ <reason>` when it fails.
function lastLine(worktree: Worktree, pattern: RegExp): string | null {
	const match = tail(worktree.log, 400).split('\n').reverse().find((line) => pattern.test(line))
	return match ? match.replace(pattern, '$1').trim() : null
}

// Shows setup's current step beside the prompt while it runs, then the result. Clients that show no
// status items still get the start and the result as notifications.
function watchProgress(amp: PluginAPI, worktree: Worktree, ui: () => PluginUI | null): void {
	const notify = (message: string) => ui()?.notify(message).catch(() => {})
	notify('Setting up the Relaticle worktree and portal.')
	let item: StatusItem | null = null
	const started = (() => {
		try {
			// Setup's shell writes `running <pid>` here as it starts.
			return statSync(worktree.status).mtimeMs
		} catch {
			return Date.now()
		}
	})()
	const timer = setInterval(() => {
		const state = setupState(worktree)
		const seconds = Math.round((Date.now() - started) / 1000)
		item ??= amp.createStatusItem()
		if (state === 'running') {
			item.update({ text: `Relaticle setup: ${lastLine(worktree, /^→ (.*?)(?: \(\d+s\))?$/) ?? 'starting'} · ${seconds}s` })
			return
		}
		clearInterval(timer)
		if (state === null) {
			item.update({ text: `Relaticle setup done in ${seconds}s, Portal tab ready` })
			notify(`Relaticle worktree ready in ${seconds}s. Open the Portal tab.`)
			const done = item
			setTimeout(() => done.unsubscribe(), 120_000).unref()
		} else {
			const reason = lastLine(worktree, /^✗ (.*)$/) ?? `status ${state}`
			item.update({ text: `Relaticle setup failed: ${reason}` })
			notify(`Relaticle worktree setup failed: ${reason}`)
		}
	}, 2000)
	timer.unref()
}

export default function (amp: PluginAPI) {
	// The script needs Herd, so only macOS runners run it; orbs use .agents/setup.
	if (process.platform !== 'darwin') {
		return
	}
	const worktree = amp.system.workspaceRoot ? linkedWorktree(amp.helpers.filePathFromURI(amp.system.workspaceRoot)) : null
	if (!worktree) {
		return
	}
	const seen = new Set<ThreadID>()
	let ui: PluginUI | null = null
	let watching = false
	const watch = () => {
		if (!watching && setupState(worktree) === 'running') {
			watching = true
			watchProgress(amp, worktree, () => ui)
		}
	}
	const start = (thread: ThreadID) => {
		startSetup(worktree, thread)
		watch()
	}
	// A plugin reload mid-setup picks the progress back up.
	watch()

	amp.on('session.start', (event, ctx) => {
		ui = ctx.ui
		start(event.thread.id)
	})

	amp.on('tool.call', (event) => {
		const command = amp.helpers.shellCommandFromToolCall(event)?.command
		return command ? gate(worktree, command, event.input) : { action: 'allow' }
	})

	amp.on('agent.start', async (event, ctx) => {
		ui = ctx.ui
		const firstTurn = !seen.has(event.thread.id)
		seen.add(event.thread.id)
		if (firstTurn) {
			start(event.thread.id)
		}
		const text = notice(worktree)
		return text ? { message: { content: text } } : {}
	})
}
