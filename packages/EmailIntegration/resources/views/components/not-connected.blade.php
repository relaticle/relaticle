@props([
    'state',
    'action',
    'secondaryAction' => null,
    'sharingUrl' => null,
    'compact' => false,
])

@php
    use Relaticle\Documentation\Support\DocUrl;
    use Relaticle\EmailIntegration\Enums\MailboxConnectState;
@endphp

@if ($compact)
    <div
        data-connect-card="{{ $state->value }}"
        role="status"
        class="flex min-h-10 flex-wrap items-center gap-x-3 gap-y-1 border-b border-gray-200/60 bg-gray-50/60 px-4 py-1.5 text-sm text-gray-600 lg:px-6 dark:border-white/10 dark:bg-white/[0.02] dark:text-gray-300"
    >
        <div class="flex min-w-0 flex-1 basis-60 items-start gap-2">
            <x-filament::icon :icon="$state->icon()" class="mt-0.5 size-4 shrink-0 text-gray-400 dark:text-gray-500" />

            <p class="min-w-0">
                {{ $state->line() }}

                @if ($state === MailboxConnectState::NoProvider)
                    <x-filament::link :href="DocUrl::docsPage('self-hosting').'#email-and-calendar'" target="_blank" size="sm" class="ms-1">
                        {{ __('filament/pages/email-accounts.connect_card.no_provider.guide') }}
                    </x-filament::link>
                @elseif ($state === MailboxConnectState::SharingUnanswered && $sharingUrl)
                    <x-filament::link :href="$sharingUrl" size="sm" weight="semibold" class="ms-1">
                        {{ __('filament/pages/email-accounts.connect_card.sharing_unanswered.choose') }}
                    </x-filament::link>
                @endif
            </p>
        </div>

        @if ($state === MailboxConnectState::NotConnected)
            <span class="ms-auto flex flex-wrap items-center gap-2">
                {{ $action->size(\Filament\Support\Enums\Size::Small) }}

                @if ($secondaryAction?->isVisible())
                    {{ $secondaryAction->size(\Filament\Support\Enums\Size::Small) }}
                @endif
            </span>
        @endif
    </div>
@else
    <div
        data-connect-card="{{ $state->value }}"
        class="flex flex-col items-center justify-center gap-3 px-8 py-16 text-center"
    >
        <div class="flex h-16 w-16 shrink-0 items-center justify-center rounded-full bg-gray-100 dark:bg-gray-800">
            <x-filament::icon :icon="$state->icon()" class="h-8 w-8 text-gray-400 dark:text-gray-500" />
        </div>

        <div class="flex flex-col items-center gap-3">
            <p class="text-base font-semibold text-gray-900 dark:text-white">{{ $state->heading() }}</p>

            <p class="max-w-sm text-sm text-gray-500 dark:text-gray-400">{{ $state->description() }}</p>
        </div>

        <div class="mt-2 flex flex-wrap justify-center gap-3">
            @switch($state)
                @case(MailboxConnectState::NoProvider)
                    <x-filament::button tag="a" :href="DocUrl::docsPage('self-hosting').'#email-and-calendar'" target="_blank" color="gray" outlined icon="lucide-book-open">
                        {{ __('filament/pages/email-accounts.connect_card.no_provider.guide') }}
                    </x-filament::button>
                    @break

                @case(MailboxConnectState::SharingUnanswered)
                    @if ($sharingUrl)
                        <x-filament::button tag="a" :href="$sharingUrl">
                            {{ __('filament/pages/email-accounts.connect_card.sharing_unanswered.choose') }}
                        </x-filament::button>
                    @endif
                    @break

                @default
                    {{ $action }}

                    @if ($secondaryAction?->isVisible())
                        {{ $secondaryAction }}
                    @endif
            @endswitch
        </div>
    </div>
@endif
