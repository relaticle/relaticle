import type { PluginAPI, ThreadID } from '@ampcode/plugin'
import { execFileSync, spawn } from 'node:child_process'
import { existsSync, readFileSync, writeFileSync } from 'node:fs'
import { join } from 'node:path'

export const description =
	'Runs bin/setup-workspace.sh in the background when a thread starts in a new Relaticle worktree on a Mac, and tells the agent to wait for it, or to fix it when it failed.'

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

function readStatus(worktree: Worktree): string | null {
	try {
		return readFileSync(worktree.status, 'utf8').trim()
	} catch {
		return null
	}
}

function shellQuote(value: string): string {
	return `'${value.replace(/'/g, `'\\''`)}'`
}

function isAlive(pid: number): boolean {
	try {
		process.kill(pid, 0)
		return true
	} catch {
		return false
	}
}

function startSetup(worktree: Worktree): void {
	if (existsSync(worktree.status) || existsSync(join(worktree.root, 'node_modules'))) {
		return
	}
	const status = shellQuote(worktree.status)
	writeFileSync(worktree.status, 'running\n')
	writeFileSync(worktree.log, '$ bash bin/setup-workspace.sh\n\n')
	// A login shell puts nvm's node and composer on PATH; the script puts Herd's PHP first itself.
	const script = `echo "running $$" > ${status}; bash bin/setup-workspace.sh >> ${shellQuote(worktree.log)} 2>&1; echo $? > ${status}.tmp && mv ${status}.tmp ${status}`
	spawn(process.env.SHELL || '/bin/zsh', ['-ilc', script], { cwd: worktree.root, detached: true, stdio: 'ignore' }).unref()
}

function notice(worktree: Worktree, firstTurn: boolean): string | null {
	let status = readStatus(worktree)
	if (!status || status === '0') {
		return null
	}
	const pid = Number(status.match(/^running (\d+)$/)?.[1])
	if (pid && !isAlive(pid)) {
		status = 'interrupted'
	}
	if (status.startsWith('running')) {
		return [
			'<workspace-setup>',
			`This new worktree is still running bin/setup-workspace.sh in the background (Herd site, .env, databases, composer, pnpm, build). Its log is ${worktree.log}.`,
			`Before you run tests, composer, pnpm, artisan or the app, wait for it: \`while grep -q '^running' ${shellQuote(worktree.status)}; do sleep 5; done; cat ${shellQuote(worktree.status)}; tail -5 ${shellQuote(worktree.log)}\`. A final status of 0 means it succeeded.`,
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
// Only a program in command position counts, so `rg artisan` or `cat composer.json` still runs.
function runs(names: string, rest = String.raw`(\s|$|;|&|\|)`): string {
	return String.raw`(^|[;&|(\x60]|\$\()\s*(\w+=\S*\s+)*(\S*php\S*(\s+-\S+)*(\s+-d\s+\S+)*\s+)?(\S*/)?(${names})${rest}`
}
const INSTALL_COMMAND = new RegExp(runs('composer|pnpm|npm|npx'))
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
	let status = readStatus(worktree)
	if (!status || status === '0' || command.includes('setup-workspace.sh') || command.includes(worktree.status)) {
		return null
	}
	const pid = Number(status.match(/^running (\d+)$/)?.[1])
	if (pid && !isAlive(pid)) {
		status = 'interrupted'
	}
	if (status.startsWith('running')) {
		if (!INSTALL_COMMAND.test(command) && !APP_COMMAND.test(command)) {
			return null
		}
		return `Not run: bin/setup-workspace.sh is still setting up this worktree (about 60 to 90 s). Wait for it with \`while grep -q '^running' ${shellQuote(worktree.status)}; do sleep 5; done; cat ${shellQuote(worktree.status)}; tail -5 ${shellQuote(worktree.log)}\`, then retry this command.`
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

	amp.on('session.start', () => {
		startSetup(worktree)
	})

	amp.on('tool.call', (event) => {
		const command = amp.helpers.shellCommandFromToolCall({ tool: event.tool, input: event.input, toolUseID: '' })?.command
		const reason = command ? gate(worktree, command) : null
		return reason ? { action: 'reject-and-continue', message: reason } : { action: 'allow' }
	})

	amp.on('agent.start', async (event, ctx) => {
		const firstTurn = !seen.has(event.thread.id)
		seen.add(event.thread.id)
		if (firstTurn) {
			startSetup(worktree)
		}
		const text = notice(worktree, firstTurn)
		if (text && firstTurn && !text.includes('still running')) {
			await ctx.ui.notify('Relaticle worktree setup failed. See the thread for the log.').catch(() => {})
		}
		return text ? { message: { content: text } } : {}
	})
}
