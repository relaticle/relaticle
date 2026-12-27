@props([
    'isMassSend' => false,
    'massRecipients' => [],
    'showCc' => false,
    'showBcc' => false,
    'fromAvatarUrl' => null,
    'accountOptions' => [],
    'fromAccount' => null,
    'recipientSuggestions' => [],
    'recipientOptions' => [],
])

@php
    $rowClass = 'flex min-h-10 items-start gap-3';
    $labelClass = 'flex h-10 w-14 shrink-0 items-center text-xs font-medium uppercase tracking-wide text-gray-400';
    $errorClass = 'pb-1 text-xs text-danger-600 dark:text-danger-400';
@endphp

<div {{ $attributes->class(['ei-composer-fields shrink-0 divide-y divide-gray-100 text-sm dark:divide-white/5']) }}>
    <div class="{{ $rowClass }} ei-composer-from">
        <span class="{{ $labelClass }}">{{ __('filament/emails/composer.fields.from') }}</span>
        <span class="flex h-10 min-w-0 flex-1 items-center gap-2">
            <x-filament::avatar
                :src="$fromAvatarUrl"
                :alt="$fromAccount?->label ?? ''"
                size="h-6 w-6"
                class="shrink-0"
            />
            @if (count($accountOptions) > 1)
                <select wire:model.live="accountId" class="field-sizing-content w-fit max-w-full cursor-pointer rounded-md border-0 bg-transparent ps-1.5 pe-5 -ms-1.5 text-sm text-gray-900 hover:bg-gray-100 focus:ring-0 focus-visible:bg-gray-100 focus-visible:outline-none dark:text-gray-100 dark:hover:bg-white/10 dark:focus-visible:bg-white/10">
                    @foreach ($accountOptions as $id => $label)
                        <option value="{{ $id }}">{{ $label }}</option>
                    @endforeach
                </select>
            @else
                <span class="truncate text-sm text-gray-900 dark:text-gray-100" title="{{ $fromAccount?->label }}">{{ $fromAccount?->label }}</span>
            @endif
        </span>
    </div>
    @error('accountId')
        <p class="{{ $errorClass }}">{{ $message }}</p>
    @enderror

    <div class="{{ $rowClass }}">
        <span class="{{ $labelClass }}">{{ __('filament/emails/composer.fields.to') }}</span>
        @if ($isMassSend)
            <span class="flex h-10 min-w-0 flex-1 items-center max-sm:h-12">
                <x-email-integration::composer-mass-send-to-summary :count="count($massRecipients)" class="max-sm:hidden" />
                <button type="button" x-on:click="isPickingRecipients = true" class="flex min-h-12 min-w-0 flex-1 items-center justify-between gap-2 text-start text-base text-gray-900 sm:hidden dark:text-gray-100">
                    <span class="truncate">{{ $massRecipients === [] ? __('filament/emails/composer.mass_send.add_recipients') : trans_choice('filament/emails/composer.mass_send.recipients', count($massRecipients)) }}</span>
                    <x-lucide-chevron-right class="size-5 shrink-0 text-gray-400" />
                </button>
            </span>
        @else
            <div class="min-w-0 flex-1" data-composer-to>
                <x-email-integration::recipient-chips
                    wire:model="to"
                    :suggestions="$recipientSuggestions"
                    :options="$recipientOptions"
                    class="w-full"
                />
            </div>
            <span class="ei-composer-copies flex h-10 shrink-0 items-center space-x-2 text-xs font-medium text-gray-400">
                <button type="button" wire:click="toggleCc" @class(['transition hover:text-gray-700 dark:hover:text-gray-200', 'text-primary-600 dark:text-primary-400' => $showCc])>{{ __('filament/emails/composer.fields.cc') }}</button>
                <button type="button" wire:click="toggleBcc" @class(['transition hover:text-gray-700 dark:hover:text-gray-200', 'text-primary-600 dark:text-primary-400' => $showBcc])>{{ __('filament/emails/composer.fields.bcc') }}</button>
            </span>
        @endif
    </div>
    @unless ($isMassSend)
        @error('to')
            <p class="{{ $errorClass }}">{{ $message }}</p>
        @enderror
        {{-- The `to.*` => email rule keys its errors per array index (to.0, to.1, ...). --}}
        @error('to.*')
            <p class="{{ $errorClass }}">{{ $message }}</p>
        @enderror
    @else
        @error('massRecipients')
            <p class="{{ $errorClass }}">{{ $message }}</p>
        @enderror
    @endunless

    @if ($showCc && ! $isMassSend)
        <div class="{{ $rowClass }}">
            <span class="{{ $labelClass }}">{{ __('filament/emails/composer.fields.cc') }}</span>
            <div class="min-w-0 flex-1">
                <x-email-integration::recipient-chips
                    wire:model="cc"
                    :suggestions="$recipientSuggestions"
                    :options="$recipientOptions"
                    class="w-full"
                />
            </div>
        </div>
        @error('cc.*')
            <p class="{{ $errorClass }}">{{ $message }}</p>
        @enderror
    @endif

    @if ($showBcc && ! $isMassSend)
        <div class="{{ $rowClass }}">
            <span class="{{ $labelClass }}">{{ __('filament/emails/composer.fields.bcc') }}</span>
            <div class="min-w-0 flex-1">
                <x-email-integration::recipient-chips
                    wire:model="bcc"
                    :suggestions="$recipientSuggestions"
                    :options="$recipientOptions"
                    class="w-full"
                />
            </div>
        </div>
        @error('bcc.*')
            <p class="{{ $errorClass }}">{{ $message }}</p>
        @enderror
    @endif

    <div class="border-b border-gray-100 dark:border-white/5">
        <label for="email-composer-subject" class="{{ $rowClass }}">
            <span class="{{ $labelClass }}">{{ __('filament/emails/composer.fields.subject') }}</span>
            <input
                id="email-composer-subject"
                type="text"
                wire:model="subject"
                placeholder="{{ __('filament/emails/composer.fields.subject_placeholder') }}"
                class="h-10 w-full min-w-0 flex-1 border-0 bg-transparent p-0 text-sm leading-10 text-gray-900 shadow-none placeholder:text-gray-400 focus:border-0 focus:outline-none focus:ring-0 focus-visible:outline-none focus-visible:ring-0 dark:text-gray-100"
            />
        </label>
        @error('subject')
            <p class="{{ $errorClass }}">{{ $message }}</p>
        @enderror
    </div>
</div>
