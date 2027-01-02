@use('Relaticle\Sequences\Data\Step')
@use('Relaticle\Sequences\Enums\ReadyMadeSequence')

<section aria-labelledby="ready-made" class="sequence-gutter mx-auto w-full max-w-4xl pb-10">
    <h2 id="ready-made" class="sequence-heading mb-3 text-center">{{ __('sequences::library.ready_made') }}</h2>
    <div class="grid gap-3 sm:grid-cols-3">
        @foreach (ReadyMadeSequence::cases() as $ready)
            @php($kinds = array_column($ready->steps(), 0))
            <button type="button" data-ready-made="{{ $ready->value }}" wire:click="startFrom('{{ $ready->value }}')" wire:loading.attr="disabled" wire:target="startFrom"
                class="sequence-card flex cursor-pointer flex-col gap-1 p-4 text-start text-sm hover:shadow-sm hover:ring-gray-300 focus-visible:outline-2 focus-visible:outline-primary-500 disabled:opacity-60 dark:hover:ring-white/25">
                <span class="text-base leading-6 font-semibold text-gray-950 dark:text-white">{{ $ready->label() }}</span>
                <span class="sequence-hint">{{ $ready->description() }}</span>
                <span class="mt-auto flex items-center gap-2 pt-3">
                    @include('sequences::components.step-icons', ['kinds' => $kinds, 'names' => array_map(Step::describe(...), $kinds)])
                    <span class="sequence-hint">{{ trans_choice('sequences::sequences.step_count', count($kinds)) }}</span>
                </span>
            </button>
        @endforeach
    </div>
</section>
