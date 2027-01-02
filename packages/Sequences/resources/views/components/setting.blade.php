@props(['icon', 'name', 'hint' => null, 'id' => null, 'wide' => false])

<div @class(['flex min-w-0 flex-1 items-start gap-3 py-0.5', $wide ? 'basis-full' : 'basis-36'])>
    <x-filament::icon :icon="$icon" class="mt-0.5 size-4 shrink-0 text-gray-500 dark:text-gray-400" />
    <div class="min-w-0">
        <p @if ($id) id="{{ $id }}-label" @endif class="font-medium text-gray-950 dark:text-white">{{ $name }}</p>
        @if ($hint)
            <p @if ($id) id="{{ $id }}-hint" @endif class="sequence-hint mt-0.5">{{ $hint }}</p>
        @endif
    </div>
</div>
