<x-filament::dropdown placement="bottom-start" width="w-56" shift size class="fi-view-settings w-fit" wire:key="add-person-{{ $addable->count() }}">
    <x-slot name="trigger">
        <x-filament::button size="sm" color="gray" icon="lucide-user-round-plus" data-add-person>{{ __('sequences::library.add_person') }}</x-filament::button>
    </x-slot>
    <div data-add-person-panel class="fi-ta-views-panel" x-data="{ query: '', matches(name) { return name.includes(this.query.trim().toLowerCase()) } }"
        x-init="
            const panel = $el.closest('.fi-dropdown-panel');
            panel.dataset.sheet = 'close';
            panel.addEventListener('dropdown-opened', () => { query = ''; window.avoidsSearchFocus() || $nextTick(() => $refs.personSearch.focus()) });
        ">
        <label class="fi-ta-views-search">
            <x-filament::icon icon="lucide-search" />
            <input type="search" x-ref="personSearch" x-model="query" x-on:keydown.arrow-down.prevent="$nextTick(() => focusMenuItem('first'))"
                placeholder="{{ __('sequences::library.search_people') }}" aria-label="{{ __('sequences::library.search_people') }}" />
        </label>
        <div class="fi-ta-views-scroll" x-ref="people">
            @foreach ($addable as $person)
                <x-filament::dropdown.list.item data-person="{{ $person->id }}" data-name="{{ mb_strtolower($person->name) }}" x-bind:hidden="!matches($el.dataset.name)"
                    wire:click="grant('{{ $person->id }}', '{{ $sequence->access->next()->value }}')" x-on:click="added = $el.dataset.person">
                    <span class="flex items-center gap-2">
                        <img class="size-menu-icon rounded-full" src="{{ $person->profile_photo_url }}" alt="" />
                        <span class="truncate">{{ $person->name }}</span>
                    </span>
                </x-filament::dropdown.list.item>
            @endforeach
            <p class="fi-menu-empty" x-show="! [...$refs.people.querySelectorAll('[data-name]')].some(row => matches(row.dataset.name))">{{ __('sequences::library.no_people') }}</p>
        </div>
    </div>
</x-filament::dropdown>
