@use('Relaticle\Sequences\Data\SequenceOperation')
@use('Relaticle\Sequences\Filament\Pages\EditSequence')

@php($running = isset($batch['finished']))
@php($finished = $batch['finished'] ?? false)
<div data-batch wire:key="batch" class="min-h-0 flex-1 overflow-y-auto" x-bind:inert="retryStart" wire:loading.attr="inert" wire:target="start">
    @unless ($running)
        <label class="sequence-gutter flex min-h-12 items-center justify-between gap-3 border-b border-gray-100 py-1.5 dark:border-white/10">
            <span class="sequence-hint w-22 shrink-0">{{ __('sequences::enroll.sequence') }}</span>
            <x-filament::input.wrapper class="min-w-0 flex-1">@include('sequences::components.enroll-version')</x-filament::input.wrapper>
        </label>
    @endunless
    <x-sequences::enrollment-options rows :$version :$mailbox :$choices :$closed :last="$lastEmail"
        :fixed="$running ? \Illuminate\Support\Facades\Date::parse($startsOn ?: 'today')->translatedFormat('D, '.__('formats.php.date')) : false" />
    @if ($running)
        <div class="sequence-gutter space-y-2 border-t border-gray-100 py-4 dark:border-white/10" @unless ($finished) wire:poll.2s @endunless>
            <div role="progressbar" aria-label="{{ __('sequences::bulk.progress') }}" aria-valuemin="0" aria-valuemax="{{ $batch['total'] }}" aria-valuenow="{{ $batch['done'] }}" class="h-1.5 overflow-hidden rounded-full bg-gray-100 dark:bg-white/10">
                <div class="h-full rounded-full bg-primary-600 transition-[width] motion-reduce:transition-none dark:bg-primary-500" style="width: {{ round($batch['done'] / $batch['total'] * 100, 1) }}%"></div>
            </div>
            <p data-batch-totals role="status" class="flex flex-wrap gap-x-1.5 tabular-nums">
                @foreach (['started', 'review', 'skipped'] as $total)
                    @unless ($loop->first)<span aria-hidden="true" class="text-gray-400">·</span>@endunless
                    <span data-batch-total="{{ $total }}">{{ trans_choice('sequences::bulk.'.$total, $batch[$total], ['count' => Number::format($batch[$total])]) }}</span>
                @endforeach
            </p>
            @if (! $finished)
                <p class="sequence-hint">{{ __('sequences::bulk.goes_on') }}</p>
            @elseif ($batch['review'] > SequenceOperation::MAX_RECORDS)
                <p class="sequence-hint">{{ __('sequences::bulk.review_part', ['max' => SequenceOperation::MAX_RECORDS]) }}</p>
            @endif
            @if ($finished && $batch['skipped'] > 0)
                <button type="button" class="sequence-tool -ms-1.5" data-explain-skipped wire:click="$toggle('explained')" aria-expanded="{{ $explained ? 'true' : 'false' }}">
                    {{ $explained ? __('sequences::bulk.hide') : trans_choice('sequences::bulk.why', $batch['skipped'], ['count' => Number::format($batch['skipped'])]) }}
                    <x-filament::icon icon="lucide-chevron-down" @class(['transition', 'rotate-180' => $explained]) />
                </button>
            @endif
        </div>
        @if ($explained)
            <ul data-batch-skipped tabindex="-1" aria-label="{{ trans_choice('sequences::bulk.skipped', $batch['skipped'], ['count' => $batch['skipped']]) }}" class="sequence-gutter divide-y divide-gray-100 border-t border-gray-100 dark:divide-white/10 dark:border-white/10">
                @foreach ($skipped as $id => $row)
                    <li wire:key="skipped-{{ $id }}" class="flex flex-wrap items-baseline justify-between gap-x-4 gap-y-0.5 py-2.5">
                        <span class="min-w-0 truncate font-medium" title="{{ $row['name'] }}">{{ $row['name'] }}</span>
                        <span class="sequence-hint">{{ $row['reason'] }}</span>
                    </li>
                @endforeach
                @if ($batch['skipped'] > count($skipped))
                    <li class="sequence-hint py-2.5">{{ __('sequences::bulk.more', ['count' => Number::format($batch['skipped'] - count($skipped))]) }}</li>
                @endif
            </ul>
        @endif
    @else
        <div class="sequence-gutter border-t border-gray-100 py-4 dark:border-white/10">
            @forelse ($refusals as $reason)
                <p role="alert" data-batch-refusal class="flex items-start gap-2 text-sm text-warning-700 not-first:mt-1.5 dark:text-warning-400"><x-filament::icon icon="lucide-circle-alert" class="mt-0.5 size-4 shrink-0" />{{ $reason }}</p>
            @empty
                <p class="text-gray-600 dark:text-gray-300">{{ __('sequences::bulk.hint') }}</p>
            @endforelse
        </div>
    @endif
</div>
<footer class="sequence-gutter flex shrink-0 flex-wrap items-center justify-end gap-2 border-t border-gray-200 py-3 dark:border-white/10">
    @if ($running)
        <x-filament::button tag="a" wire:navigate size="sm" color="gray" data-batch-people :href="EditSequence::getUrl(['sequenceId' => $version->sequence_id, 'tab' => 'recipients'])">{{ __('sequences::progress.recipients') }}</x-filament::button>
        @if ($finished && $batch['review'] > 0)
            <x-filament::button size="sm" data-review-batch x-on:click="const dialog = $refs.dialog; $wire.review().then(() => $nextTick(() => dialog.querySelector('[data-row]')?.focus()))" wire:loading.attr="disabled">{{ __('sequences::bulk.review_open', ['count' => Number::format($batch['review'])]) }}</x-filament::button>
        @endif
    @else
        <x-filament::button size="sm" color="gray" data-cancel-enrollment x-on:click="close()">{{ __('sequences::sequences.cancel') }}</x-filament::button>
        <x-filament::button size="sm" x-cloak x-show="failed" data-retry wire:loading.attr="disabled" x-on:click="retryStart ? $wire.start() : $wire.$refresh()">{{ __('sequences::progress.retry') }}</x-filament::button>
        <x-filament::button size="sm" data-start wire:click="start" wire:loading.attr="disabled" x-show="!failed" :disabled="! $version || $refusals !== []">
            {{ trans_choice('sequences::bulk.submit.'.($batch['people'] ? 'people' : 'records'), $batch['total'], ['count' => Number::format($batch['total'])]) }}
        </x-filament::button>
    @endif
</footer>
