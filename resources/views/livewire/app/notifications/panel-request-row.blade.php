@php
    $requestId = $request['id'];
    $kind = $request['kind'];
    $outcome = $request['outcome'];
    $control = $outcome ? 'div' : 'button';
@endphp

<li
    wire:key="inbox-request-{{ $requestId }}"
    data-inbox-key="request-{{ $requestId }}"
    x-data="{ kind: @js($kind), requestId: @js($requestId), reviewEvent: @js($request['reviewEvent']) }"
>
    <{{ $control }}
        @unless ($outcome)
            type="button"
            data-inbox-main
            aria-controls="request-details-{{ $requestId }}"
            x-bind:aria-expanded="expandedRequest === requestId"
            x-on:click="expandedRequest = expandedRequest === requestId ? null : requestId"
        @endunless
        @class(['group fi-inbox-row', 'fi-inbox-row-interactive' => ! $outcome])
    >
        @if ($request['avatar'])
            <img src="{{ $request['avatar'] }}" alt="" class="size-8 shrink-0 rounded-full object-cover" />
        @else
            <span class="flex size-8 shrink-0 items-center justify-center rounded-full bg-gray-100 text-gray-500 dark:bg-white/10 dark:text-gray-400">
                <x-filament::icon icon="lucide-inbox" class="size-4" />
            </span>
        @endif

        <span class="min-w-0 flex-1 text-sm wrap-anywhere">
            <span class="block font-medium text-balance text-gray-950 dark:text-white">{{ $request['title'] }}</span>
            @if (filled($request['body']))
                <span data-request-subject class="mt-0.5 block truncate text-gray-500 group-aria-expanded:whitespace-normal dark:text-gray-400">{{ $request['body'] }}</span>
            @endif
            @if ($outcome)
                <span @class([
                    'mt-1 flex items-center gap-1 text-xs font-medium',
                    'text-success-700 dark:text-success-400' => $outcome->color() === 'success',
                    'text-gray-500 dark:text-gray-400' => $outcome->color() === 'gray',
                ])>
                    <x-filament::icon :icon="$outcome->icon()" class="size-4" />
                    {{ $request['outcomeLabel'] }}
                </span>
            @endif
        </span>
        @unless ($outcome)
            <x-filament::icon icon="lucide-chevron-down" class="size-4 shrink-0 self-center text-gray-500 group-aria-expanded:rotate-180 dark:text-gray-400" />
        @endunless
    </{{ $control }}>

    @unless ($outcome)
        <div id="request-details-{{ $requestId }}" x-cloak x-show="expandedRequest === requestId" class="ps-15 pe-4 pb-3">
            @if ($request['detail'])
                <p class="text-xs whitespace-pre-line wrap-anywhere text-gray-500 dark:text-gray-400">{{ $request['detail'] }}</p>
            @endif

            <p class="mt-1 flex flex-wrap items-center gap-x-2 text-xs text-gray-500 dark:text-gray-400">
                <time datetime="{{ $request['createdAt']->toIso8601String() }}">{{ $request['createdAt']->diffForHumans() }}</time>

                @if ($request['expiresAt'])
                    <span aria-hidden="true">&middot;</span>
                    <span>{{ __('notifications.panel.requests.expires', ['when' => $request['expiresAt']->diffForHumans()]) }}</span>
                @endif
            </p>

            <div class="mt-2 flex flex-wrap items-center gap-2">
                @if ($request['primaryLabel'] && $request['reviewEvent'])
                    <x-filament::button size="sm" data-inbox-review x-on:click="hide(); $dispatch(reviewEvent, { requestId })">
                        {{ $request['primaryLabel'] }}
                    </x-filament::button>
                @elseif ($request['primaryLabel'])
                    <x-filament::button
                        size="sm"
                        data-inbox-approve
                        x-on:click="act(() => $wire.approveRequest(kind, requestId), $el, '[data-inbox-main]')"
                        wire:loading.attr="disabled"
                        wire:target="approveRequest, denyRequest"
                    >
                        {{ $request['primaryLabel'] }}
                    </x-filament::button>
                @endif

                <x-filament::button
                    size="sm"
                    color="gray"
                    x-on:click="act(() => $wire.denyRequest(kind, requestId), $el, '[data-inbox-main]')"
                    wire:loading.attr="disabled"
                    wire:target="approveRequest, denyRequest"
                >
                    {{ __('notifications.panel.requests.deny') }}
                </x-filament::button>
            </div>
        </div>
    @endunless
</li>
