@php($zone = auth()->user()->effectiveTimezone())

<div data-suppressions class="grid grid-cols-1 gap-4 text-sm" x-data="{ confirming: null }">
    <p id="suppression-hint" class="text-gray-600 dark:text-gray-300">{{ __('sequences::suppressions.hint') }}</p>
    <form x-on:submit.prevent="$wire.add().finally(() => $refs.address.focus()).catch(() => {})" class="flex flex-wrap items-end gap-2">
        <label class="min-w-0 flex-1 basis-56 font-medium" for="suppress-address">
            {{ __('sequences::suppressions.address') }}
            <x-filament::input.wrapper :valid="! $errors->has('address')" class="mt-1">
                <x-filament::input type="email" id="suppress-address" x-ref="address" data-suppress-address wire:model="address" maxlength="255" autocomplete="off"
                    aria-describedby="{{ $errors->has('address') ? 'suppression-error' : 'suppression-hint' }}" aria-invalid="{{ $errors->has('address') ? 'true' : 'false' }}" />
            </x-filament::input.wrapper>
        </label>
        <x-filament::button type="submit" size="sm" icon="lucide-mail-x" data-add-suppression wire:target="add" class="h-9 max-sm:w-full">
            {{ __('sequences::suppressions.add') }}
        </x-filament::button>
        @error('address')
            <p id="suppression-error" role="alert" class="basis-full text-danger-600 dark:text-danger-400">{{ $message }}</p>
        @enderror
        @if ($added)
            <p role="status" class="basis-full wrap-anywhere text-success-700 dark:text-success-400">{{ __('sequences::suppressions.added', ['address' => $added]) }}</p>
        @endif
    </form>
    <div class="sequence-card">
    @if ($rows->isNotEmpty() || filled($search))
        <label class="flex h-11 items-center gap-2 rounded-t-xl border-b border-gray-100 px-3 has-[input:focus-visible]:ring-2 has-[input:focus-visible]:ring-primary-500 has-[input:focus-visible]:ring-inset dark:border-white/10">
            <x-filament::icon icon="lucide-search" class="size-4 shrink-0 text-gray-500 dark:text-gray-400" />
            <input type="search" data-suppression-search wire:model.live.debounce.250ms="search" placeholder="{{ __('sequences::suppressions.search') }}" aria-label="{{ __('sequences::suppressions.search') }}"
                class="h-8 min-w-0 flex-1 border-0 bg-transparent p-0 text-sm placeholder:text-gray-500 focus:ring-0 focus:outline-none dark:placeholder:text-gray-400" />
        </label>
    @endif
    <ul data-suppression-list class="divide-y divide-gray-100 dark:divide-white/10">
        @forelse ($rows as $row)
            <li data-suppression="{{ $row->id }}" wire:key="suppression-{{ $row->id }}" class="p-3">
                <div class="flex flex-wrap items-center gap-x-3 gap-y-1">
                    <span class="min-w-0 flex-1 basis-40">
                        <span class="block font-medium wrap-anywhere text-gray-950 dark:text-white">{{ $row->address }}</span>
                        <span class="block wrap-anywhere text-xs text-gray-600 dark:text-gray-300">
                            {{ __('sequences::suppressions.reason_'.$row->reason) }}
                            @if ($row->recorded_by)
                                · {{ $members[$row->recorded_by] ?? __('sequences::sequences.former_member') }}
                            @endif
                            · <time class="whitespace-nowrap" datetime="{{ $row->created_at->toIso8601String() }}">{{ $row->created_at->setTimezone($zone)->translatedFormat(__('formats.php.date_time')) }}</time>
                        </span>
                    </span>
                    @if ($canLift)
                        <x-filament::button size="sm" color="gray" data-lift="{{ $row->id }}" aria-controls="confirm-{{ $row->id }}" aria-label="{{ __('sequences::suppressions.lift') }}: {{ $row->address }}"
                            x-bind:aria-expanded="confirming === '{{ $row->id }}'" x-on:click="confirming = '{{ $row->id }}'">
                            {{ __('sequences::suppressions.lift') }}
                        </x-filament::button>
                    @endif
                </div>
                @if ($canLift)
                    <x-sequences::confirm-row :id="$row->id" action="lift('{{ $row->id }}')" focus="[data-suppress-address]" data-confirm-lift class="mt-2"
                        :hint="__('sequences::suppressions.lift_hint')" :label="__('sequences::suppressions.lift_confirm')" />
                @endif
            </li>
        @empty
            <li wire:key="suppressions-empty">
                <x-filament::empty-state compact :contained="false" icon-color="gray" heading-tag="p" :icon="filled($search) ? 'lucide-search' : 'lucide-mail-x'"
                    :heading="__('sequences::suppressions.'.(filled($search) ? 'no_results' : 'empty'))" />
            </li>
        @endforelse
    </ul>
    </div>
    @if ($more)
        <p class="text-xs text-gray-500 dark:text-gray-400">{{ __('sequences::suppressions.limited', ['count' => $rows->count()]) }}</p>
    @endif
    @unless ($canLift)
        <p class="text-xs text-gray-500 dark:text-gray-400">{{ __('sequences::suppressions.lift_admin') }}</p>
    @endunless
</div>
