@php($zone = auth()->user()->effectiveTimezone())

<div data-suppressions class="grid gap-3 text-sm" x-data="{ confirming: null }">
    <p class="text-gray-600 dark:text-gray-300">{{ __('sequences::suppressions.hint') }}</p>
    <form wire:submit.prevent="add" class="flex flex-wrap items-end gap-2">
        <label class="min-w-0 flex-1 basis-56 font-medium" for="suppress-address">
            {{ __('sequences::suppressions.address') }}
            <x-filament::input.wrapper :valid="! $errors->has('address')" class="mt-1">
                <x-filament::input type="email" id="suppress-address" data-suppress-address wire:model="address" maxlength="255" autocomplete="off" />
            </x-filament::input.wrapper>
        </label>
        <x-filament::button type="submit" size="sm" color="gray" icon="lucide-mail-x" data-add-suppression wire:target="add" class="h-9">
            {{ __('sequences::suppressions.add') }}
        </x-filament::button>
        @error('address')
            <p role="alert" class="basis-full text-danger-600 dark:text-danger-400">{{ $message }}</p>
        @enderror
    </form>
    @if ($rows->isNotEmpty() || filled($search))
    <x-filament::input.wrapper prefix-icon="lucide-search">
        <x-filament::input type="search" data-suppression-search wire:model.live.debounce.250ms="search"
            :placeholder="__('sequences::suppressions.search')" :aria-label="__('sequences::suppressions.search')" />
    </x-filament::input.wrapper>
    @endif
    <ul data-suppression-list class="divide-y divide-gray-100 rounded-xl border border-gray-200 dark:divide-white/10 dark:border-white/10">
        @forelse ($rows as $row)
            <li data-suppression="{{ $row->id }}" wire:key="suppression-{{ $row->id }}" class="px-3 py-2">
                <div class="flex flex-wrap items-center gap-x-3 gap-y-1">
                    <span class="min-w-0 flex-1 basis-56">
                        <span class="block font-medium wrap-anywhere text-gray-950 dark:text-white">{{ $row->address }}</span>
                        <span class="block text-xs text-gray-600 dark:text-gray-300">
                            {{ __('sequences::suppressions.reason_'.$row->reason) }}
                            @if ($row->recorded_by)
                                · {{ $members[$row->recorded_by] ?? __('sequences::sequences.former_member') }}
                            @endif
                            · <time datetime="{{ $row->created_at->toIso8601String() }}">{{ $row->created_at->setTimezone($zone)->translatedFormat('j M Y, H:i') }}</time>
                        </span>
                    </span>
                    @if ($canLift)
                        <x-filament::button size="sm" color="gray" data-lift="{{ $row->id }}" x-bind:aria-expanded="confirming === '{{ $row->id }}'"
                            x-on:click="confirming = '{{ $row->id }}'; $nextTick(() => $el.closest('li').querySelector('[data-confirm-lift]').focus())">
                            {{ __('sequences::suppressions.lift') }}
                        </x-filament::button>
                    @endif
                </div>
                @if ($canLift)
                    <div hidden x-bind:hidden="confirming !== '{{ $row->id }}'" class="mt-2 flex flex-wrap items-center gap-2"
                        x-on:keydown.escape.stop.prevent="confirming = null; $nextTick(() => $el.closest('li').querySelector('[data-lift]').focus())">
                        <p class="min-w-0 flex-1 basis-56 text-xs">{{ __('sequences::suppressions.lift_hint') }}</p>
                        <x-filament::button size="sm" color="danger" data-confirm-lift wire:click="lift('{{ $row->id }}')" wire:loading.attr="disabled">
                            {{ __('sequences::suppressions.lift_confirm') }}
                        </x-filament::button>
                        <x-filament::button size="sm" color="gray" x-on:click="confirming = null; $nextTick(() => $el.closest('li').querySelector('[data-lift]').focus())">
                            {{ __('sequences::sequences.cancel') }}
                        </x-filament::button>
                    </div>
                @endif
            </li>
        @empty
            <li class="p-4 text-center text-gray-500 dark:text-gray-400">{{ __('sequences::suppressions.'.(filled($search) ? 'no_results' : 'empty')) }}</li>
        @endforelse
    </ul>
    @if ($more)
        <p class="text-xs text-gray-500 dark:text-gray-400">{{ __('sequences::suppressions.limited', ['count' => $rows->count()]) }}</p>
    @endif
    @unless ($canLift)
        <p class="text-xs text-gray-500 dark:text-gray-400">{{ __('sequences::suppressions.lift_admin') }}</p>
    @endunless
</div>
