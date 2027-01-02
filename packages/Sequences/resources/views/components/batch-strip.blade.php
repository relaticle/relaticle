@inject('batches', 'Relaticle\Sequences\Queries\EnrollmentBatchQuery')

@php($made = $batches->progress($batch))
<div wire:key="batch-{{ $batch->id }}" data-batch-strip role="status" @unless ($made['finished']) wire:poll.2s @endunless x-bind:class="showing && 'max-md:hidden'"
    class="sequence-gutter flex min-h-12 shrink-0 flex-wrap items-center gap-x-3 gap-y-1 border-b border-gray-200 py-2 dark:border-white/10 pointer-coarse:[&_.fi-btn]:min-h-11">
    @if ($made['finished'])
        <x-filament::icon icon="lucide-circle-alert" class="size-4 shrink-0 text-warning-600 dark:text-warning-400" />
    @else
        <x-filament::loading-indicator class="size-4 shrink-0" />
    @endif
    <p class="min-w-0 flex-1 basis-40">
        <span class="font-medium">{{ trans_choice('sequences::bulk.'.($made['people'] ? 'people' : 'records'), $made['total'], ['count' => Number::format($made['total'])]) }}</span>
        <span aria-hidden="true" class="text-gray-400">·</span>
        <span class="text-gray-600 tabular-nums dark:text-gray-300">{{ $made['finished']
            ? trans_choice('sequences::bulk.review', $made['review'], ['count' => Number::format($made['review'])])
            : __('sequences::bulk.done', ['done' => Number::format($made['done']), 'total' => Number::format($made['total'])]) }}</span>
    </p>
    <x-filament::button size="sm" color="gray" data-open-batch data-enroll-bulk x-on:click="$dispatch('open-batch', { id: '{{ $batch->id }}' })">{{ __('sequences::bulk.open') }}</x-filament::button>
</div>
