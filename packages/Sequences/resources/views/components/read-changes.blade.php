@props(['entity', 'changes'])

<p class="sequence-hint">{{ __('sequences::record.terms_change_'.$entity) }}</p>
<x-sequences::changes :changes="array_filter($changes, static fn (array $change): bool => ! $change['gone'])" />
@foreach (array_filter($changes, static fn (array $change): bool => $change['gone']) as $change)
    <p class="wrap-anywhere text-danger-600 dark:text-danger-400">{{ $change['label'] }}: {{ __('sequences::record.field_gone') }}</p>
@endforeach
@if ($changes === [])
    <p class="text-gray-500 dark:text-gray-400">{{ __('sequences::record.changes_missing') }}</p>
@endif
