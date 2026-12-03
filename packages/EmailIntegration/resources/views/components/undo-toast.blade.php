@php
    $verbs = collect(['markDone', 'reopen', 'markRead', 'markUnread'])->mapWithKeys(fn (string $verb): array => [$verb => [
        'one' => trans_choice("filament/pages/email-inbox.triage.toast.{$verb}", 1),
        'other' => trans_choice("filament/pages/email-inbox.triage.toast.{$verb}", 2, ['count' => ':count']),
    ]]);
    $unchanged = collect(['markDone', 'reopen', 'markRead', 'markUnread'])->mapWithKeys(fn (string $verb): array => [$verb => [
        'one' => trans_choice("filament/pages/email-inbox.triage.toast.unchanged.{$verb}", 1),
        'other' => trans_choice("filament/pages/email-inbox.triage.toast.unchanged.{$verb}", 2, ['count' => ':count']),
    ]]);
@endphp

{{-- The newest action owns the toast, so a second one replaces the first and only its Undo remains. --}}
<div
    wire:ignore
    data-undo-toast
    x-data="{
        verbs: @js($verbs),
        unchanged: @js($unchanged),
        skippedText: @js(__('filament/pages/email-inbox.triage.toast.skipped')),
        undoHint: @js(__('filament/pages/email-inbox.triage.toast.undo_hint')),
        undoKeyHint: @js(__('filament/pages/email-inbox.triage.toast.undo_key_hint')),
        inverse: { markDone: 'reopen', reopen: 'markDone', markRead: 'markUnread', markUnread: 'markRead' },
        verb: null,
        keys: [],
        seen: {},
        text: '',
        announcement: '',
        visible: false,
        lifted: false,
        timer: null,
        remaining: 0,
        startedAt: 0,
        hovered: false,
        focused: false,
        shortcut: null,
        init() {
            this.shortcut = this.$store.shortcuts?.register('email-undo', {
                scope: 'global',
                entries: @js(\Relaticle\EmailIntegration\Enums\EmailShortcut::forStore()),
                handlers: { undo: () => this.undo() },
                isActive: () => this.visible && this.verb !== null,
            })
        },
        destroy() {
            clearTimeout(this.timer)
            this.$store.shortcuts?.unregister('email-undo', this.shortcut)
        },
        show({ verb, outcome, seen }) {
            const applied = outcome.applied.length
            const parts = applied > 0 ? [(applied === 1 ? this.verbs[verb].one : this.verbs[verb].other).replace(':count', applied)] : []

            outcome.skipped.forEach((skip) => parts.push(this.skippedText.replace(':count', skip.count).replace(':reason', skip.label)))

            if (parts.length === 0) {
                return
            }

            this.present(applied > 0 ? verb : null, outcome.applied, seen ?? {}, parts.join(' '))
        },
        showUnchanged({ verb, count }) {
            this.present(null, [], {}, (count === 1 ? this.unchanged[verb].one : this.unchanged[verb].other).replace(':count', count))
        },
        present(verb, keys, seen, text) {
            this.verb = verb
            this.keys = keys
            this.seen = seen
            this.text = text
            this.announcement = this.verb ? `${this.text} ${this.$store.shortcuts?.keysFor('undo') ? this.undoKeyHint : this.undoHint}` : this.text
            this.visible = true

            if (this.hovered || this.focused) {
                clearTimeout(this.timer)
                this.timer = null
                this.remaining = 8000
            } else {
                this.arm(8000)
            }
        },
        arm(milliseconds) {
            clearTimeout(this.timer)
            this.remaining = milliseconds
            this.startedAt = Date.now()
            this.timer = setTimeout(() => this.dismiss(), milliseconds)
        },
        pause() {
            if (! this.visible || this.timer === null) {
                return
            }

            clearTimeout(this.timer)
            this.timer = null
            this.remaining -= Date.now() - this.startedAt
        },
        resume() {
            if (this.visible && this.timer === null && ! this.hovered && ! this.focused) {
                this.arm(Math.max(this.remaining, 2000))
            }
        },
        dismiss() {
            clearTimeout(this.timer)
            this.timer = null
            this.hovered = false
            this.focused = false
            this.visible = false
            this.announcement = ''
        },
        undo() {
            const detail = { verb: this.inverse[this.verb], keys: this.keys, seen: this.seen, undoing: true }

            this.dismiss()
            window.dispatchEvent(new CustomEvent('email-triage', { detail }))
        },
    }"
    x-on:email-triage-done.window="show($event.detail)"
    x-on:email-triage-unchanged.window="showUnchanged($event.detail)"
    x-on:email-selection-bar.window="lifted = $event.detail.shown"
>
    <div aria-live="polite" class="sr-only" x-text="announcement"></div>

    <div
        x-show="visible"
        x-cloak
        x-transition.opacity
        x-bind:class="lifted ? 'bottom-20 max-sm:bottom-[calc(var(--bottom-nav-height)+env(safe-area-inset-bottom)+4.75rem)]' : 'bottom-4 max-sm:bottom-[calc(var(--bottom-nav-height)+env(safe-area-inset-bottom)+0.75rem)]'"
        x-on:pointermove="hovered = true; pause()"
        x-on:pointerleave="hovered = false; resume()"
        x-on:focusin="focused = true; pause()"
        x-on:focusout="$el.contains($event.relatedTarget) || (focused = false, resume())"
        class="fixed inset-x-4 z-50 mx-auto flex max-w-md items-center gap-3 rounded-xl bg-gray-900 px-4 py-3 text-sm text-white shadow-lg ring-1 ring-gray-950/10 sm:inset-x-auto sm:left-1/2 sm:-translate-x-1/2 dark:bg-gray-800 dark:ring-white/10"
    >
        <p class="min-w-0 flex-1" x-text="text"></p>

        <button
            type="button"
            x-show="verb !== null"
            x-on:click="undo()"
            data-undo-action
            x-bind:title="$store.shortcuts?.hint('undo', @js(__('filament/pages/email-inbox.triage.toast.undo')))"
            x-bind:aria-keyshortcuts="$store.shortcuts?.keysFor('undo')"
            class="shrink-0 rounded-md px-2 py-1 font-semibold text-primary-300 transition hover:bg-white/10 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary-400"
        >
            {{ __('filament/pages/email-inbox.triage.toast.undo') }}
        </button>

        <button
            type="button"
            x-on:click="dismiss()"
            aria-label="{{ __('filament/pages/email-inbox.triage.toast.dismiss') }}"
            class="shrink-0 rounded-md p-1 text-gray-400 transition hover:bg-white/10 hover:text-white focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary-400"
        >
            <x-lucide-x class="size-4" />
        </button>
    </div>
</div>
