<div class="flex flex-col gap-3" data-autofill-recalculate>
    <p class="text-sm text-gray-600 dark:text-gray-400" data-autofill-records>{{ $body }}</p>
    @if ($credits !== null)
        <p class="flex items-center gap-2 rounded-lg bg-gray-50 px-3 py-2 text-sm font-medium text-gray-950 ring-1 ring-gray-950/5 dark:bg-white/5 dark:text-white dark:ring-white/10" data-autofill-credits>
            <x-filament::icon icon="lucide-sparkles" class="size-4 shrink-0 text-gray-400 dark:text-gray-500" />
            {{ $credits }}
        </p>
    @endif
</div>
