import type { PluginAPI, PluginUI, StatusItem, ThreadID } from '@ampcode/plugin'
import { execFileSync, spawn } from 'node:child_process'
import { existsSync, readFileSync, statSync, writeFileSync } from 'node:fs'
import { join } from 'node:path'

export const description =
	'Runs bin/setup-workspace.sh in the background when a thread starts in a new Relaticle worktree on a Mac, shows its progress beside the prompt, and tells the agent to wait for it, or to fix it when it failed.'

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
		return isAlive(pid) ? 'running' : 'interrupted'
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
	const live = `case $s in running) true;; "running "*) kill -0 \${s#running } 2>/dev/null;; *) false;; esac`
	return `\`n=0; while s=$(cat ${status}); ${live} && [ $n -lt 120 ]; do n=$((n+1)); sleep 5; done; cat ${status}; tail -5 ${shellQuote(worktree.log)}\``
}

function startSetup(worktree: Worktree, thread: ThreadID): void {
	if (existsSync(join(worktree.root, 'node_modules'))) {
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
	const script = `echo "running $$" > ${status}; bash bin/setup-workspace.sh >> ${shellQuote(worktree.log)} 2>&1; echo $? > ${status}.tmp && mv ${status}.tmp ${status}`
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
		return [
			'<workspace-setup>',
			`This new worktree is still running bin/setup-workspace.sh in the background (Herd site, .env, databases, composer, pnpm, build, portal services). Its log is ${worktree.log}.`,
			`Before you run tests, composer, pnpm, artisan or the app, wait for it: ${waitCommand(worktree)}. A final status of 0 means it succeeded.`,
			'</workspace-setup>',
		].join('\n')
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
	return String.raw`(^|[;&|(\x60\n]|\$\()\s*((do|then|else|env|exec|time|nice|command|xargs)(\s+-\S+)*\s+|\w+=\S*\s+)*(\S*php\S*(\s+-\S+)*(\s+-d\s+\S+)*\s+)?(\S*/)?(${names})${rest}`
}
const INSTALL_COMMAND = new RegExp(runs('composer|pnpm|npm|npx'))
// A second setup while one runs would race its composer and pnpm installs.
const SETUP_COMMAND = new RegExp(runs(String.raw`(bash|sh|zsh)\s+(\S*/)?setup-workspace\.sh|setup-workspace\.sh`))
const APP_COMMAND = new RegExp(
	[runs('artisan|pest|phpunit|vite'), runs('composer', String.raw`\s+(test|run)\b`), runs('curl|wget', String.raw`\s[^|;&]*\.test\b`)].join('|'),
)

function tail(path: string, lines: number): string {
	try {
		return readFileSync(path, 'utf8').trimEnd().split('\n').slice(-lines).join('\n')
	} catch {
		return ''
	}
}

function gate(worktree: Worktree, command: string): string | null {
	const status = setupState(worktree)
	if (!status) {
		return null
	}
	if (status === 'running') {
		if (!INSTALL_COMMAND.test(command) && !APP_COMMAND.test(command) && !SETUP_COMMAND.test(command)) {
			return null
		}
		return `Not run: bin/setup-workspace.sh is still setting up this worktree (about 90 s). Wait for it with ${waitCommand(worktree)}, then retry this command.`
	}
	if (!APP_COMMAND.test(command)) {
		return null
	}
	return [
		`Not run: bin/setup-workspace.sh failed in this worktree (status ${status}), so the app is not ready. The end of ${worktree.log}:`,
		tail(worktree.log, 15),
		`Fix the cause, rerun \`bash bin/setup-workspace.sh\` from the worktree root, then write 0 to ${worktree.status} and retry. Tell the user if you cannot fix it.`,
	].join('\n')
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
	notify('Relaticle worktree setup started: Herd site, dependencies, build and portal, about a minute.')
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
		const command = amp.helpers.shellCommandFromToolCall({ tool: event.tool, input: event.input, toolUseID: '' })?.command
		const reason = command ? gate(worktree, command) : null
		return reason ? { action: 'reject-and-continue', message: reason } : { action: 'allow' }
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
