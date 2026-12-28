@use('Relaticle\Sequences\Models\SequenceSuppression')
@php($zone = auth()->user()->effectiveTimezone())

<div data-suppressions class="grid grid-cols-1 gap-4 text-sm" x-data="{ confirming: null }">
    <p id="suppression-hint" class="text-pretty text-gray-600 dark:text-gray-300">{{ __('sequences::suppressions.hint') }}</p>
    @if ($canAdd)
        <form novalidate x-on:submit.prevent="$wire.add().finally(() => $refs.address.focus()).catch(() => {})" class="grid gap-x-2 gap-y-1 sm:grid-cols-[minmax(0,1fr)_auto]">
            <label class="font-medium sm:col-span-2" for="suppress-address">{{ __('sequences::suppressions.address') }}</label>
            <x-filament::input.wrapper :valid="! $errors->has('address')">
                <x-filament::input type="email" id="suppress-address" x-ref="address" data-suppress-address wire:model="address" maxlength="255" autocomplete="off"
                    aria-describedby="{{ $errors->has('address') ? 'suppression-error' : 'suppression-hint' }}" aria-invalid="{{ $errors->has('address') ? 'true' : 'false' }}" />
            </x-filament::input.wrapper>
            <x-filament::button type="submit" size="sm" icon="lucide-plus" data-add-suppression wire:target="add" class="h-9 max-sm:order-last max-sm:mt-1">
                {{ __('sequences::suppressions.add') }}
            </x-filament::button>
            @error('address')
                <p id="suppression-error" role="alert" class="text-danger-600 sm:col-span-2 dark:text-danger-400">{{ $message }}</p>
            @enderror
        </form>
    @endif
    <div class="sequence-card overflow-hidden">
    @if ($rows->isNotEmpty() || filled($search))
        <label class="sequence-search h-11 px-3">
            <x-filament::icon icon="lucide-search" class="size-4 shrink-0 text-gray-500 dark:text-gray-400" />
            <input type="search" data-suppression-search wire:model.live.debounce.250ms="search" placeholder="{{ __('sequences::suppressions.search') }}" aria-label="{{ __('sequences::suppressions.search') }}"
                class="h-8 min-w-0 flex-1 border-0 bg-transparent p-0 text-sm placeholder:text-gray-500 focus:ring-0 focus:outline-none dark:placeholder:text-gray-400" />
        </label>
    @endif
    <ul data-suppression-list class="divide-y divide-gray-100 overflow-y-auto sm:max-h-[max(12rem,calc(100dvh-26rem))] dark:divide-white/10">
        @forelse ($rows as $row)
            @php($liftable = $canLift && $row->reason !== SequenceSuppression::UNSUBSCRIBED)
            <li data-suppression="{{ $row->id }}" wire:key="suppression-{{ $row->id }}" class="p-3">
                <div class="flex items-center gap-3">
                    <span class="min-w-0 flex-1 overflow-hidden">
                        <span class="block font-medium wrap-anywhere text-gray-950 dark:text-white">{{ $row->address }}</span>
                        <span class="-ms-3 flex flex-wrap text-xs text-gray-600 *:relative *:ps-3 *:before:absolute *:before:start-1 *:before:content-['·'] dark:text-gray-300">
                            <span>{{ __('sequences::suppressions.reason_'.$row->reason) }}</span>
                            @if ($row->recorded_by)
                                <span class="wrap-anywhere">{{ $members[$row->recorded_by] ?? __('sequences::sequences.former_member') }}</span>
                            @endif
                            <time class="whitespace-nowrap" datetime="{{ $row->created_at->toIso8601String() }}">{{ $row->created_at->setTimezone($zone)->translatedFormat(__('formats.php.date_time')) }}</time>
                        </span>
                    </span>
                    @if ($liftable)
                        <x-filament::button size="sm" color="gray" class="shrink-0" data-lift="{{ $row->id }}" aria-controls="confirm-{{ $row->id }}" aria-label="{{ __('sequences::suppressions.lift') }}: {{ $row->address }}"
                            aria-expanded="false" x-bind:hidden="confirming === '{{ $row->id }}'" x-on:click="confirming = '{{ $row->id }}'">
                            {{ __('sequences::suppressions.lift') }}
                        </x-filament::button>
                    @elseif ($canLift)
                        <span class="shrink-0 px-2" title="{{ __('sequences::suppressions.lift_never') }}"><x-filament::icon icon="lucide-lock" class="size-4 text-gray-500 dark:text-gray-400" /></span>
                    @endif
                </div>
                @if ($liftable)
                    <x-sequences::confirm-row :id="$row->id" action="lift('{{ $row->id }}')" focus="[data-suppress-address]" data-confirm-lift class="mt-2"
                        :hint="__('sequences::suppressions.lift_hint')" :label="__('sequences::suppressions.lift_confirm')" />
                @endif
            </li>
        @empty
            <li wire:key="suppressions-empty">
                <x-filament::empty-state compact @class(['[&_.fi-empty-state-content]:items-center' => filled($search)]) :contained="false" icon-color="gray" heading-tag="p" :icon="filled($search) ? 'lucide-search' : 'lucide-mail-x'"
                    :heading="__('sequences::suppressions.'.(filled($search) ? 'no_results' : 'empty'))" :description="filled($search) ? null : __('sequences::suppressions.empty_hint')" />
            </li>
        @endforelse
    </ul>
    </div>
    @if ($rows->isNotEmpty())
        <div class="space-y-1 text-xs text-pretty text-gray-500 dark:text-gray-400">
            @if ($more)
                <p>{{ __('sequences::suppressions.limited', ['count' => $rows->count()]) }}</p>
            @endif
            <p>
                @unless ($canLift)
                    {{ __('sequences::suppressions.lift_admin') }}
                @endunless
                {{ __('sequences::suppressions.lift_never') }}
            </p>
        </div>
    @endif
</div>
