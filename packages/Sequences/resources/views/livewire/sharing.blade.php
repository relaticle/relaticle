@use('Relaticle\Sequences\Enums\SequenceAccess')

{{-- `[selected]` is what the server holds, so a refused choice falls back to it. --}}
<div x-data="{
    added: null,
    init() {
        this.$wire.$interceptMessage(({ onSuccess }) => onSuccess(({ onMorphed }) => onMorphed(() => {
            this.$root.querySelectorAll('select').forEach(field => field.value = field.querySelector('[selected]').value);
            if (this.added === null) return;
            [`[data-shared-with='${this.added}'] select`, '[data-add-person]', '[data-share-everyone]']
                .map(place => this.$root.querySelector(place)).find(Boolean).focus();
            this.added = null;
        })));
    },
}">
    <x-filament::modal id="sequence-sharing" width="lg" :heading="$sequence ? __('sequences::library.share_heading', ['name' => $sequence->name]) : ''">
        @if ($sequence)
            <div data-sharing class="grid gap-3 text-sm">
                <ul class="sequence-card divide-y divide-gray-100 dark:divide-white/10">
                    <li class="flex min-h-14 flex-wrap items-center gap-x-3 gap-y-1 px-3 py-2">
                        <span class="sequence-marker size-7! rounded-full!"><x-filament::icon icon="lucide-users-round" class="size-4" /></span>
                        <span class="min-w-0 flex-1 basis-24 font-medium wrap-anywhere text-gray-950 dark:text-white">{{ __('sequences::library.everyone', ['workspace' => $workspace]) }}</span>
                        <x-filament::input.wrapper class="max-[22rem]:ms-10">
                            <x-filament::input.select data-share-everyone wire:change="everyone($event.target.value)" :aria-label="__('sequences::library.everyone', ['workspace' => $workspace])">
                                @foreach (SequenceAccess::cases() as $level)
                                    <option value="{{ $level->value }}" @selected($sequence->access === $level)>{{ $level->label() }}</option>
                                @endforeach
                            </x-filament::input.select>
                        </x-filament::input.wrapper>
                    </li>
                    @foreach ($listed as $person)
                        @php($held = $sequence->accessFor($person))
                        <li wire:key="shared-{{ $person->id }}" data-shared-with="{{ $person->id }}" class="flex min-h-14 flex-wrap items-center gap-x-3 gap-y-1 px-3 py-2">
                            <img class="size-7 rounded-full" src="{{ $person->profile_photo_url }}" alt="" />
                            <span class="min-w-0 flex-1 basis-24 wrap-anywhere text-gray-950 dark:text-white">{{ $person->name }}</span>
                            <div class="flex items-center gap-1 max-[22rem]:ms-10">
                                <x-filament::input.wrapper>
                                    <x-filament::input.select wire:change="grant('{{ $person->id }}', $event.target.value)" :aria-label="__('sequences::library.level_for', ['name' => $person->name])">
                                        @foreach (SequenceAccess::grantable() as $level)
                                            @if ($level->covers($sequence->access))
                                                <option value="{{ $level->value }}" @selected($held === $level)>{{ $level->label() }}</option>
                                            @endif
                                        @endforeach
                                    </x-filament::input.select>
                                </x-filament::input.wrapper>
                                <button type="button" class="sequence-tool -me-1" data-remove-person wire:click="remove('{{ $person->id }}')" x-on:click="added = ''"
                                    title="{{ __('sequences::library.remove_person') }}" aria-label="{{ __('sequences::library.remove_person') }}: {{ $person->name }}">
                                    <x-filament::icon icon="lucide-x" />
                                </button>
                            </div>
                        </li>
                    @endforeach
                    @if ($author)
                        <li data-share-author class="flex min-h-14 flex-wrap items-center gap-x-3 gap-y-1 px-3 py-2">
                            <img class="size-7 rounded-full" src="{{ $author->profile_photo_url }}" alt="" />
                            <span class="min-w-0 flex-1 basis-24 wrap-anywhere text-gray-950 dark:text-white">{{ $author->name }}</span>
                            <span class="sequence-hint">{{ __('sequences::library.created') }}</span>
                        </li>
                    @endif
                </ul>
                @if ($addable->isNotEmpty())
                    @include('sequences::components.add-person')
                @endif
                <p class="sequence-hint">{{ __('sequences::library.always_edit') }}</p>
            </div>
        @endif
    </x-filament::modal>
</div>
