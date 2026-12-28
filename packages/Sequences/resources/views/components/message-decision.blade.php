@use('Relaticle\Sequences\Models\SequenceMessage')

@php
    $asked = match (true) {
        $progress['canResolve'] || $enrollment->ended_at => null,
        $mail['state'] === SequenceMessage::UNCERTAIN => 'settle_owner',
        $progress['wait'] === SequenceMessage::APPROVAL => 'review_owner',
        default => null,
    };
@endphp

@if ($asked)
    <p data-decision-hint data-approve-owner class="sequence-hint basis-full leading-5 text-pretty">{{ __('sequences::delivery.'.$asked, ['name' => $members[$enrollment->owner_id] ?? __('sequences::sequences.former_member')]) }}</p>
@elseif ($mail['canApprove'])
    <p data-decision-hint id="review-hint-{{ $mail['id'] }}" class="sequence-hint basis-full leading-5 text-pretty">{{ __('sequences::delivery.review_hint') }}</p>
    <div data-message-decision role="group" aria-labelledby="message-{{ $mail['id'] }}" class="flex flex-wrap gap-2 max-sm:basis-full">
        <x-filament::button size="sm" icon="lucide-send" class="max-sm:grow" data-approve-message wire:loading.attr="disabled" aria-describedby="review-hint-{{ $mail['id'] }}"
            wire:click="approve('{{ $enrollment->id }}', '{{ $mail['id'] }}', '{{ $mail['revision'] }}')">
            {{ __('sequences::delivery.approve') }}
        </x-filament::button>
        <x-filament::button size="sm" color="gray" icon="lucide-pencil" class="max-sm:grow" data-edit-message wire:loading.attr="disabled" wire:click="edit('{{ $mail['id'] }}')">{{ __('sequences::delivery.edit') }}</x-filament::button>
    </div>
@elseif ($mail['canSettle'])
    <div data-message-decision x-data="{
            choice: '', trigger: null,
            choose(event, value) {
                this.trigger = event.currentTarget;
                this.choice = value;
                this.$nextTick(() => {
                    this.$refs.form.querySelector('input:enabled, [type=submit]').focus();
                    this.$refs.form.scrollIntoView({ block: 'nearest' });
                });
            },
            cancel() {
                this.choice = '';
                this.$nextTick(() => this.trigger?.focus());
            },
        }" class="max-sm:basis-full" x-bind:class="choice && 'basis-full'" x-on:keydown.escape="if (choice) { $event.stopPropagation(); $event.preventDefault(); cancel() }">
        <div role="group" aria-labelledby="message-{{ $mail['id'] }}" x-bind:hidden="choice !== ''" class="flex flex-wrap gap-2">
            <x-filament::button type="button" size="sm" class="max-sm:grow" data-mark-sent x-on:click="choose($event, 'sent')">{{ __('sequences::delivery.mark_sent') }}</x-filament::button>
            <x-filament::button type="button" size="sm" color="gray" class="max-sm:grow" data-resend-message x-on:click="choose($event, 'resend')">{{ __('sequences::delivery.resend') }}</x-filament::button>
        </div>
        <form x-cloak x-ref="form" data-step-form data-settle-form x-bind:class="choice ? 'flex' : 'hidden'" x-bind:aria-label="choice === 'sent' ? @js(__('sequences::delivery.mark_sent')) : @js(__('sequences::delivery.resend'))"
            class="flex-wrap items-end justify-end gap-2 rounded-lg bg-gray-50 p-3 text-sm dark:bg-white/5"
            x-on:submit.prevent="$wire.settle('{{ $enrollment->id }}', '{{ $mail['id'] }}', choice, choice === 'sent' ? $refs.sentAt.value : null)">
            <p class="basis-full font-medium text-gray-950 dark:text-white" x-text="choice === 'sent' ? @js(__('sequences::delivery.mark_sent')) : @js(__('sequences::delivery.resend'))"></p>
            <p class="basis-full text-pretty" x-text="choice === 'sent' ? @js(__('sequences::delivery.mark_sent_hint')) : @js(__('sequences::delivery.resend_hint'))"></p>
            <label class="min-w-0 flex-1 basis-56 max-sm:basis-full" x-bind:hidden="choice !== 'sent'">
                <span class="sequence-hint mb-1 block font-medium">{{ __('sequences::delivery.sent_at') }} · {{ str_replace('_', ' ', $zone) }}</span>
                <x-filament::input.wrapper>
                    <x-filament::input type="datetime-local" x-ref="sentAt" data-sent-at required x-bind:disabled="choice !== 'sent'"
                        :max="now()->setTimezone($zone)->format('Y-m-d\TH:i')" :value="now()->setTimezone($zone)->format('Y-m-d\TH:i')" />
                </x-filament::input.wrapper>
            </label>
            <x-filament::button type="button" size="sm" color="gray" x-on:click="cancel()">{{ __('sequences::work.cancel') }}</x-filament::button>
            <x-filament::button type="submit" size="sm" data-confirm-settle wire:loading.attr="disabled">{{ __('sequences::work.confirm') }}</x-filament::button>
        </form>
    </div>
@endif
