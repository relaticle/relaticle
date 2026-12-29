{{-- One line of the docked change list (or the whole card, when there is one proposal).

     Expects: $step (the view model from ProposalDockView::stepViews()), $isPlan.

     Every record the footer will approve is on screen with its own x, so Approve
     never writes anything the user was not shown. --}}

@if ($step['ownLine'])
    @include('chat::livewire.chat.partials._dock-own-line', ['step' => $step])
@else
    <div class="group/line" wire:key="step-{{ $step['id'] }}">
        <div class="flex items-start gap-2.5 px-4 pb-1.5 pt-3">
            <span
                class="flex min-w-0 flex-1 items-start gap-2.5"
                @if ($step['entityIcon'] && $step['name'] !== '') data-proposal-record-chip data-record-type="{{ $step['recordType'] }}" @endif
            >
                @if ($step['entityIcon'])
                    <span
                        @class([
                            'chat-block-icon mt-px',
                            'chat-block-icon-danger' => $step['deletes'],
                        ])
                        aria-hidden="true"
                    >
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="{{ $step['entityIcon'] }}" />
                        </svg>
                    </span>
                @endif

                <span class="min-w-0 flex-1">
                    <span @class([
                        'block break-words text-sm leading-6 sm:truncate',
                        'text-gray-400 line-through dark:text-gray-500' => $step['isOut'],
                    ])>
                        @if ($step['verb'])
                            <span @class(['text-gray-500 dark:text-gray-400' => ! $step['isOut']])>{{ $step['verb'] }}</span>
                        @endif
                        <span @class(['font-semibold', 'text-gray-900 dark:text-white' => ! $step['isOut']])>{{ $step['name'] }}</span>
                    </span>

                    @if ($step['shared'] && ! $step['isOut'])
                        <span class="block pt-0.5" data-proposal-shared-values>
                            @include('chat::livewire.chat.partials._dock-line-values', ['line' => $step['shared'], 'stepId' => $step['id'], 'index' => null])
                        </span>
                    @endif
                </span>
            </span>

            @if ($step['needsOwnApproval'] && ! $isPlan)
                <span class="mt-1 inline-flex shrink-0 items-center gap-1 text-xs text-gray-500 dark:text-gray-400">
                    <x-lucide-lock class="h-3 w-3" aria-hidden="true" />
                    {{ __('Own approval') }}
                </span>
            @endif

            @if ($isPlan && ! $step['needsOwnApproval'] && ! $step['taken'])
                <button
                    type="button"
                    wire:click="toggleLeftOut(@js($step['id']))"
                    wire:loading.attr="disabled"
                    @disabled($editingFieldCode !== null)
                    @class([
                        'chat-icon-button -mt-1 pointer-fine:size-8 pointer-coarse:-my-2.5 [&>svg]:size-4' => ! $step['isLeftOut'],
                        'chat-link -mt-1 inline-flex min-h-8 pointer-coarse:-my-2.5 pointer-coarse:min-h-11 shrink-0 items-center px-1.5 text-xs text-primary-600 dark:text-primary-400' => $step['isLeftOut'],
                    ])
                    aria-label="{{ $step['isLeftOut'] ? __('Keep :name', ['name' => $step['name']]) : __('Leave out :name', ['name' => $step['name']]) }}"
                >
                    @if ($step['isLeftOut'])
                        {{ __('Keep') }}
                    @else
                        <x-lucide-x class="h-4 w-4" aria-hidden="true" />
                    @endif
                </button>
            @endif
        </div>

        @if ($step['taken'])
            <p class="chat-notice chat-notice-warning mb-3 me-4 ms-[3.125rem] flex-wrap items-baseline gap-x-2" data-proposal-left-out-note>
                <span>{{ $step['taken']['note'] }}</span>
                <button
                    type="button"
                    wire:click="keepLeftOut(@js($step['taken']['steps']))"
                    wire:loading.attr="disabled"
                    class="chat-link"
                >{{ $step['taken']['keep'] }}</button>
            </p>
        @endif

        @if (! $step['isOut'])
            @foreach ($step['warnings'] as $warning)
                <p class="mb-2 me-4 ms-[3.125rem] flex items-start gap-1.5 text-xs leading-5 text-amber-700 dark:text-amber-400" data-proposal-warning>
                    <x-lucide-triangle-alert class="mt-0.5 h-3.5 w-3.5 shrink-0" aria-hidden="true" />
                    <span>{{ $warning }}</span>
                </p>
            @endforeach
        @endif

        @if (! $step['isOut'] && $step['overwrite'])
            @include('chat::livewire.chat.partials._dock-overwrite-notice', ['notice' => $step['overwrite'], 'class' => 'mb-2 me-4 ms-[3.125rem]'])
        @endif

        @if (! $step['isOut'] && $step['repeat'])
            @include('chat::livewire.chat.partials._dock-overwrite-notice', ['notice' => $step['repeat']['text'], 'noticeUrl' => $step['repeat']['url'], 'noticeKind' => 'repeat', 'class' => 'mb-2 me-4 ms-[3.125rem]'])
        @endif

        @if (! $step['isOut'])
            @if ($step['isBatch'])
                <div class="pb-2 pe-4 ps-[3.125rem]">
                    @foreach ($step['groups'] as $group)
                        @if ($group['title'] !== '')
                            <p class="pb-0.5 pt-1.5 text-xs font-medium text-gray-500 dark:text-gray-400" data-proposal-batch-group>
                                {{ $group['title'] }} <span class="font-normal tabular-nums text-gray-500 dark:text-gray-400">&middot; {{ count($group['items']) }}</span>
                            </p>
                        @endif

                        <div class="divide-y divide-[var(--border-subtle)]">
                            @foreach ($group['items'] as $item)
                                <div class="group/row" wire:key="batch-item-{{ $step['id'] }}-{{ $item['index'] }}">
                                    <div class="flex min-h-8 items-start gap-x-3">
                                        <div class="flex min-w-0 flex-1 flex-col gap-0.5 py-1.5">
                                            <span
                                                data-proposal-batch-row
                                                @class([
                                                    'min-w-0 max-w-full break-words text-sm font-medium sm:truncate',
                                                    'text-gray-900 dark:text-white' => ! $item['isLeftOut'],
                                                    'text-gray-400 line-through dark:text-gray-500' => $item['isLeftOut'],
                                                ])
                                            >{{ $item['label'] }}</span>

                                            @if (! $item['isLeftOut'] && $item['line'] !== \Relaticle\Chat\Services\ProposalDockValues::EMPTY)
                                                <div class="min-w-0 max-w-full text-sm">
                                                    @include('chat::livewire.chat.partials._dock-line-values', ['line' => $item['line'], 'stepId' => $step['id'], 'index' => $item['index']])
                                                </div>
                                            @endif
                                        </div>

                                        @if ($item['linkedFrom'] !== null)
                                            <span class="shrink-0 py-2 text-xs text-gray-500 dark:text-gray-400">{{ __('linked from :step', ['step' => $item['linkedFrom']]) }}</span>
                                        @else
                                            <button
                                                type="button"
                                                wire:click="toggleLeftOutRow(@js($step['id']), {{ $item['index'] }})"
                                                wire:loading.attr="disabled"
                                                @disabled($editingFieldCode !== null)
                                                @class([
                                                    'chat-icon-button pointer-fine:size-8 [&>svg]:size-4' => ! $item['isLeftOut'],
                                                    'chat-link inline-flex min-h-8 pointer-coarse:min-h-11 shrink-0 items-center px-1.5 text-xs text-primary-600 dark:text-primary-400' => $item['isLeftOut'],
                                                ])
                                                aria-label="{{ $item['isLeftOut'] ? __('Keep :name', ['name' => $item['label']]) : __('Leave out :name', ['name' => $item['label']]) }}"
                                            >
                                                @if ($item['isLeftOut'])
                                                    {{ __('Keep') }}
                                                @else
                                                    <x-lucide-x class="h-4 w-4" aria-hidden="true" />
                                                @endif
                                            </button>
                                        @endif
                                    </div>

                                    @if (! $item['isLeftOut'] && $item['overwrite'])
                                        @include('chat::livewire.chat.partials._dock-overwrite-notice', ['notice' => $item['overwrite'], 'class' => 'my-1'])
                                    @endif

                                    @if (! $item['isLeftOut'] && $item['repeat'])
                                        @include('chat::livewire.chat.partials._dock-overwrite-notice', ['notice' => $item['repeat']['text'], 'noticeUrl' => $item['repeat']['url'], 'noticeKind' => 'repeat', 'class' => 'my-1'])
                                    @endif
                                </div>
                            @endforeach
                        </div>
                    @endforeach
                </div>
            @elseif ($isPlan)
                <div class="pb-2.5 pe-3 ps-[3.125rem] text-sm">
                    @include('chat::livewire.chat.partials._dock-line-values', ['line' => $step['line'], 'stepId' => $step['id'], 'index' => null])
                </div>
            @elseif ($step['rows'] !== [])
                <div class="pb-2 pe-2 ps-[3.125rem]">
                    @foreach ($step['rows'] as $row)
                        <div data-proposal-field-row>
                            @include('chat::livewire.chat.partials._dock-field', ['row' => $row, 'stepId' => $step['id'], 'clamp' => ! $step['needsOwnApproval']])
                        </div>
                    @endforeach
                </div>
            @endif
        @endif
    </div>
@endif
