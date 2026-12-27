@props([
    'recipients' => [],
    'options' => [],
])

@php
    $selectedPersonIds = collect($recipients)->pluck('personId')->sort()->values()->all();
@endphp

<aside {{ $attributes->class([
    'ei-composer-recipients flex w-72 shrink-0 flex-col border-l border-gray-200 max-md:min-h-48 max-md:w-full max-md:flex-1 max-md:border-l-0 max-md:border-t bg-gray-50 dark:border-white/10 dark:bg-white/5',
]) }}>
    <div class="flex h-14 shrink-0 items-center gap-1 pe-4 sm:hidden">
        <button type="button" x-on:click="isPickingRecipients = false" aria-label="{{ __('filament/panel.tables.views.back') }}" class="fi-phone-bar-btn">
            <x-filament::icon icon="lucide-chevron-left" />
        </button>
        <p class="min-w-0 truncate text-base font-semibold text-gray-950 dark:text-white">
            {{ $recipients === [] ? __('filament/emails/composer.mass_send.add_recipients') : trans_choice('filament/emails/composer.mass_send.recipients', count($recipients)) }}
        </p>
    </div>

    <div class="border-b border-gray-200 p-3 dark:border-white/10">
        <x-email-integration::composer-mass-recipient-search
            :options="$options"
            :selected-person-ids="$selectedPersonIds"
        />
    </div>

    <x-email-integration::composer-mass-recipient-list :recipients="$recipients" />
</aside>
