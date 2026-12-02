@php
    $timezone = auth()->user()->effectiveTimezone();
    $ago = fn (?string $at): string => $at === null ? __('filament/emails/composer.rela.none') : \Illuminate\Support\Facades\Date::parse($at)->timezone($timezone)->diffForHumans();
    $summary = $this->summary;
    $status = $summary === null && ! in_array($summaryState, ['idle', 'done'], true) ? __('filament/emails/composer.rela.summary_'.$summaryState) : null;
    $metaLink = 'rounded text-xs font-medium text-primary-600 hover:underline focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary-500 disabled:cursor-wait disabled:opacity-60 dark:text-primary-400';
@endphp

<section
    aria-label="{{ __('filament/emails/composer.rela.reader_title') }}"
    class="border-b border-gray-200 px-4 sm:px-6 dark:border-white/10"
    @if ($summaryState === 'working' || $reviewing) wire:poll.2s="check" @endif
    x-data="{
        open: $persist(false).as('email.rela.open'),
        clamped: true,
        text: '', channel: null,
        init() {
            if ($wire.conversationId && window.Echo) {
                this.channel = 'chat.conversation.' + $wire.conversationId
                window.Echo.private(this.channel)
                    .listen('.stream_start', () => this.text = '')
                    .listen('.text_delta', event => this.text += event.delta || '')
                    .listen('.stream_end', () => $wire.check())
            }
        },
        destroy() { if (this.channel) window.Echo?.leave(this.channel) },
    }"
>
    <div class="flex min-h-10 items-center gap-2">
        <x-lucide-sparkles class="size-4 shrink-0 text-primary-500" aria-hidden="true" />

        <p class="min-w-0 flex-1 truncate text-sm text-gray-600 dark:text-gray-300" x-show="! open">
            @if ($summary !== null)
                {{ $summary->summary }}
            @elseif ($status !== null)
                <span role="status" class="text-gray-500 dark:text-gray-400">{{ $status }}</span>
            @else
                <span class="text-gray-500 dark:text-gray-400">{{ __('filament/emails/composer.rela.last_from_them') }} {{ $ago($facts['last_from_them']) }}</span>
            @endif
        </p>
        <p class="min-w-0 flex-1 text-sm font-medium text-gray-700 dark:text-gray-200" x-cloak x-show="open">{{ $summary !== null ? __('filament/emails/composer.rela.summary_by') : __('filament/emails/composer.rela.reader_title') }}</p>

        @if ($available && $summary === null)
            <button type="button" wire:click="summarize" @disabled($summaryState === 'working') class="{{ $metaLink }} shrink-0">{{ __('filament/emails/composer.rela.summarize') }}</button>
        @endif

        <button
            type="button"
            x-on:click="open = ! open"
            x-bind:aria-expanded="open"
            aria-controls="rela-details-{{ $this->getId() }}"
            aria-label="{{ __('filament/emails/composer.rela.details') }}"
            x-tooltip="{ content: @js(__('filament/emails/composer.rela.details')), theme: $store.theme }"
            class="-me-1.5 flex size-8 shrink-0 items-center justify-center rounded-lg text-gray-500 transition dark:text-gray-400 hover:bg-gray-100 hover:text-gray-700 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary-500 dark:hover:bg-white/10 dark:hover:text-gray-200"
        >
            <x-lucide-chevron-down class="size-4 transition" x-bind:class="open && 'rotate-180'" />
        </button>
    </div>

    <div x-cloak x-show="open" id="rela-details-{{ $this->getId() }}" class="space-y-2 pb-3">
        @if ($summary !== null)
            <div x-data="{ overflows: false }" x-effect="open && $nextTick(() => overflows = overflows || $refs.summary.scrollHeight > $refs.summary.clientHeight + 1)">
                <p x-ref="summary" x-bind:class="clamped && 'line-clamp-3'" class="text-sm leading-6 text-gray-700 dark:text-gray-200">{{ $summary->summary }}</p>
                <button type="button" x-cloak x-show="overflows" x-on:click="clamped = ! clamped" x-text="clamped ? @js(__('filament/emails/composer.rela.show_more')) : @js(__('filament/emails/composer.rela.show_less'))" class="{{ $metaLink }}"></button>
            </div>
        @elseif ($status !== null)
            <p role="status" class="text-sm text-gray-500 dark:text-gray-400">{{ $status }}</p>
        @endif

        <div class="flex flex-wrap items-center gap-x-1.5 gap-y-1 text-xs text-gray-500 dark:text-gray-400">
            @foreach (['last_from_them', 'last_from_us'] as $field)
                <dl class="flex gap-1"><dt>{{ __('filament/emails/composer.rela.'.$field) }}</dt><dd class="text-gray-700 dark:text-gray-200">{{ $ago($facts[$field]) }}</dd></dl>
                <span aria-hidden="true">·</span>
            @endforeach
            @if ($facts['waiting_days'] > 0)
                <dl class="flex gap-1"><dt>{{ __('filament/emails/composer.rela.waiting') }}</dt><dd class="text-gray-700 dark:text-gray-200">{{ trans_choice('filament/emails/composer.rela.business_days', $facts['waiting_days'], ['count' => $facts['waiting_days']]) }}</dd></dl>
                <span aria-hidden="true">·</span>
            @endif
            @if ($facts['next_meeting'] !== null)
                <dl class="flex gap-1"><dt>{{ __('filament/emails/composer.rela.next_meeting') }}</dt><dd class="text-gray-700 dark:text-gray-200">{{ $facts['next_meeting']['title'] }}, {{ $ago($facts['next_meeting']['starts_at']) }}</dd></dl>
                <span aria-hidden="true">·</span>
            @endif
            @if ($facts['opportunity'] !== null)
                <dl class="flex gap-1"><dt>{{ $facts['opportunity']['name'] }}</dt><dd class="text-gray-700 dark:text-gray-200">{{ $facts['opportunity']['stage'] }}</dd></dl>
                <span aria-hidden="true">·</span>
            @endif
            <span>{{ trans_choice('filament/emails/composer.rela.summary_source', $facts['count'], ['count' => $facts['count']]) }}</span>
        </div>

        @if ($available)
            <button type="button" wire:click="suggest" @disabled($reviewing) class="{{ $metaLink }}">{{ __('filament/emails/composer.rela.suggest') }}</button>
        @endif
    </div>

    @if ($reviewing)
        <div class="space-y-1 pb-3">
            <p role="status" class="text-xs text-gray-500 dark:text-gray-400">{{ __('filament/emails/composer.rela.reviewing') }}</p>
            <p x-text="text" class="whitespace-pre-wrap text-sm text-gray-700 dark:text-gray-200"></p>
        </div>
    @elseif (filled($lastReply))
        <div class="prose prose-sm max-w-none pb-3 dark:prose-invert">{!! \Illuminate\Support\Str::markdown($lastReply, ['html_input' => 'strip', 'allow_unsafe_links' => false]) !!}</div>
    @endif
    @if (! $reviewing && $plans->isNotEmpty())
        <div class="space-y-2 pb-3">
            @foreach ($plans as $plan)
                <livewire:chat.proposal-card :initial-pending-action-id="$plan->getKey()" context="email-reader" :key="'email-plan-'.$plan->getKey()" />
            @endforeach
        </div>
    @endif
</section>
