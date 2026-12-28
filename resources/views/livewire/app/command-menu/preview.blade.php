<div class="flex flex-col gap-5 p-4">
    <div class="min-w-0 text-base font-semibold text-gray-950 dark:text-white">
        {{ \App\Filament\Components\RecordChip::forRecord($record, (string) $record->getAttribute($entity->titleColumn()), 'md') }}
    </div>

    {{ $details }}
</div>
