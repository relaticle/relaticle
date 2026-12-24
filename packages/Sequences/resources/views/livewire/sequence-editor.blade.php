@php
    $version = $sequence->publishedVersion;
    $waiting = ! in_array($authority['state'], ['tasks', 'active', 'draft'], true) || $authority['unreviewed'] || $authority['unavailable'];
    $stageRemoved = array_diff($sequence->draft->exitStages, array_keys($stages)) !== [];
    $attention = $waiting || $stageRemoved;
    $triggerHeld = in_array($entry['state'], ['fallback', 'blocked'], true);
    $unattended = $authority['state'] !== 'tasks' || $authority['earlier'];
@endphp

<div data-sequence-editor="{{ $sequenceId }}"
    data-stored="{{ $sequence->revision === $revision ? json_encode(['saved' => $sequence->draft, 'published' => $version?->definition]) : '' }}"
    x-data="{
        tab: @js($tab), count: null, preview: false, selected: null, detail: false, caret: null, edits: 0, failed: false,
        current: null, saved: null, published: null, typing: false,
        entry: window.navigation?.currentEntry?.key, returning: false,
        variables: @js(array_map(static fn ($variable) => $variable->toArray(), $variables)),
        scopes: @js(__('sequences::variables.scopes')),
        fieldTexts: @js(['unknown' => __('sequences::variables.unknown_chip'), 'protected' => __('sequences::variables.protected'), 'fallback' => __('sequences::variables.fallback')]),
        stepTexts: @js(__('sequences::variables.step')),
        get dirty() { return this.typing || this.current !== this.saved },
        get publishing() { return this.$wire.order.length > 0 && (this.typing || this.current !== this.published) },
        outline({ steps, days, exit_stages, ...rest }) {
            const tidy = value => Array.isArray(value) ? value.map(tidy)
                : value && typeof value === 'object' ? tidy(Object.entries(value).sort(([a], [b]) => a < b ? -1 : 1))
                : String(value ?? '');
            const rows = steps.map(({ variables, body, ...step }) => [step, this.markup(body)]);
            return JSON.stringify(tidy([rest, [...days].sort(), [...exit_stages].sort(), rows]));
        },
        markup(html) {
            const { content } = Object.assign(document.createElement('template'), { innerHTML: html });
            content.querySelectorAll('a').forEach(link => link.getAttributeNames().forEach(name => name === 'href' || link.removeAttribute(name)));
            const holder = document.createElement('div');
            holder.append(content);
            return holder.textContent.trim() ? holder.innerHTML : '';
        },
        written() {
            return this.outline({ ...this.$wire.settings, steps: this.$wire.order.map(id => this.$wire.steps[id]) });
        },
        compare() {
            const stored = this.$root.dataset.stored;
            if (stored) {
                const { saved, published } = JSON.parse(stored);
                this.saved = this.outline(saved);
                this.published = published && this.outline(published);
            }
            this.current = this.written();
        },
        get scroller() {
            const layout = document.querySelector('.fi-layout');
            return getComputedStyle(layout).overflowY === 'visible' ? document.scrollingElement : layout;
        },
        land(done, place) {
            done.then(() => document.querySelector(place)?.focus(), () => {});
        },
        variablesFor(id) {
            const earlier = {};
            this.$wire.order.slice(0, this.$wire.order.indexOf(id)).forEach((step, index) => {
                for (const part of ['result', 'date']) {
                    const path = `step.${step}.${part}`;
                    earlier[path] = { path, scope: 'step', label: this.stepTexts[part].replace(':number', index + 1), detail: this.$wire.steps[step]?.title, protected: false };
                }
            });
            return { ...this.variables, ...earlier };
        },
        init() {
            this.compare();
            this.$watch(() => this.written(), current => this.current = current);
            this.$watch('selected', id => id && this.writing.key && id !== this.writing.step && ['pending', 'ready'].includes(this.writing.state) && this.dropWording());
            this.$wire.$interceptMessage(({ message, onSuccess, onFailure, onError }) => {
                const edits = this.edits;
                const actions = [...message.actions].map(action => action.name);
                const moving = actions.includes('moveStep') || actions.includes('undoMove');
                if (moving) onError(() => this.restoreOrder());
                onFailure(() => {
                    if (moving) this.restoreOrder();
                    this.failed = true;
                });
                onSuccess(({ onSync, onMorphed }) => {
                    if (moving || actions.includes('removeStep')) this.remember(document.activeElement);
                    if (this.edits !== edits && !actions.includes('reloadDraft')) {
                        const rows = structuredClone(Alpine.raw(this.$wire.steps));
                        onSync(() => {
                            for (const id of this.$wire.order) {
                                if (!rows[id]) continue;
                                const { entity, changes, ...typed } = rows[id];
                                Object.assign(this.$wire.steps[id], typed);
                            }
                        });
                    }
                    const { scroller } = this;
                    const scrollTop = scroller.scrollTop;
                    onMorphed(() => {
                        if (moving) scroller.scrollTop = scrollTop;
                        this.failed = false;
                        if (actions.includes('toggleEnabled')) document.querySelector('[data-enable]')?.focus();
                        if (this.edits === edits) this.typing = false;
                        this.compare();
                        if (actions.includes('saveDraft') || actions.includes('publish')) this.$nextTick(() => this.settle(actions.includes('publish')));
                    });
                });
            });
        },
        settle(published) {
            const control = name => this.$root.querySelector(`[data-${name}]`);
            const status = control('live-status');
            const off = published && !this.publishing && control('enable').ariaChecked === 'false';
            const next = this.dirty ? 'save-draft' : this.publishing ? 'publish' : published && !off ? 'enroll-version' : 'live-status';
            if ([document.body, control('save-draft'), control('publish')].includes(document.activeElement)) control(next)?.focus();
            if (off) Alpine.$data(status.closest('.fi-dropdown')).open(status);
        },
        openEntry() {
            this.tab = 'steps';
            this.preview = this.detail = false;
            this.$nextTick(() => document.getElementById('entry-heading').focus());
        },
        restoreOrder() {
            const canvas = this.$refs.canvas;
            this.$wire.order.forEach((id, index) => {
                const current = canvas.children[index];
                if (current?.dataset.sequenceStep !== id) {
                    canvas.insertBefore(canvas.querySelector(`[data-sequence-step='${id}']`), current);
                }
            });
        },
        leaving(event) {
            if (this.returning && event.detail.history) {
                this.returning = false;
                event.preventDefault();
                return;
            }
            if (!this.dirty || confirm(@js(__('sequences::editor.leave')))) return;
            event.preventDefault();
            if (event.detail.history) {
                this.returning = true;
                if (this.entry) window.navigation.traverseTo(this.entry);
                else history.forward();
            }
        },
        remember(field) {
            if (field.matches('[data-writing]')) {
                this.caret = { id: field.id, start: field.selectionStart, end: field.selectionEnd };
            } else if (field.closest('[data-sequence-field]')) {
                this.caret = { id: field.closest('[data-sequence-field]').id, rich: true };
            }
        },
        resume(id) {
            this.$nextTick(() => {
                const field = this.caret && document.getElementById(this.caret.id);
                if (field && field.offsetWidth && (!id || field.closest('[data-sequence-step]').dataset.sequenceStep === id)) {
                    if (this.caret.rich) {
                        Alpine.$data(field).focusEditor();
                    } else if (field !== document.activeElement) {
                        field.focus({ preventScroll: true });
                        field.setSelectionRange(this.caret.start, this.caret.end);
                    }
                    field.style.scrollMarginTop = this.$refs.header.offsetHeight + 'px';
                    const bar = this.$root.querySelector('[data-change-bar]:not([data-quiet])');
                    field.style.scrollMarginBottom = bar ? innerHeight - bar.getBoundingClientRect().top + 8 + 'px' : '';
                    field.scrollIntoView({ block: 'nearest', inline: 'nearest' });
                } else if (id) {
                    document.getElementById('handle-' + id)?.focus({ preventScroll: true });
                }
            });
        },
        writing: { key: null, step: null, field: null, instruction: '', state: 'idle', text: '', id: null, asked: '', timer: null },
        writingField() {
            return document.getElementById(`${this.writing.field}-${this.writing.step}`);
        },
        fieldText(field) {
            return field.matches('textarea') ? field.value : Alpine.$data(field).wordingText();
        },
        forgetWording(id = this.writing.id) {
            if (id) this.$wire.cancelWording(id).catch(() => {});
        },
        openWriting(step, field) {
            clearTimeout(this.writing.timer);
            this.forgetWording();
            this.writing = { key: `${step}:${field}`, step, field, instruction: '', state: @js($writing === 'no_credits' ? 'no_credits' : 'idle'), text: '', id: null, asked: '', timer: null };
            this.focusWriting(this.writing.state === 'no_credits' ? 'data-cancel-wording' : 'data-wording-instruction');
        },
        focusWriting(name) {
            const key = this.writing.key;
            this.$nextTick(() => requestAnimationFrame(() => this.writing.key === key && document.querySelector(`[data-writing-popover='${key}'] [${name}]`)?.focus()));
        },
        dropWording() {
            clearTimeout(this.writing.timer);
            this.forgetWording();
            Object.assign(this.writing, { state: 'stale', text: '', id: null });
        },
        closeWriting(refocus = true) {
            const field = this.writingField();
            clearTimeout(this.writing.timer);
            this.forgetWording();
            this.writing = { ...this.writing, key: null, state: 'idle', text: '', id: null };
            if (refocus && field) field.matches('textarea') ? field.focus({ preventScroll: true }) : Alpine.$data(field).focusEditor();
        },
        async askWording() {
            const field = this.writingField();
            if (!field || !this.writing.instruction.trim() || ['pending', 'no_credits'].includes(this.writing.state)) return;
            const key = this.writing.key;
            const asked = this.fieldText(field);
            const selection = field.matches('textarea') ? field.value.slice(field.selectionStart, field.selectionEnd) : Alpine.$data(field).wordingSelection();
            Object.assign(this.writing, { state: 'pending', text: '', id: null, asked });
            try {
                const result = await this.$wire.requestWording(this.writing.step, this.writing.field, this.writing.instruction, asked, selection);
                if (this.writing.key !== key || this.writing.state !== 'pending') return this.forgetWording(result.id);
                if (result.state !== 'pending') {
                    this.writing.state = ['no_credits', 'rate_limited', 'too_long'].includes(result.state) ? result.state : 'failed';
                    return;
                }
                this.writing.id = result.id;
                this.pollWording(key, result.id, 0);
            } catch {
                if (this.writing.key === key) this.writing.state = 'failed';
            }
        },
        pollWording(key, id, tries) {
            this.writing.timer = setTimeout(async () => {
                const waiting = () => this.writing.key === key && this.writing.id === id && this.writing.state === 'pending';
                const field = this.writingField();
                if (!waiting()) return;
                if (!field) return this.dropWording();
                try {
                    const result = await this.$wire.wording(id, this.writing.step, this.writing.field, this.fieldText(field));
                    if (!waiting()) return;
                    if (result.state === 'pending' && tries >= 60) {
                        this.forgetWording();
                        return Object.assign(this.writing, { state: 'failed', id: null });
                    }
                    if (result.state === 'pending') return this.pollWording(key, id, tries + 1);
                    Object.assign(this.writing, { state: result.state, text: result.text ?? '' });
                    this.focusWriting(result.state === 'ready' ? 'data-insert-wording' : 'data-wording-instruction');
                } catch {
                    if (!waiting()) return;
                    this.forgetWording();
                    Object.assign(this.writing, { state: 'failed', id: null });
                }
            }, 1000);
        },
        async insertWording() {
            const field = this.writingField();
            const { key, id, text } = this.writing;
            if (this.writing.state !== 'ready' || !field) return;
            if (this.fieldText(field) !== this.writing.asked) return this.dropWording();
            const live = await this.$wire.wording(id, this.writing.step, this.writing.field, this.writing.asked).catch(() => null);
            if (this.writing.key !== key || this.writing.id !== id || this.writing.state !== 'ready') return;
            if (live?.state !== 'ready' || this.fieldText(field) !== this.writing.asked) return this.dropWording();
            this.writing = { ...this.writing, key: null, state: 'idle', text: '', id: null };
            if (field.matches('textarea')) {
                field.focus({ preventScroll: true });
                field.setRangeText(text, field.selectionStart, field.selectionEnd, 'end');
                field.dispatchEvent(new Event('input', { bubbles: true }));
            } else {
                Alpine.$data(field).placeWording(text);
            }
        },
        select(id) {
            this.selected = id;
            this.detail = !!id;
            this.caret = null;
            this.$nextTick(() => {
                const field = document.getElementById('title-' + id);
                if (field) field.select();
                else this.$root.querySelector('[data-add-step]')?.focus();
            });
        },
    }"
    x-on:input="edits++; typing = $event.target.matches('[data-change-value]') && $event.target.value !== $event.target.defaultValue" x-on:focusout="remember($event.target)"
    x-on:show-recipients.window="tab = 'recipients'; preview = false"
    x-on:recipient-count="count = $event.detail"
    x-on:select-step="$event.detail.removed && selected && selected !== $event.detail.removed ? resume(selected) : select($event.detail.id)"
    x-on:step-moved="resume(selected ?? $event.detail.id)"
    x-on:beforeunload.window="if (dirty) $event.preventDefault()"
    x-on:livewire:navigate.document="leaving($event)"
    x-bind:class="tab === 'recipients' && 'h-[calc(100dvh-var(--topbar-height)-var(--bottom-nav-height)-env(safe-area-inset-bottom))]'"
    class="flex min-h-[calc(100dvh-var(--topbar-height)-var(--bottom-nav-height)-env(safe-area-inset-bottom))] min-w-0 flex-col text-sm text-gray-950 dark:text-white"
>
    @include('sequences::components.sequence-header')

    <div x-show="tab === 'steps'" x-bind:class="writing.key && 'max-sm:pb-96'" class="flex-1 sequence-gutter bg-gray-50/70 pt-6 pb-24 max-sm:pb-44 dark:bg-black/10">
        <div class="mx-auto max-w-3xl">
            @include('sequences::components.entry')
            @if ($order === [])
                <x-filament::empty-state :contained="false" icon-color="gray" icon="lucide-list-ordered" wire:key="no-steps"
                    :heading="__('sequences::editor.empty')" :description="__('sequences::editor.empty_hint')">
                    <x-slot name="footer">
                        @include('sequences::components.add-step', ['position' => 0, 'append' => true])
                    </x-slot>
                </x-filament::empty-state>
            @endif
            <button type="button" class="fi-filter-ghost fi-set sm:hidden!" x-cloak x-show="detail && !preview"
                x-on:click="detail = false; $nextTick(() => document.getElementById('summary-' + selected)?.focus())">
                <x-filament::icon icon="lucide-arrow-left" /> {{ __('sequences::editor.all_steps') }}
            </button>
            <div x-ref="canvas" wire:sort="moveStep" wire:sort:config="{ handle: '[data-handle]', animation: $dragAnimation() }" wire:key="canvas">
                @foreach ($order as $index => $id)
                    @include('sequences::components.step', ['step' => $steps[$id]])
                @endforeach
            </div>
            @if ($order)
                <div x-show="!preview" x-bind:class="detail && 'max-sm:hidden'" class="flex flex-col items-center" wire:key="append-step">
                    <span class="h-8 w-px bg-gray-300 dark:bg-white/20"></span>
                    @include('sequences::components.add-step', ['position' => count($order), 'append' => true])
                </div>
            @endif
        </div>
    </div>

    <div x-cloak x-show="tab === 'recipients'" x-on:input.stop class="min-h-0 flex-1">
        <livewire:sequences.recipients :sequence-id="$sequenceId" :enrollment="$enrollment" />
    </div>
    @include('sequences::livewire.sequence-settings')
    @include('sequences::components.change-bar')
</div>
