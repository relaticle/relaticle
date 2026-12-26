<div class="flex flex-col gap-5 p-4">
    <div class="flex min-w-0 items-center justify-between gap-3">
        <span class="min-w-0 text-base font-semibold text-gray-950 dark:text-white">
            {{ \App\Filament\Components\RecordChip::forRecord($record, (string) $record->getAttribute($entity->titleColumn()), 'md') }}
        </span>
        <span class="shrink-0 text-xs text-gray-500 dark:text-gray-400">{{ $entity->label() }}</span>
    </div>

    <dl class="flex flex-col gap-4">
        @foreach ($rows as $row)
            <div class="min-w-0">
                <dt class="flex items-center gap-1.5 text-xs text-gray-500 dark:text-gray-400">
                    <x-filament::icon :icon="$row['icon']" class="size-menu-icon shrink-0" />
                    <span class="truncate">{{ $row['label'] }}</span>
                </dt>
                <dd class="mt-1 text-sm break-words text-gray-950 dark:text-white">
                    @if ($row['type'] === 'link')
                        @foreach ($row['values'] ?? [] as $address)
                            @php
                                $hasScheme = preg_match('/^[a-z][a-z0-9+.-]*:/i', $address) === 1;
                                $href = $hasScheme ? (preg_match('/^https?:/i', $address) === 1 ? $address : null) : "https://{$address}";
                            @endphp
                            @if ($href)
                                <a href="{{ $href }}" target="_blank" rel="noopener noreferrer" class="block truncate hover:underline">{{ $address }}</a>
                            @else
                                <span class="block truncate">{{ $address }}</span>
                            @endif
                        @endforeach
                    @else
                        {{ $row['value'] }}
                    @endif
                </dd>
            </div>
        @endforeach
    </dl>
</div>
