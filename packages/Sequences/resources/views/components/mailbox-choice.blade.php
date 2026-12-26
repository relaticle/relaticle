@props(['choices', 'mailbox'])

{{-- The mailbox the emails of an enrollment leave from: an own one, or one a teammate allowed for this sequence. The other teammates can be asked. --}}
@php($pickable = [...$choices['own'], ...$choices['teammates']])
@if (count($pickable) === 1 && $choices['ask'] === [] && $mailbox)
    <span {{ $attributes->class('min-w-0 truncate font-medium') }} title="{{ $mailbox->email_address }}">{{ $mailbox->email_address }}</span>
@else
    <x-filament::input.wrapper :attributes="$attributes->class('min-w-0')">
        <x-filament::dropdown placement="bottom-end" width="xs" shift size :offset="6" :data-sheet-title="__('sequences::bulk.send_from')" wire:key="send-from">
            <x-slot name="trigger">
                <button type="button" id="send-from-value" data-choose-mailbox aria-labelledby="send-from send-from-value" class="flex min-h-9 w-full items-center gap-1.5 rounded-lg px-3 text-start focus-visible:outline-2 focus-visible:outline-primary-500 pointer-coarse:min-h-11 pointer-coarse:text-base">
                    <span class="me-auto truncate" title="{{ $mailbox?->email_address }}">{{ $mailbox->email_address ?? __('sequences::mail.mailbox.choose') }}</span>
                    <x-filament::icon icon="lucide-chevron-down" class="size-4 shrink-0 text-gray-500" />
                </button>
            </x-slot>
            @foreach (array_filter(['own' => $choices['own'], 'teammates' => $choices['teammates']]) as $group => $mailboxes)
                <div class="fi-dropdown-list" role="group" @if ($group === 'teammates') aria-labelledby="mailboxes-of-teammates" @endif>
                    @if ($group === 'teammates')
                        <p id="mailboxes-of-teammates" class="sequence-hint px-2 pt-1 pb-0.5 max-sm:px-3">{{ __('sequences::mail.mailbox.teammates') }}</p>
                    @endif
                    @foreach ($mailboxes as $row)
                        <x-filament::dropdown.list.item wire:key="mailbox-{{ $row['id'] }}" data-mailbox="{{ $row['id'] }}" :aria-current="$mailbox?->id === $row['id'] ? 'true' : null"
                            x-on:click="close(); changed = true; $wire.sendFrom($el.dataset.mailbox)">
                            <span class="block truncate" title="{{ $row['address'] }}">{{ $row['address'] }}</span>
                            @if ($group === 'teammates' || ! $row['allowed'])
                                <span class="sequence-hint block truncate">{{ $row['allowed'] ? $row['name'] : __('sequences::mail.mailbox.not_allowed') }}</span>
                            @endif
                            @if ($mailbox?->id === $row['id'])
                                <x-slot name="badge"><x-filament::icon icon="lucide-check" class="fi-menu-check" /></x-slot>
                            @endif
                        </x-filament::dropdown.list.item>
                    @endforeach
                </div>
            @endforeach
            @if ($choices['ask'] !== [])
                <div class="fi-dropdown-list" role="group" aria-labelledby="mailboxes-to-ask">
                    <p id="mailboxes-to-ask" class="sequence-hint px-2 pt-1 pb-0.5 max-sm:px-3">{{ __('sequences::mail.mailbox.ask_heading') }}</p>
                    @foreach ($choices['ask'] as $row)
                        @if ($row['asked'])
                            <x-filament::dropdown.list.item wire:key="ask-{{ $row['id'] }}" data-asked disabled icon="lucide-clock-3"><span class="block whitespace-normal">{{ __('sequences::mail.mailbox.asked', ['name' => $row['name']]) }}</span></x-filament::dropdown.list.item>
                        @else
                            <x-filament::dropdown.list.item wire:key="ask-{{ $row['id'] }}" data-ask-mailbox="{{ $row['id'] }}" icon="lucide-mail-question" x-on:click="$wire.askForMailbox($el.dataset.askMailbox)"><span class="block whitespace-normal">{{ __('sequences::mail.mailbox.ask', ['name' => $row['name']]) }}</span></x-filament::dropdown.list.item>
                        @endif
                    @endforeach
                </div>
            @endif
        </x-filament::dropdown>
    </x-filament::input.wrapper>
@endif
