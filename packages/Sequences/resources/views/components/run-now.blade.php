@use('Relaticle\Sequences\Data\AutomationHold')
@use('Relaticle\Sequences\Exceptions\DeliveryWaiting')
@use('Relaticle\Sequences\Filament\Pages\EditSequence')
@use('Relaticle\Sequences\Models\SequenceMessage')
@use('Relaticle\Sequences\Models\SequenceSignal')

@php
    $place = array_search($progress['currentStep'], array_column($progress['steps'], 'id'), true);
    $now = $place === false || $active->ended_at || $progress['state'] === 'pending' ? null : $progress['steps'][$place];
    $planned = $now ? $progress['dates'][$now->id]->planned_at->setTimezone($zone) : null;
    $mail = $progress['message'];
    $waits = $progress['wait'] && ($mail || ! in_array($progress['wait'], [SequenceMessage::APPROVAL, SequenceMessage::OUTBOX], true));
    $writing = $mail && $mail['canApprove'] && $editing === $mail['id'];
    $explained = $progress['match'] || $progress['hold'] || $progress['change'] || $progress['automation'] || $progress['state'] === 'failed';
@endphp

<section data-run-now class="sequence-card sequence-now">
    @if ($progress['exit'])
        <p data-run-exit="{{ $progress['exit'] }}" class="flex flex-wrap items-center gap-x-2 gap-y-1 p-4">
            <span class="text-gray-500 dark:text-gray-400">{{ __('sequences::report.exit_label') }}</span>
            <span class="font-medium">{{ $last === 'unanswered' ? __('sequences::endings.unanswered') : __('sequences::report.exit.'.$progress['exit']) }}</span>
            @if ($active->ended_at)
                <time class="text-xs text-gray-500 max-sm:order-last max-sm:basis-full sm:ms-auto dark:text-gray-400" datetime="{{ $active->ended_at->toIso8601String() }}">{{ __('sequences::report.ended_at', ['time' => $active->ended_at->setTimezone($zone)->translatedFormat(__('formats.php.date_time'))]) }}</time>
            @endif
            @if ($progress['cause'])
                <span data-run-cause class="basis-full text-gray-600 wrap-anywhere dark:text-gray-300">{{ $progress['cause'] }}</span>
            @endif
        </p>
    @elseif ($now)
        <div class="p-4">
            <p class="sequence-hint flex flex-wrap items-center gap-x-2 gap-y-1">
                <span>{{ __('sequences::progress.step_of', ['number' => $place + 1, 'total' => count($progress['steps'])]) }} · {{ $now->label() }}</span>
                @if ($active->isOverdue(auth()->user()->effectiveTimezone()))
                    <x-filament::badge size="sm" color="danger">{{ __('sequences::progress.overdue') }}</x-filament::badge>
                @endif
                <time class="max-sm:basis-full sm:ms-auto" datetime="{{ $planned->toIso8601String() }}">{{ __('sequences::progress.planned') }} · {{ $planned->translatedFormat('D '.__('formats.php.date_time')) }}</time>
            </p>
            <h3 class="mt-1 text-base font-semibold wrap-anywhere">{{ $now->title }}</h3>
            @if ($now->notes)
                <p data-run-notes class="mt-1 whitespace-pre-wrap wrap-anywhere">{{ $now->notes }}</p>
            @endif
            @if ($progress['cause'] && ! $explained)
                <p data-run-cause class="mt-1 text-gray-600 wrap-anywhere dark:text-gray-300">{{ $progress['cause'] }}</p>
            @endif
            @if ($progress['next'] && ! $explained && ! $waits)
                <p data-run-next class="mt-1 text-gray-600 wrap-anywhere dark:text-gray-300">{{ $progress['next'] }}</p>
            @endif
        </div>
    @endif
    @if ($progress['state'] === 'pending')
        <x-filament::callout color="warning" icon="lucide-circle-alert" :description="$progress['overlaps'] ? __('sequences::progress.overlap_with') : __('sequences::progress.overlap')">
            <x-slot name="footer">
                <div class="grid w-full gap-3 text-gray-700 dark:text-gray-300">
                    @if ($progress['overlaps'])
                        <ul data-overlaps class="space-y-1">
                            @foreach ($progress['overlaps'] as $overlap)
                                <li><a wire:navigate href="{{ EditSequence::getUrl(['sequenceId' => $overlap['sequence_id'], 'tab' => 'recipients', 'enrollment' => $overlap['id']]) }}" class="font-medium text-gray-950 underline underline-offset-2 wrap-anywhere dark:text-white">{{ $overlap['name'] }}</a></li>
                            @endforeach
                        </ul>
                    @endif
                    @if ($progress['canResolve'])
                        <div class="flex flex-wrap gap-2">
                            <x-filament::button size="sm" wire:click="resolve('{{ $active->id }}', true)" wire:loading.attr="disabled" :disabled="$errors->has('review')">{{ __('sequences::progress.approve') }}</x-filament::button>
                            <x-filament::button size="sm" color="gray" wire:click="resolve('{{ $active->id }}', false)" wire:loading.attr="disabled">{{ __('sequences::progress.dismiss') }}</x-filament::button>
                        </div>
                    @else
                        <p>{{ $progress['next'] }}</p>
                    @endif
                </div>
            </x-slot>
        </x-filament::callout>
    @elseif ($progress['match'])
        @php($match = $progress['match'])
        @php($asked = $match['doubt'] === 'new_email' ? 'new_email' : $match['kind'])
        <x-filament::callout color="warning" icon="lucide-circle-help" role="alert" data-match="{{ $match['id'] }}"
            :heading="__('sequences::endings.ask.'.$asked)"
            :description="SequenceSignal::question($match['kind'], $match['doubt'])">
            <x-slot name="footer">
                <div class="grid w-full gap-3 text-gray-700 dark:text-gray-300">
                    @if ($match['detail'])
                        <p class="font-medium wrap-anywhere text-gray-950 dark:text-white" data-match-detail>{{ $match['detail'] }}</p>
                    @endif
                    <div class="flex flex-wrap items-center gap-2">
                        @if ($progress['canResolve'])
                            <x-filament::button size="sm" data-confirm-match wire:loading.attr="disabled" wire:click="confirmMatch('{{ $active->id }}', '{{ $match['id'] }}')">
                                {{ __('sequences::endings.'.($match['kind'] === 'bounce' ? 'yes_bounce' : 'yes')) }}
                            </x-filament::button>
                        @endif
                        @if ($match['canDecline'])
                            <x-filament::button size="sm" color="gray" data-decline-match wire:loading.attr="disabled" wire:click="declineMatch('{{ $active->id }}', '{{ $match['id'] }}')">
                                {{ __('sequences::endings.no') }}
                            </x-filament::button>
                        @endif
                        @unless ($progress['canResolve'])
                            <p>{{ __('sequences::progress.match_owner') }}</p>
                        @endunless
                    </div>
                    @if ($progress['wakeAt'])
                        <p data-match-deadline>{{ __('sequences::endings.deadline', ['date' => $progress['wakeAt']->setTimezone($zone)->translatedFormat('D '.__('formats.php.date'))]) }}</p>
                    @endif
                </div>
            </x-slot>
        </x-filament::callout>
    @elseif ($progress['hold'])
        @php($hold = $progress['hold'])
        <x-filament::callout color="warning" icon="lucide-shield-alert" role="alert" data-held-step="{{ $hold->stepId }}"
            :heading="__('sequences::variables.held')" :description="__('sequences::variables.'.($hold->changes ? 'held_changes' : 'held_values'))">
            <x-slot name="footer">
                <div class="grid w-full gap-3 text-gray-700 dark:text-gray-300">
                    @if ($hold->changes)
                        <dl class="divide-y divide-warning-600/20 dark:divide-warning-400/30">
                            @foreach ($hold->changeTexts() as $path => $change)
                                <div class="chat-field" data-change="{{ $path }}">
                                    <dt class="chat-field-label whitespace-normal" title="{{ $change['label'] }}">{{ $change['label'] }}</dt>
                                    <dd class="chat-field-value flex flex-wrap items-center gap-x-2 gap-y-1">
                                        <span><span class="text-xs">{{ __('sequences::variables.approved') }}</span> <span data-approved class="font-medium">{{ $change['approved'] ?? __('sequences::variables.empty') }}</span></span>
                                        <span class="inline-flex min-w-0 items-center gap-2"><x-filament::icon icon="lucide-arrow-right" class="size-3 shrink-0" />
                                            <span><span class="text-xs">{{ __('sequences::variables.now') }}</span> <span data-current class="font-semibold">{{ $change['current'] ?? __('sequences::variables.empty') }}</span></span></span>
                                    </dd>
                                </div>
                            @endforeach
                        </dl>
                    @endif
                    @if ($hold->changes && $hold->edit)
                        <p data-hold-edited>{{ __('sequences::variables.held_edited') }}</p>
                    @endif
                    @foreach ($hold->reasonTexts() as $reason)
                        <p class="flex items-start gap-2"><x-filament::icon icon="lucide-circle-alert" class="mt-0.5 size-4 shrink-0 text-warning-600 dark:text-warning-400" />{{ $reason }}</p>
                    @endforeach
                    <div class="flex flex-wrap items-center gap-2">
                        @if (! $progress['canResolve'])
                            <p>{{ __('sequences::variables.review_owner') }}</p>
                        @elseif ($hold->changes)
                            <x-filament::button size="sm" data-accept-values wire:loading.attr="disabled"
                                wire:click="review('{{ $active->id }}', '{{ $hold->stepId }}', '{{ $hold->hold() }}')">
                                {{ __('sequences::variables.accept') }}
                            </x-filament::button>
                        @else
                            <x-filament::button size="sm" data-retry-reminder wire:loading.attr="disabled"
                                wire:click="retry('{{ $active->id }}', '{{ $progress['currentStep'] }}', '{{ $progress['expectedEvent'] }}')">
                                {{ __('sequences::variables.check_again') }}
                            </x-filament::button>
                        @endif
                    </div>
                </div>
            </x-slot>
        </x-filament::callout>
    @elseif ($progress['change'])
        @include('sequences::components.record-change', ['change' => $progress['change'], 'enrollment' => $active])
    @elseif ($progress['automation'])
        <x-filament::callout color="warning" icon="lucide-shield-alert" role="alert" data-automation-hold="{{ $progress['automation'] }}" data-recovery="{{ $progress['recovery'] }}"
            :heading="__('sequences::authority.held')" :description="$progress['automationText']">
            <x-slot name="footer">
                @if ($progress['automation'] !== AutomationHold::UNCERTAIN)
                    @if ($progress['canResolve'])
                        <x-filament::button size="sm" data-retry-reminder wire:loading.attr="disabled"
                            wire:click="retry('{{ $active->id }}', '{{ $progress['currentStep'] }}', '{{ $progress['expectedEvent'] }}')">
                            {{ __('sequences::variables.check_again') }}
                        </x-filament::button>
                    @else
                        <p class="text-gray-700 dark:text-gray-300">{{ __('sequences::authority.retry_owner') }}</p>
                    @endif
                @endif
                @unless (in_array($progress['automation'], [...AutomationHold::CONNECTION, ...AutomationHold::SETTLED_ON_RUN, AutomationHold::STEP], true))
                    <x-filament::button size="sm" color="gray" data-open-settings x-on:click="tab = 'settings'; preview = false">{{ __('sequences::authority.open_settings') }}</x-filament::button>
                @endunless
            </x-slot>
        </x-filament::callout>
    @elseif ($progress['wait'] && ! in_array($progress['wait'], [SequenceMessage::APPROVAL, SequenceMessage::OUTBOX], true))
        <x-filament::callout icon="lucide-refresh-cw" role="status" data-delivery-wait="{{ $progress['wait'] }}" :description="DeliveryWaiting::text($progress['wait'])">
            <x-slot name="footer">
                <x-filament::button size="sm" color="gray" wire:click="$refresh">{{ __('sequences::progress.refresh') }}</x-filament::button>
            </x-slot>
        </x-filament::callout>
    @elseif ($progress['state'] === 'failed')
        <x-filament::callout color="warning" icon="lucide-circle-alert" role="alert" :heading="__('sequences::progress.failed_heading')" :description="$recovery">
            <x-slot name="footer">
                @if ($progress['canResolve'])
                    <x-filament::button size="sm" data-retry-reminder wire:loading.attr="disabled"
                        wire:click="retry('{{ $active->id }}', '{{ $progress['currentStep'] }}', '{{ $progress['expectedEvent'] }}')">
                        {{ __('sequences::progress.retry_task') }}
                    </x-filament::button>
                @else
                    <p class="text-gray-700 dark:text-gray-300">{{ __('sequences::progress.retry_owner') }}</p>
                @endif
            </x-slot>
        </x-filament::callout>
    @elseif ($progress['state'] === 'waiting' && $progress['wait'] === null && $progress['wakeAt'] && in_array($last, ['retrying', 'retried']))
        <x-filament::callout icon="lucide-clock-3" role="status"
            :description="__('sequences::progress.retry_at', ['time' => $progress['wakeAt']->setTimezone($zone)->translatedFormat(__('formats.php.date_time')).' · '.str_replace('_', ' ', $zone)])">
            <x-slot name="footer">
                <x-filament::button size="sm" color="gray" wire:click="$refresh">{{ __('sequences::progress.refresh') }}</x-filament::button>
            </x-slot>
        </x-filament::callout>
    @endif
    @if ($mail)
        @include('sequences::components.message-review', ['enrollment' => $active, 'editing' => $writing])
    @endif
    @if ($now && ! $mail && trim(strip_tags($current = view('sequences::components.run-step-text', ['step' => $now, 'notes' => false, 'progress' => $progress, 'zone' => $zone])->render())))
        <div class="p-4">{!! $current !!}</div>
    @endif
    @unless (in_array($progress['state'], ['pending', 'dismissed'], true))
        <div class="sequence-now-actions" @if ($writing) hidden @endif>
            @includeWhen($mail && ! $writing, 'sequences::components.message-decision', ['enrollment' => $active])
            <livewire:sequences.step-controls :enrollment-id="$active->id" :progress="true" :key="'progress-'.$active->id.'-'.$progress['events']->count()" />
        </div>
    @endunless
</section>
