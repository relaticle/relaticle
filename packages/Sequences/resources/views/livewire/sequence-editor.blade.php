@use('Illuminate\Support\Number')
@use('Relaticle\EmailIntegration\Services\ForwardAttachmentCopyService')
@use('Relaticle\Sequences\Data\Variable')
@use('Relaticle\Sequences\Livewire\SequenceEditor')

@php
    $version = $sequence->publishedVersion;
    $waiting = ! in_array($authority['state'], ['tasks', 'active', 'draft'], true) || $authority['unreviewed'] || $authority['unavailable'];
    $stageRemoved = array_diff($sequence->draft->exitStages, array_keys($stages)) !== [];
    $attention = $waiting || $stageRemoved;
    $triggerHeld = in_array($entry['state'], ['fallback', 'blocked'], true);
    $unattended = $authority['state'] !== 'tasks' || $authority['earlier'];
@endphp

<div data-sequence-editor="{{ $sequenceId }}"
    data-stored="{{ $sequence->revision === $revision ? json_encode(['saved' => ['exit_stages' => array_values(array_intersect($sequence->draft->exitStages, array_keys($stages)))] + $sequence->draft->toArray(), 'published' => $version?->definition]) : '' }}"
    x-data="{
        tab: @js($tab), count: null, preview: false, selected: null, detail: false, caret: null, edits: 0,
        current: null, saved: null, published: null, typing: false, fresh: [], announced: false,
        timer: null, tried: null, attempt: null, failed: false,
        entry: window.navigation?.currentEntry?.key, returning: null, going: false,
        variables: @js(array_map(static fn ($variable) => $variable->toArray(), $variables)),
        scopes: @js(__('sequences::variables.scopes')),
        fieldTexts: @js(['unknown' => __('sequences::variables.unknown_chip'), 'protected' => __('sequences::variables.protected'), 'fallback' => __('sequences::variables.fallback'), 'mark' => Variable::AI_MARK]),
        stepTexts: @js(__('sequences::variables.step')),
        media: @js(['max' => ForwardAttachmentCopyService::MAX_ATTACHMENT_BYTES, 'tooLarge' => __('filament/emails/composer.notifications.attachment_too_large.body', [
            'max' => Number::fileSize(ForwardAttachmentCopyService::MAX_ATTACHMENT_BYTES), 'total' => Number::fileSize(ForwardAttachmentCopyService::MAX_ATTACHMENTS_TOTAL_BYTES),
        ])]),
        get dirty() { return this.typing || this.current !== this.saved },
        get differs() { return this.typing || this.current !== this.published },
        get publishing() { return this.$wire.order.length > 0 && this.differs },
        get pending() { return this.publishing && (this.tab !== 'recipients' || !this.published) },
        get state() {
            if (this.$wire.conflictRevision) return 'conflict';
            if (!this.dirty) return 'saved';
            if (this.failed) return 'failed';
            return this.$wire.refusal ? 'refused' : 'saving';
        },
        outline({ steps, days, exit_stages, ...rest }) {
            const tidy = value => Array.isArray(value) ? value.map(tidy)
                : value && typeof value === 'object' ? tidy(Object.entries(value).sort(([a], [b]) => a < b ? -1 : 1))
                : String(value ?? '');
            const rows = steps.map(({ variables, body, subject, prompts, ...step }) => [step, subject?.trim(), this.markup(body), (prompts ?? []).filter(({ id }) => body?.includes(id))]);
            return JSON.stringify(tidy([rest, [...days].sort(), [...exit_stages].sort(), rows]));
        },
        markup(html) {
            const { content } = Object.assign(document.createElement('template'), { innerHTML: html });
            content.querySelectorAll('a').forEach(link => link.getAttributeNames().forEach(name => name === 'href' || link.removeAttribute(name)));
            const holder = document.createElement('div');
            holder.append(content);
            return holder.textContent.trim() || holder.querySelector('img') ? holder.innerHTML : '';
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
        queue() {
            clearTimeout(this.timer);
            this.timer = setTimeout(() => document.body.classList.contains('sorting') ? this.queue() : this.save(), 1000);
        },
        save() {
            clearTimeout(this.timer);
            if (this.$wire.conflictRevision) return Promise.resolve();
            const { typing } = this;
            if (typing) this.$root.querySelector('[data-change-value]:focus')?.dispatchEvent(new Event('change', { bubbles: true }));
            if (!this.dirty || !typing && this.current === this.tried) return this.attempt;
            this.failed = !navigator.onLine;
            if (this.failed) return Promise.resolve();
            this.tried = this.current;
            return this.attempt = this.$wire.saveDraft().catch(() => {});
        },
        get scroller() {
            const layout = document.querySelector('.fi-layout');
            return getComputedStyle(layout).overflowY === 'visible' ? document.scrollingElement : layout;
        },
        land(done, place) {
            done.then(() => document.querySelector(place)?.focus(), () => {});
        },
        // The email whose subject a later email of one conversation answers, as Conversation::opener() finds it.
        answers(id) {
            const { order, steps, settings } = this.$wire;
            const first = settings.one_conversation ? order.findIndex(step => steps[step]?.kind === 'email' && steps[step].subject?.trim()) : -1;
            return first >= 0 && order.indexOf(id) > first ? order[first] : null;
        },
        holdsAi(id) {
            const { prompts, body } = this.$wire.steps[id] ?? {};
            return (prompts ?? []).some(prompt => body?.includes(prompt.id));
        },
        variablesFor(id) {
            const earlier = {};
            for (const { id: prompt, instruction } of this.$wire.steps[id]?.prompts ?? []) {
                earlier[`ai.${prompt}`] = { path: `ai.${prompt}`, scope: 'ai', label: instruction, protected: false, fallback: false };
            }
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
            this.$watch(() => this.written(), current => {
                this.current = current;
                this.queue();
            });
            this.$wire.$interceptMessage(({ message, onSuccess, onFailure, onError }) => {
                const edits = this.edits;
                const actions = [...message.actions].map(action => action.name);
                const moving = actions.includes('moveStep') || actions.includes('undoMove');
                const saving = actions.includes('saveDraft');
                const reloading = actions.includes('reloadDraft') || actions.includes('discardChanges');
                if (moving) {
                    onError(() => this.restoreOrder());
                    onFailure(() => this.restoreOrder());
                }
                if (saving) {
                    const fail = () => {
                        this.failed = true;
                        this.tried = null;
                    };
                    onError(fail);
                    onFailure(fail);
                }
                onSuccess(({ onSync, onMorphed }) => {
                    if (moving || actions.includes('removeStep')) this.remember(document.activeElement);
                    if ((saving || this.edits !== edits) && !reloading && !actions.includes('follow')) {
                        const rows = structuredClone(Alpine.raw(this.$wire.steps));
                        onSync(() => {
                            for (const id of this.$wire.order) {
                                if (!rows[id]) continue;
                                for (const field of @js([...SequenceEditor::TYPED, 'prompts'])) this.$wire.steps[id][field] = rows[id][field];
                            }
                        });
                    }
                    const { scroller } = this;
                    const scrollTop = scroller.scrollTop;
                    onMorphed(() => {
                        if (moving) scroller.scrollTop = scrollTop;
                        if (actions.includes('toggleEnabled')) (this.control('enable').offsetParent ? this.control('enable') : this.control('next')).focus();
                        if (this.edits === edits) this.typing = false;
                        if (reloading) {
                            this.preview = this.detail = false;
                            this.selected = this.caret = null;
                        }
                        this.compare();
                        if (!this.dirty) this.tried = null;
                        else if (this.current !== this.tried) this.queue();
                        if (saving) this.announced = false;
                        if (actions.includes('replaceDraft') || actions.includes('publish')) this.$nextTick(() => this.settle(actions.includes('publish')));
                    });
                });
            });
        },
        settle(published) {
            const next = this.$wire.conflictRevision ? 'conflict' : this.publishing ? 'publish' : published ? 'next' : 'live-status';
            this.announced = published && !this.publishing;
            requestAnimationFrame(() => {
                if ([document.body, this.control('publish')].includes(document.activeElement)) this.control(next)?.focus();
            });
        },
        control(name) {
            return this.$root.querySelector(`[data-${name}]`);
        },
        // Each step is as tall as its tools, so the one in view keeps its place on the screen.
        look(preview) {
            const { scroller } = this;
            const edge = this.$refs.header.getBoundingClientRect().bottom;
            const seen = [...this.$refs.canvas.children].filter(step => {
                const { top, bottom } = step.lastElementChild.getBoundingClientRect();
                return bottom > edge && top < innerHeight;
            });
            const card = (seen.find(step => step.dataset.sequenceStep === this.selected) ?? seen[0])?.lastElementChild;
            const place = card?.getBoundingClientRect().top;
            this.tab = 'steps';
            this.preview = preview;
            this.$nextTick(() => {
                scroller.scrollTop = card?.offsetHeight ? scroller.scrollTop + card.getBoundingClientRect().top - place : 0;
                if (!preview) this.resume();
            });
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
        async leaving(event) {
            if (this.returning && event.detail.history) {
                event.preventDefault();
                this.returning = this.returning();
                return;
            }
            if (!this.dirty) return;
            event.preventDefault();
            if (this.going) return;
            this.going = true;
            const { url, history: back } = event.detail;
            const place = window.navigation?.currentEntry?.key;
            if (back) {
                await new Promise(resolve => {
                    this.returning = resolve;
                    if (this.entry) window.navigation.traverseTo(this.entry);
                    else history.forward();
                });
            }
            await this.save();
            this.going = false;
            if (this.dirty && !confirm(@js(__('sequences::editor.leave')))) return;
            this.typing = false;
            this.saved = this.current;
            if (!back) Livewire.navigate(url);
            else if (place) window.navigation.traverseTo(place);
            else history.back();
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
                    field.scrollIntoView({ block: 'nearest', inline: 'nearest' });
                } else if (id) {
                    document.getElementById('handle-' + id)?.focus({ preventScroll: true });
                }
            });
        },
        reveal(ids) {
            this.fresh = ids;
            this.$nextTick(() => this.$root.querySelector(`[data-sequence-step='${ids[0]}'] article`)?.scrollIntoView({ block: 'nearest' }));
        },
        select(id, write = true) {
            this.selected = id;
            this.detail = !!id;
            this.caret = null;
            this.$nextTick(() => {
                const field = document.getElementById('title-' + id);
                if (write) field?.select();
                else document.getElementById('heading-' + id)?.focus({ preventScroll: true });
                if (field && window.phoneScreen.matches) this.scroller.scrollTop = 0;
                else field?.closest('article').scrollIntoView({ block: 'nearest' });
                if (!field) this.$root.querySelector('[data-add-step]')?.focus();
            });
        },
    }"
    x-on:input="edits++; fresh = []; typing = $event.target.matches('[data-change-value]') && $event.target.value !== $event.target.defaultValue; queue()" x-on:focusout="remember($event.target)"
    x-on:show-recipients.window="tab = 'recipients'; preview = false"
    x-on:recipient-count="count = $event.detail"
    x-on:select-step="$event.detail.removed && selected && selected !== $event.detail.removed ? resume(selected) : select($event.detail.id)"
    x-on:steps-changed="reveal($event.detail.ids)"
    x-on:ai-write-completed.window="$event.detail.entityType?.startsWith('sequence') && $wire.follow(dirty)"
    x-on:chat-sending.window="fresh = []; dirty && !$wire.conflictRevision && $event.detail.waitFor(save())"
    x-on:step-moved="resume(selected ?? $event.detail.id)"
    x-on:online.window="failed && save()"
    x-on:visibilitychange.document="document.hidden && save()"
    x-on:beforeunload.window="if (dirty) { save(); $event.preventDefault() }"
    x-on:livewire:navigate.document="leaving($event)"
    x-bind:class="tab === 'recipients' && 'h-[calc(100dvh-var(--topbar-height)-var(--bottom-nav-height)-env(safe-area-inset-bottom))]'"
    class="flex min-h-[calc(100dvh-var(--topbar-height)-var(--bottom-nav-height)-env(safe-area-inset-bottom))] min-w-0 flex-col text-sm text-gray-950 dark:text-white"
>
    @include('sequences::components.sequence-header')

    <div x-show="tab === 'steps'" class="flex-1 sequence-gutter bg-gray-50/70 pt-6 pb-10 dark:bg-black/10">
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
            <button hidden type="button" class="fi-filter-ghost fi-set sm:hidden!" x-bind:hidden="!detail || preview"
                x-on:click="detail = false; $nextTick(() => document.getElementById('summary-' + selected)?.focus())">
                <x-filament::icon icon="lucide-arrow-left" /> {{ __('sequences::editor.all_steps') }}
            </button>
            <div x-ref="canvas" wire:sort="moveStep" wire:sort:config="{ handle: '[data-handle]', animation: $dragAnimation() }" wire:key="canvas">
                @foreach ($order as $index => $id)
                    @include('sequences::components.step', ['step' => $steps[$id]])
                @endforeach
            </div>
            @if ($order)
                <div x-bind:hidden="preview" x-bind:class="detail && 'max-sm:hidden'" class="flex flex-col items-center" wire:key="append-step">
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
</div>
