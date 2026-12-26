<div class="flex flex-col gap-5 p-4">
    <div class="flex min-w-0 items-center justify-between gap-3">
        <span class="min-w-0 text-base font-semibold text-gray-950 dark:text-white">
            {{ \App\Filament\Components\RecordChip::forRecord($record, (string) $record->getAttribute($entity->titleColumn()), 'md') }}
        </span>
        <span class="shrink-0 text-xs text-gray-500 dark:text-gray-400">{{ $entity->label() }}</span>
    </div>

    {{ $details }}
</div>
